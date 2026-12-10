<?php

namespace App\Services;

use App\Models\Project;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AccountingLedger
{
    public const TYPES = ['asset' => 'Aset', 'liability' => 'Liabilitas', 'equity' => 'Ekuitas', 'revenue' => 'Pendapatan', 'expense' => 'Beban'];

    public const FLOWS = ['operating' => 'Operasi', 'investing' => 'Investasi', 'financing' => 'Pendanaan'];

    /** Each line is [account ID, debit, credit], in whole rupiah. */
    public function post(array $data, array $lines, string $source, ?int $actor, ?int $documentId = null, bool $simulation = false): int
    {
        $debits = array_sum(array_column($lines, 1));
        if (count($lines) < 2 || $debits <= 0 || $debits !== array_sum(array_column($lines, 2))) {
            $this->reject('lines', 'Total debit dan kredit harus sama dan lebih besar dari nol.');
        }

        $accounts = DB::table('accounting_accounts')->whereIn('id', array_column($lines, 0))->get()->keyBy('id');
        $netCash = 0;
        foreach ($lines as [$account, $debit, $credit]) {
            if (($debit > 0) === ($credit > 0)) {
                $this->reject('lines', 'Setiap baris harus memiliki debit atau kredit.');
            }
            if ($accounts[$account]->is_control && $documentId === null) {
                $this->reject('lines', 'Gunakan invoice atau tagihan untuk akun kontrol utang, piutang, dan pajak.');
            }
            if ($accounts[$account]->is_cash) {
                $netCash += $debit - $credit;
            }
        }
        if ($netCash !== 0 && empty($data['cash_flow'])) {
            $this->reject('cash_flow', 'Pilih klasifikasi arus kas.');
        }

        $project = $data['project_id'] ?? null;
        $journal = DB::table('accounting_journals')->insertGetId([
            'date' => $data['date'], 'description' => $data['description'], 'source' => $source,
            'posted_by' => $actor, 'document_id' => $documentId, 'project_id' => $project,
            'is_simulation' => $simulation || ($project && Project::whereKey($project)->where('is_demo', true)->exists()),
            'cash_flow' => $netCash === 0 ? null : $data['cash_flow'],
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('accounting_lines')->insert(array_map(fn (array $line) => [
            'journal_id' => $journal, 'account_id' => $line[0], 'unit_id' => $data['unit_id'] ?? null,
            'debit' => $line[1], 'credit' => $line[2],
        ], $lines));

        return $journal;
    }

    public function documentAccount(array $data): void
    {
        $account = DB::table('accounting_accounts')->find($data['account_id']);
        $validTypes = $data['kind'] === 'invoice' ? ['revenue'] : ['expense', 'asset'];
        if ($account->is_cash || $account->is_control || ! in_array($account->type, $validTypes, true)) {
            $this->reject('account_id', 'Pilih akun pendapatan untuk invoice atau akun beban/aset nonkas untuk tagihan.');
        }
    }

    public function postDocument(int $id, ?int $actor): void
    {
        DB::transaction(function () use ($id, $actor) {
            $document = $this->lockedDocument($id);
            if ($document->posted_at !== null) {
                $this->reject('document', 'Dokumen sudah diposting.');
            }
            $invoice = $document->kind === 'invoice';
            $total = $document->amount + $document->tax;
            $control = $this->control($invoice ? '1200' : '2100');
            $lines = $invoice
                ? [[$control, $total, 0], [$document->account_id, 0, $document->amount]]
                : [[$document->account_id, $document->amount, 0], [$control, 0, $total]];
            if ($document->tax > 0) {
                $tax = $this->control($invoice ? '2150' : '1250');
                $lines[] = $invoice ? [$tax, 0, $document->tax] : [$tax, $document->tax, 0];
            }

            $this->post(['date' => $document->date, 'description' => $document->number.' · '.$document->description, 'unit_id' => $document->unit_id, 'project_id' => $document->project_id], $lines, $document->kind, $actor, $id, (bool) $document->is_simulation);
            DB::table('accounting_documents')->where('id', $id)->update(['posted_at' => now(), 'updated_at' => now()]);
        });
    }

    public function settle(int $id, array $data, ?int $actor): void
    {
        DB::transaction(function () use ($id, $data, $actor) {
            $document = $this->lockedDocument($id);
            $amount = (int) $data['amount'];
            if (! $document->posted_at || $amount > $document->amount + $document->tax - $document->paid) {
                $this->reject('amount', 'Dokumen harus sudah diposting dan jumlah pelunasan tidak boleh melebihi saldo.');
            }
            if ($data['date'] < $document->date) {
                $this->reject('date', 'Tanggal pelunasan tidak boleh mendahului tanggal dokumen.');
            }

            $invoice = $document->kind === 'invoice';
            $control = $this->control($invoice ? '1200' : '2100');
            $bank = (int) $data['account_id'];
            $lines = $invoice ? [[$bank, $amount, 0], [$control, 0, $amount]] : [[$control, $amount, 0], [$bank, 0, $amount]];
            $this->post($data + [
                'description' => ($invoice ? 'Penerimaan ' : 'Pembayaran ').$document->number,
                'unit_id' => $document->unit_id,
                'project_id' => $document->project_id,
                'cash_flow' => ! $invoice && in_array(
                    AccountingReportAccounts::group(DB::table('accounting_accounts')->find($document->account_id)),
                    ['fixed-cost', 'other-assets'],
                    true,
                ) ? 'investing' : 'operating',
            ], $lines, 'settlement', $actor, $id, (bool) $document->is_simulation);
            DB::table('accounting_documents')->where('id', $id)->increment('paid', $amount, ['updated_at' => now()]);
        });
    }

    public function cash(array $data, int $actor): void
    {
        $offset = DB::table('accounting_accounts')->find($data['offset']);
        $transfer = $data['kind'] === 'transfer';
        if ($offset->is_control || (bool) $offset->is_cash !== $transfer) {
            $this->reject('offset', 'Mutasi harus memakai dua akun kas/bank. Pembayaran dan penerimaan memakai akun lawan nonkas di luar akun kontrol.');
        }
        $amount = (int) $data['amount'];
        $bank = (int) $data['bank'];
        $lines = $data['kind'] === 'receipt' ? [[$bank, $amount, 0], [$offset->id, 0, $amount]] : [[$offset->id, $amount, 0], [$bank, 0, $amount]];
        DB::transaction(fn () => $this->post($data, $lines, $data['kind'], $actor));
    }

    public function pettyCash(array $data, int $actor): void
    {
        $pettyCash = DB::table('accounting_accounts')->find($data['petty_cash_account']);
        if (! $pettyCash || ! $pettyCash->is_petty_cash) {
            $this->reject('petty_cash_account', 'Pilih akun Kas Kecil (Petty Cash) yang valid.');
        }

        $offset = DB::table('accounting_accounts')->find($data['offset']);
        if (! $offset || $offset->is_control) {
            $this->reject('offset', 'Akun kontrol tidak dapat dipakai langsung di Petty Cash.');
        }

        $kind = $data['kind'];
        if ($kind === 'expense' && $offset->is_cash) {
            $this->reject('offset', 'Pengeluaran Petty Cash harus memakai akun beban, persediaan, atau aset nonkas.');
        }
        if (in_array($kind, ['topup', 'return'], true) && (! $offset->is_cash || $offset->is_petty_cash)) {
            $this->reject('offset', 'Pengisian dan pengembalian Petty Cash harus memakai akun Kas atau Bank utama.');
        }

        $amount = (int) $data['amount'];
        $lines = match ($kind) {
            'topup' => [[$pettyCash->id, $amount, 0], [$offset->id, 0, $amount]],
            default => [[$offset->id, $amount, 0], [$pettyCash->id, 0, $amount]],
        };
        if ($kind === 'expense' && empty($data['cash_flow'])) {
            $data['cash_flow'] = 'operating';
        }

        DB::transaction(fn () => $this->post($data, $lines, 'petty-cash', $actor));
    }

    public function reconcile(int $id, array $data, int $actor): void
    {
        DB::transaction(function () use ($id, $data, $actor) {
            $line = DB::table('accounting_lines')->lockForUpdate()->find($id);
            abort_unless($line && DB::table('accounting_accounts')->find($line->account_id)->is_cash, 404);
            $journal = DB::table('accounting_journals')->find($line->journal_id);
            abort_unless($journal, 404);
            $date = $journal->date;
            if ($line->cleared_on || $data['cleared_on'] < $date || (int) $data['statement_amount'] !== abs($line->debit - $line->credit)) {
                $this->reject('statement_amount', 'Mutasi harus belum dicocokkan. Nominal harus sama dan tanggal bank tidak boleh mendahului jurnal.');
            }
            DB::table('accounting_lines')->where('id', $id)->update([
                'cleared_on' => $data['cleared_on'], 'statement_reference' => $data['statement_reference'], 'reconciled_by' => $actor,
            ]);
        });
    }

    public function budget(array $data): void
    {
        DB::transaction(function () use ($data) {
            $project = isset($data['project_id']) ? Project::lockOpen((int) $data['project_id']) : null;
            DB::table('accounting_accounts')->lockForUpdate()->find($data['account_id']);
            DB::table('accounting_budgets')->updateOrInsert([
                'month' => $data['month'].'-01', 'account_id' => $data['account_id'], 'unit_id' => $data['unit_id'] ?? null,
                'project_id' => $project?->id, 'is_simulation' => $project?->is_demo ?? false,
            ], ['amount' => $data['amount']]);
        });
    }

    public function page(string $section, string $from, string $to, ?int $account, ?string $search = null, ?int $project = null): array
    {
        $lines = $this->lines()->when($project, fn (Builder $query, int $id) => $query->where('j.project_id', $id));
        $documents = DB::table('accounting_documents')->when($project, fn (Builder $query, int $id) => $query->where('project_id', $id));
        $movement = (clone $lines)->whereBetween('j.date', [$from, $to]);

        if (isset(AccountingEntryTemplates::MENUS[$section])) {
            return [
                'rows' => $movement->whereIn('j.source', $section === 'fixed-assets' ? ['fixed-assets', 'asset-sync', 'asset-reverse', 'asset-disposal'] : [$section])
                    ->select('l.*', 'a.code', 'a.name', 'j.date', 'j.description')
                    ->orderByDesc('j.date')->orderByDesc('j.id')->orderBy('l.id')
                    ->paginate(30)->withQueryString(),
            ];
        }

        return match ($section) {
            'ledger' => [
                'rows' => (clone $movement)->when($search, fn (Builder $query) => $query->where('j.description', 'like', '%'.$search.'%'))->when($account, fn (Builder $query) => $query->where('l.account_id', $account))->select('l.*', 'a.code', 'a.name', 'j.date', 'j.description', 'j.source')->orderBy('j.date')->orderBy('l.id')->paginate(30)->withQueryString(),
                'opening' => $account ? (int) (clone $lines)->where('j.date', '<', $from)->where('l.account_id', $account)->selectRaw('SUM(CAST(l.debit AS SIGNED) - CAST(l.credit AS SIGNED)) AS balance')->value('balance') : null,
                'trial' => $this->balances($lines->where('j.date', '<=', $to)),
            ],
            'payables', 'receivables', 'invoicing' => [
                'rows' => $documents->where('kind', $section === 'payables' ? 'bill' : 'invoice')
                    ->when(filled($search), fn (Builder $query) => $query->where(fn (Builder $fields) => $fields
                        ->where('number', 'like', '%'.$search.'%')->orWhere('party', 'like', '%'.$search.'%')
                        ->orWhere('description', 'like', '%'.$search.'%')->orWhere('reference', 'like', '%'.$search.'%')))
                    ->when($section === 'invoicing', fn (Builder $query) => $query->whereBetween('date', [$from, $to]))
                    ->when($section === 'receivables', fn (Builder $query) => $query->whereNotNull('posted_at'))
                    ->orderByDesc('date')->orderByDesc('id')->paginate(20)->withQueryString(),
            ],
            'cash-bank' => [
                'rows' => $movement->where('a.is_cash', true)->when($account, fn (Builder $query) => $query->where('l.account_id', $account))->select('l.*', 'a.code', 'a.name', 'j.date', 'j.description', 'j.source')->orderByDesc('j.date')->orderByDesc('l.id')->paginate(30)->withQueryString(),
                'balances' => $this->balances($lines->where('a.is_cash', true)->where('j.date', '<=', $to)),
            ],
            'petty-cash' => [
                'rows' => (clone $movement)->where('a.is_petty_cash', true)
                    ->when($account, fn (Builder $query) => $query->where('l.account_id', $account))
                    ->when($search, fn (Builder $query) => $query->where('j.description', 'like', '%'.$search.'%'))
                    ->select('l.*', 'a.code', 'a.name', 'j.date', 'j.description', 'j.source')
                    ->orderByDesc('j.date')->orderByDesc('l.id')->paginate(30)->withQueryString(),
                'balances' => $this->balances((clone $lines)->where('a.is_petty_cash', true)->where('j.date', '<=', $to)),
                'summary' => $this->pettyCashSummary($lines, $movement, $to, $account),
            ],
            'tax' => [
                'rows' => (clone $documents)->whereNotNull('posted_at')->where('tax', '>', 0)->whereBetween('date', [$from, $to])->orderByDesc('date')->orderByDesc('id')->paginate(30)->withQueryString(),
                'tax' => $documents->whereNotNull('posted_at')->whereBetween('date', [$from, $to])->groupBy('kind')->selectRaw('kind, SUM(tax) AS amount')->pluck('amount', 'kind'),
            ],
            'budgeting' => ['rows' => $this->budgetRows($from, $to, $project)],
            default => [
                'cash' => $this->balances($lines->where('a.is_cash', true)->where('j.date', '<=', $to))->sum(fn (object $row) => $row->debit - $row->credit),
                'outstanding' => (clone $documents)->where('date', '<=', $to)->whereNotNull('posted_at')->groupBy('kind')->selectRaw('kind, SUM(amount + tax - paid) AS amount')->pluck('amount', 'kind'),
                'drafts' => $documents->where('date', '<=', $to)->whereNull('posted_at')->count(),
            ],
        };
    }

    private function budgetRows(string $from, string $to, ?int $project): array
    {
        $budgets = DB::table('accounting_budgets as b')->join('accounting_accounts as a', 'a.id', '=', 'b.account_id')
            ->leftJoin('organizational_units as u', 'u.id', '=', 'b.unit_id')
            ->leftJoin('projects as p', 'p.id', '=', 'b.project_id')
            ->when($project, fn (Builder $query, int $id) => $query->where('b.project_id', $id))
            ->whereBetween('b.month', [substr($from, 0, 7).'-01', substr($to, 0, 7).'-01'])
            ->select('b.*', 'a.code', 'a.name', 'a.type', 'u.name as division', 'p.code as project')->orderBy('b.month')->orderBy('a.code')->orderBy('b.is_simulation')->get()
            ->unique(fn (object $budget) => $budget->month.'|'.$budget->account_id.'|'.$budget->unit_id.'|'.$budget->project_id)->values();
        $actual = $this->lines()->whereIn('l.account_id', $budgets->pluck('account_id')->unique())
            ->whereBetween('j.date', [substr($from, 0, 7).'-01', CarbonImmutable::parse($to)->endOfMonth()->toDateString()])
            ->select('l.account_id', 'l.unit_id', 'l.debit', 'l.credit', 'j.date', 'j.project_id')->get()
            ->groupBy(fn (object $line) => substr($line->date, 0, 7).'|'.$line->account_id);

        return $budgets->map(function (object $budget) use ($actual) {
            $entries = $actual->get(substr($budget->month, 0, 7).'|'.$budget->account_id, collect());
            if ($budget->unit_id !== null) {
                $entries = $entries->where('unit_id', $budget->unit_id);
            }
            if ($budget->project_id !== null) {
                $entries = $entries->where('project_id', $budget->project_id);
            }
            $amount = $entries->sum('debit') - $entries->sum('credit');
            $budget->actual = $budget->type === 'revenue' ? -$amount : $amount;

            return $budget;
        })->all();
    }

    private function lines(): Builder
    {
        return DB::table('accounting_lines as l')->join('accounting_journals as j', 'j.id', '=', 'l.journal_id')->join('accounting_accounts as a', 'a.id', '=', 'l.account_id');
    }

    /** @return array{balance: int, topup: int, expense: int, return: int} */
    private function pettyCashSummary(Builder $lines, Builder $movement, string $to, ?int $account): array
    {
        $balance = (int) (clone $lines)->where('a.is_petty_cash', true)
            ->when($account, fn (Builder $query, int $id) => $query->where('l.account_id', $id))
            ->where('j.date', '<=', $to)
            ->selectRaw('COALESCE(SUM(CAST(l.debit AS SIGNED) - CAST(l.credit AS SIGNED)), 0) AS balance')
            ->value('balance');

        $periodLines = (clone $movement)->where('a.is_petty_cash', true)
            ->when($account, fn (Builder $query, int $id) => $query->where('l.account_id', $id));

        $topup = (int) (clone $periodLines)->sum('l.debit');
        $totalCredit = (int) (clone $periodLines)->sum('l.credit');
        $return = (int) (clone $periodLines)->whereExists(function (Builder $query): void {
            $query->selectRaw('1')
                ->from('accounting_lines as cl')
                ->join('accounting_accounts as ca', 'ca.id', '=', 'cl.account_id')
                ->whereColumn('cl.journal_id', 'l.journal_id')
                ->whereColumn('cl.id', '!=', 'l.id')
                ->where('ca.is_cash', true)
                ->where('ca.is_petty_cash', false)
                ->where('cl.debit', '>', 0);
        })->sum('l.credit');

        return [
            'balance' => $balance,
            'topup' => $topup,
            'expense' => max(0, $totalCredit - $return),
            'return' => $return,
        ];
    }

    private function balances(Builder $query): Collection
    {
        return $query->groupBy('a.id', 'a.code', 'a.name', 'a.type')->orderBy('a.code')
            ->selectRaw('a.id, a.code, a.name, a.type, SUM(l.debit) AS debit, SUM(l.credit) AS credit')->get();
    }

    private function lockedDocument(int $id): object
    {
        $document = DB::table('accounting_documents')->lockForUpdate()->find($id);
        abort_unless($document, 404);

        return $document;
    }

    private function control(string $code): int
    {
        return (int) DB::table('accounting_accounts')->where('code', $code)->value('id');
    }

    private function reject(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
