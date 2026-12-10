<?php

namespace App\Services;

use App\Models\Asset;
use App\Models\AssetTransaction;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AccountingAssetDisposal
{
    public const REASONS = ['sale' => 'Penjualan', 'disposal' => 'Penghapusan'];

    public function __construct(private readonly AccountingLedger $ledger) {}

    public function page(string $from, string $to, ?string $reason): LengthAwarePaginator
    {
        return $this->sources()->whereBetween('asset_transactions.transacted_on', [$from, $to])
            ->when($reason !== null, fn (Builder $query) => $query->where('asset_transactions.reason', $reason))
            ->leftJoin('accounting_asset_disposals as posted', 'posted.asset_transaction_id', '=', 'asset_transactions.id')
            ->select('asset_transactions.*', 'posted.id as posting_id', 'posted.journal_id')
            ->with(['branch', 'lines'])->orderByDesc('asset_transactions.transacted_on')->orderByDesc('asset_transactions.id')
            ->paginate(20)->withQueryString();
    }

    public function details(int $id): AssetTransaction
    {
        return $this->sources()->with(['branch', 'lines.asset.item'])->findOrFail($id);
    }

    public function posted(int $id, bool $lock = false): ?object
    {
        $query = DB::table('accounting_asset_disposals')->where('asset_transaction_id', $id);

        return ($lock ? $query->lockForUpdate() : $query)->first();
    }

    public function proceedsAccounts(): array
    {
        return DB::table('accounting_accounts')->where('is_control', false)->where(fn ($query) => $query->where('is_cash', true)
            ->orWhere(fn ($receivable) => $receivable->where('code', '1230')->where('report_group', 'receivables')->where('type', 'asset')))->orderBy('code')->get()->all();
    }

    public static function proceeds(AssetTransaction $source): int
    {
        return $source->reason === 'sale' ? (int) round($source->total_value) : 0;
    }

    public static function bookValue(AssetTransaction $source): int
    {
        return $source->lines->sum(fn ($line) => (int) round($line->value_before));
    }

    public function post(int $id, ?int $proceedsAccount, int $actor): void
    {
        DB::transaction(function () use ($id, $proceedsAccount, $actor) {
            $source = $this->sources()->lockForUpdate()->findOrFail($id);
            if ($source->transacted_on->isFuture()) {
                $this->reject('Tanggal pelepasan melewati hari ini.');
            }
            if ($this->posted($id, lock: true)) {
                $this->reject('Dokumen pelepasan ini sudah diposting ke Accounting.');
            }
            $items = $source->lines()->lockForUpdate()->get();
            $source->setRelation('lines', $items);
            $assets = Asset::whereKey($items->pluck('asset_id'))->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            if ($items->isEmpty() || $assets->contains(fn (Asset $asset) => $asset->status !== 'disposed')) {
                $this->reject('Periksa unit dan status pelepasannya di Modul Aset.');
            }

            $links = DB::table('accounting_asset_links as link')
                ->join('asset_transaction_lines as sl', 'sl.id', '=', 'link.asset_transaction_line_id')
                ->join('asset_transactions as st', 'st.id', '=', 'sl.asset_transaction_id')
                ->join('accounting_lines as al', 'al.id', '=', 'link.accounting_line_id')
                ->whereIn('sl.asset_id', $assets->keys())->where('st.transacted_on', '<=', $source->transacted_on->toDateString())
                ->whereIn('st.type', ['in', 'depreciation'])
                ->get(['sl.asset_id', 'st.type', 'link.amount', 'al.account_id', 'al.journal_id'])->groupBy('asset_id');
            $depCredits = DB::table('accounting_lines')->whereIn('journal_id', $links->flatten(1)->where('type', 'depreciation')->pluck('journal_id'))
                ->where('credit', '>', 0)->get(['journal_id', 'account_id', 'credit'])->keyBy('journal_id');
            $entries = [];
            foreach ($items as $item) {
                $asset = $assets[$item->asset_id];
                $book = (int) round($item->value_before);
                $cost = (int) round($asset->acquisition_cost);
                if ($book < 0 || $book > $cost || $item->value_before === null) {
                    $this->reject('Nilai buku aset '.$asset->asset_tag.' perlu diperiksa di Modul Aset.');
                }
                if ($cost === 0) {
                    continue;
                }

                $assetLinks = $links->get($asset->id, collect());
                $acquisitions = $assetLinks->where('type', 'in');
                $amortization = $assetLinks->where('type', 'depreciation');
                if ($acquisitions->count() !== 1 || (int) $acquisitions->sum('amount') !== $cost) {
                    $this->reject('Tautkan jurnal perolehan aset '.$asset->asset_tag.' sebelum posting pelepasan.');
                }
                if ((int) $amortization->sum('amount') !== $cost - $book) {
                    $this->reject('Akumulasi penyusutan aset '.$asset->asset_tag.' di Accounting belum sesuai dengan nilai buku saat pelepasan.');
                }
                $entries[] = [(int) $acquisitions->first()->account_id, 0, $cost];
                foreach ($amortization as $link) {
                    $credit = $depCredits->get($link->journal_id);
                    if (! $credit || (int) $credit->credit !== (int) $link->amount) {
                        $this->reject('Jurnal penyusutan aset '.$asset->asset_tag.' perlu diperiksa.');
                    }
                    $entries[] = [(int) $credit->account_id, (int) $link->amount, 0];
                }
            }

            $proceeds = self::proceeds($source);
            $flow = null;
            if ($proceeds > 0) {
                $account = collect($this->proceedsAccounts())->firstWhere('id', $proceedsAccount);
                if (! $account) {
                    $this->reject('Pilih kas/bank atau akun piutang penjualan aset tetap untuk menerima hasil penjualan.');
                }
                $entries[] = [(int) $account->id, $proceeds, 0];
                $flow = $account->is_cash ? 'investing' : null;
            }

            $difference = $proceeds - self::bookValue($source);
            if ($difference !== 0) {
                $account = DB::table('accounting_accounts')->where('code', $difference > 0 ? '7120' : '8110')->first();
                if (! $account || $account->is_control || $account->is_cash
                    || AccountingReportAccounts::group($account) !== ($difference > 0 ? 'other-income' : 'other-expense')) {
                    $this->reject('Periksa akun laba dan rugi pelepasan aset di Daftar Akun.');
                }
                $entries[] = [(int) $account->id, max(0, -$difference), max(0, $difference)];
            }

            $journal = null;
            if ($entries !== []) {
                $grouped = collect($entries)->groupBy(0)->map(fn ($rows, int $account) => [$account, $rows->sum(1), $rows->sum(2)])->values()->all();
                $journal = $this->ledger->post([
                    'date' => $source->transacted_on->toDateString(),
                    'description' => 'Pelepasan aset · '.$source->number, 'cash_flow' => $flow,
                    'project_id' => $source->project_id,
                ], $grouped, 'asset-disposal', $actor);
            }
            DB::table('accounting_asset_disposals')->insert(['asset_transaction_id' => $id, 'journal_id' => $journal]);
        }, attempts: 3);
    }

    private function sources(): Builder
    {
        return AssetTransaction::where('asset_transactions.type', 'out')->whereIn('asset_transactions.reason', array_keys(self::REASONS));
    }

    private function reject(string $message): never
    {
        throw ValidationException::withMessages(['asset_source' => $message]);
    }
}
