<?php

namespace App\Services;

use App\Models\Asset;
use App\Models\AssetTransaction;
use App\Models\AssetTransactionLine;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AccountingAssetBridge
{
    public function __construct(private readonly AccountingLedger $ledger, private readonly ModuleConnections $connections) {}

    /** True while Accounting and Aset are both on and connected to each other in the portal. */
    public function enabled(): bool
    {
        return $this->connections->linked('accounting', 'asset');
    }

    public function page(string $from, string $to, string $tab, ?string $search): array
    {
        if ($tab === 'register') {
            return ['register' => Asset::with(['item.category', 'branch'])
                ->when($search, fn (Builder $query) => $query->where(fn (Builder $q) => $q
                    ->where('asset_tag', 'like', '%'.$search.'%')->orWhere('serial_number', 'like', '%'.$search.'%')
                    ->orWhereHas('item', fn (Builder $item) => $item->where('name', 'like', '%'.$search.'%'))))
                ->orderBy('asset_tag')->paginate(20)->withQueryString()];
        }

        return [
            'sources' => $this->sources()->with(['asset.item', 'transaction', 'branchAfter'])
                ->join('asset_transactions as source', 'source.id', '=', 'asset_transaction_lines.asset_transaction_id')
                ->leftJoin('accounting_asset_links as link', 'link.asset_transaction_line_id', '=', 'asset_transaction_lines.id')
                ->leftJoin('accounting_lines as posted', 'posted.id', '=', 'link.accounting_line_id')
                ->whereBetween('source.transacted_on', [$from, $to])
                ->where('source.type', $tab === 'depreciation' ? 'depreciation' : 'in')
                ->select('asset_transaction_lines.*', 'posted.journal_id as accounting_journal')
                ->orderByDesc('source.transacted_on')->orderByDesc('asset_transaction_lines.id')
                ->paginate(12, pageName: 'source_page')->withQueryString(),
        ];
    }

    public function post(int $id, array $data, int $actor): void
    {
        DB::transaction(function () use ($id, $data, $actor) {
            [$line, $source] = $this->lockedSource($id);
            $this->ensureAssetIsOpen($line->asset_id);
            if (DB::table('accounting_asset_links')->where('asset_transaction_line_id', $line->id)->lockForUpdate()->first()) {
                $this->reject('Baris Modul Aset ini sudah terhubung ke jurnal Accounting.');
            }

            $dependent = $source->type === 'depreciation';
            $amount = self::amount($line, $dependent);
            if ($amount < 1) {
                $this->reject('Nominal sumber kurang dari satu rupiah setelah pembulatan.');
            }
            if (! empty($data['existing_line'])) {
                $this->linkExistingAcquisition($line, $dependent, (int) $data['existing_line'], $amount);

                return;
            }

            $debit = $this->account($data['debit_account'], $dependent ? ['operating', 'cost-of-sales'] : ['fixed-cost']);
            $credit = $this->account($data['credit_account'], match (true) {
                $dependent => ['depreciation'],
                $source->reason === 'grant' => ['capital', 'other-income'],
                default => ['cash'],
            });
            $date = $source->transacted_on->toDateString();
            $label = $dependent ? 'Penyusutan' : 'Perolehan';
            $journal = $this->ledger->post([
                'date' => $date, 'description' => $label.' '.$line->asset->asset_tag.' · '.$source->number,
                'cash_flow' => $credit->is_cash ? 'investing' : null,
                'project_id' => $line->project_id ?? $source->project_id,
            ], [[$debit->id, $amount, 0], [$credit->id, 0, $amount]], 'asset-sync', $actor);
            $debitLine = DB::table('accounting_lines')->where('journal_id', $journal)->where('debit', '>', 0)->value('id');
            $this->link($line->id, $debitLine, $amount);
        });
    }

    public function undoDepreciation(int $id, int $actor): void
    {
        DB::transaction(function () use ($id, $actor) {
            [$line, $source] = $this->lockedSource($id);
            $this->ensureAssetIsOpen($line->asset_id);
            abort_unless($source->type === 'depreciation', 404);
            $posted = DB::table('accounting_asset_links as link')
                ->join('accounting_lines as l', 'l.id', '=', 'link.accounting_line_id')
                ->where('link.asset_transaction_line_id', $line->id)->select('link.id', 'l.journal_id')->lockForUpdate()->first();
            if (! $posted) {
                $this->reject('Baris depresiasi ini tidak memiliki jurnal untuk dibalik.');
            }
            $journal = DB::table('accounting_journals')->find($posted->journal_id);
            $lines = DB::table('accounting_lines')->where('journal_id', $journal->id)->get()
                ->map(fn (object $row) => [(int) $row->account_id, (int) $row->credit, (int) $row->debit])->all();
            $this->ledger->post([
                'date' => $journal->date, 'description' => 'Pembalik jurnal #'.$journal->id.' · '.$line->asset->asset_tag.' · '.$source->number,
                'project_id' => $journal->project_id,
            ], $lines, 'asset-reverse', $actor, simulation: (bool) $journal->is_simulation);
            DB::table('accounting_asset_links')->where('id', $posted->id)->delete();
        });
    }

    public static function amount(AssetTransactionLine $line, bool $depreciation): int
    {
        if ($depreciation && $line->value_before !== null && $line->value_after !== null) {
            return (int) round($line->value_before) - (int) round($line->value_after);
        }

        return (int) round($line->amount);
    }

    private function sources(): Builder
    {
        return AssetTransactionLine::query()->whereHas('transaction', function (Builder $query) {
            $query->where('type', 'depreciation')
                ->orWhere(fn (Builder $q) => $q->where('type', 'in')->whereIn('reason', AssetLedger::NEW_UNITS));
        });
    }

    private function lockedSource(int $id): array
    {
        $parent = $this->sources()->whereKey($id)->value('asset_transaction_id');
        abort_unless($parent, 404);
        $source = AssetTransaction::query()->lockForUpdate()->findOrFail($parent);
        $line = $this->sources()->lockForUpdate()->findOrFail($id);
        $line->setRelation('asset', Asset::query()->lockForUpdate()->findOrFail($line->asset_id));

        return [$line, $source];
    }

    private function ensureAssetIsOpen(int $assetId): void
    {
        $closed = DB::table('accounting_asset_disposals as disposal')
            ->join('asset_transaction_lines as line', 'line.asset_transaction_id', '=', 'disposal.asset_transaction_id')
            ->where('line.asset_id', $assetId)->select('disposal.id')->lockForUpdate()->first();
        if ($closed) {
            $this->reject('Aset ini sudah dilepas di Accounting. Perolehan dan penyusutannya sudah ditutup.');
        }
    }

    private function linkExistingAcquisition(AssetTransactionLine $line, bool $depreciation, int $id, int $amount): void
    {
        $existing = DB::table('accounting_lines as l')->join('accounting_journals as j', 'j.id', '=', 'l.journal_id')
            ->where('j.is_simulation', false)->where('l.id', $id)->select('l.*', 'j.source')->lockForUpdate()->first();
        if ($depreciation || ! $existing || ! in_array($existing->source, ['bill', 'manual', 'payment', 'fixed-assets'], true)) {
            $this->reject('Gunakan ID baris debit perolehan yang sudah diposting di General Ledger.');
        }

        $this->account($existing->account_id, ['fixed-cost']);
        $allocated = DB::table('accounting_asset_links')->where('accounting_line_id', $id)->lockForUpdate()->pluck('amount')->sum();
        if ((int) $existing->debit - $allocated < $amount) {
            $this->reject('Sisa nominal debit pada baris jurnal ini kurang dari harga perolehan aset.');
        }
        $this->link($line->id, $id, $amount);
    }

    private function link(int $sourceId, int $journalLine, int $amount): void
    {
        DB::table('accounting_asset_links')->insert([
            'asset_transaction_line_id' => $sourceId, 'accounting_line_id' => $journalLine, 'amount' => $amount,
        ]);
    }

    private function account(int $id, array $groups): object
    {
        $account = DB::table('accounting_accounts')->find($id);
        if (! $account || ! AccountingEntryTemplates::choices([$account], $groups)) {
            $this->reject('Akun yang dipilih tidak sesuai dengan transaksi aset.');
        }

        return $account;
    }

    private function reject(string $message): never
    {
        throw ValidationException::withMessages(['asset_source' => $message]);
    }
}
