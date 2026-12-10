<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class AccountingStatements
{
    public const TITLES = [
        'balance' => 'Neraca (Multi Periode)',
        'profit' => 'Laba Rugi (Multi Periode)',
        'cash' => 'Arus Kas (Multi Periode)',
    ];

    public function build(CarbonImmutable $from, CarbonImmutable $to, string $statement, bool $showZero): array
    {
        [$accounts, $opening, $monthly] = DB::transaction(fn () => $this->book($from, $to));
        $groups = $accounts->groupBy(AccountingReportAccounts::group(...));
        $closing = $this->netByAccount($opening);
        $priorEarnings = $this->earnings($accounts, $this->netByAccount($opening->where('period', 'prior')));
        $yearEarnings = $this->earnings($accounts, $closing) - $priorEarnings;
        $year = $from->year;
        $periods = [];
        $columns = [];

        for ($month = $from->startOfMonth(); $month->lessThanOrEqualTo($to); $month = $month->addMonth()) {
            if ($month->year !== $year) {
                $priorEarnings += $yearEarnings;
                $yearEarnings = 0;
                $year = $month->year;
            }

            $monthEnd = $month->endOfMonth()->min($to);
            $entries = $monthly->get($month->format('Y-m'), collect());
            $movement = $this->netByAccount($entries);
            $openingCash = $this->groupTotal($groups, 'cash', $closing);
            foreach ($movement as $code => $value) {
                $closing[$code] = ($closing[$code] ?? 0) + $value;
            }
            $yearEarnings += $this->earnings($accounts, $movement);

            $periods[] = $statement === 'balance'
                ? $monthEnd->translatedFormat('d M Y')
                : $month->translatedFormat('M Y');
            $columns[] = match ($statement) {
                'balance' => $this->balanceRows($groups, $closing, $priorEarnings, $yearEarnings),
                'profit' => $this->profitRows($groups, $movement),
                'cash' => $this->cashRows($groups, $entries, $closing, $openingCash),
            };
        }

        $rows = [];
        foreach ($columns[0] as $key => [$label, $style]) {
            $values = array_map(fn (array $column) => $column[$key][2], $columns);
            if (! $showZero && $style === 'account' && ! array_filter($values)) {
                continue;
            }
            $rows[] = ['label' => $label, 'style' => $style, 'values' => $values, 'total' => array_sum($values)];
        }

        return [
            'includesExamples' => DB::table('accounting_journals')->where('is_simulation', true)->where('date', '<=', $to->toDateString())->exists(),
            'periods' => $periods,
            'rows' => $rows,
        ];
    }

    private function book(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $accounts = DB::table('accounting_accounts')->orderBy('code')->get();
        $entries = DB::table('accounting_lines as l')
            ->join('accounting_journals as j', 'j.id', '=', 'l.journal_id')
            ->join('accounting_accounts as a', 'a.id', '=', 'l.account_id');
        $aggregate = fn (Builder $query) => $query->addSelect('a.code', 'j.cash_flow')
            ->selectRaw('SUM(l.debit) AS debit, SUM(l.credit) AS credit')
            ->groupBy('a.code', 'j.cash_flow');

        $opening = $aggregate((clone $entries)->where('j.date', '<', $from->toDateString()))
            ->selectRaw("CASE WHEN j.date < ? THEN 'prior' ELSE 'current' END AS period", [$from->startOfYear()->toDateString()])
            ->groupBy('period')->get();
        $monthly = $aggregate($entries->whereBetween('j.date', [$from->toDateString(), $to->toDateString()]))
            ->selectRaw('SUBSTR(j.date, 1, 7) AS period')->groupBy('period')->get()->groupBy('period');

        return [$accounts, $opening, $monthly];
    }

    private function balanceRows(Collection $groups, array $closing, int $priorEarnings, int $yearEarnings): array
    {
        $asset = fn (string $group) => $this->groupTotal($groups, $group, $closing);
        $currentAssets = $asset('cash') + $asset('receivables') + $asset('inventory') + $asset('current-assets');
        $fixedAssets = $asset('fixed-cost') + $asset('depreciation');
        $liabilities = $asset('current-debt') + $asset('long-debt');
        $equity = $asset('capital') + $priorEarnings + $yearEarnings;

        return [
            'header-assets' => ['ASET', 'section', null],
            'header-current' => ['Aset lancar', 'section', null],
            ...$this->groupRows($groups, $closing, 'cash', 'receivables', 'inventory', 'current-assets'),
            'current-total' => ['Jumlah aset lancar', 'subtotal', $currentAssets],
            'header-fixed' => ['Aset tidak lancar', 'section', null],
            ...$this->groupRows($groups, $closing, 'fixed-cost', 'depreciation', 'other-assets'),
            'fixed-total' => ['Jumlah aset tidak lancar', 'subtotal', $fixedAssets + $asset('other-assets')],
            'asset-total' => ['JUMLAH ASET', 'total', $currentAssets + $fixedAssets + $asset('other-assets')],
            'header-liabilities' => ['LIABILITAS DAN EKUITAS', 'section', null],
            ...$this->groupRows($groups, $closing, 'current-debt', 'long-debt'),
            'liabilities-total' => ['Jumlah liabilitas', 'subtotal', $liabilities],
            ...$this->groupRows($groups, $closing, 'capital'),
            'prior-earnings' => ['Laba tahun lalu yang belum ditutup', 'account', $priorEarnings],
            'year-earnings' => ['Laba tahun ini', 'account', $yearEarnings],
            'equity-total' => ['Jumlah ekuitas', 'subtotal', $equity],
            'liabilities-equity-total' => ['JUMLAH LIABILITAS DAN EKUITAS', 'total', $liabilities + $equity],
        ];
    }

    private function profitRows(Collection $groups, array $movement): array
    {
        $amount = fn (string $group) => $this->groupTotal($groups, $group, $movement);
        $gross = $amount('sales') - $amount('cost-of-sales');
        $operating = $gross - $amount('operating');
        $net = $operating + $amount('other-income') - $amount('other-expense');

        return [
            ...$this->groupRows($groups, $movement, 'sales', 'cost-of-sales'),
            'gross' => ['LABA KOTOR', 'total', $gross],
            ...$this->groupRows($groups, $movement, 'operating'),
            'operating-profit' => ['LABA OPERASIONAL', 'total', $operating],
            'header-other' => ['PENDAPATAN DAN BEBAN NONOPERASIONAL', 'section', null],
            ...$this->groupRows($groups, $movement, 'other-income', 'other-expense'),
            'net-profit' => ['LABA BERSIH', 'total', $net],
        ];
    }

    private function cashRows(Collection $groups, Collection $entries, array $closing, int $openingCash): array
    {
        $cashEntries = $entries->whereIn('code', $groups->get('cash', collect())->pluck('code'));
        $rows = ['cash-opening' => ['Saldo kas awal', 'subtotal', $openingCash]];
        $closingCash = $this->groupTotal($groups, 'cash', $closing);
        foreach (AccountingLedger::FLOWS as $key => $label) {
            $amount = $this->netByAccount($cashEntries->where('cash_flow', $key));
            $rows[$key] = ['Aktivitas '.$label, 'group', array_sum($amount)];
        }
        $rows['cash-movement'] = ['Kenaikan / (penurunan) kas', 'subtotal', $closingCash - $openingCash];
        $rows['cash-closing'] = ['Saldo kas akhir', 'total', $closingCash];

        return $rows;
    }

    private function groupRows(Collection $groups, array $amounts, string ...$keys): array
    {
        $rows = [];
        foreach ($keys as $key) {
            $rows[$key] = [AccountingReportAccounts::GROUPS[$key][1], 'group', $this->groupTotal($groups, $key, $amounts)];
            foreach ($groups->get($key, collect()) as $account) {
                $rows['account-'.$account->code] = [
                    $account->code.' · '.$account->name, 'account', $this->normal($account, $amounts),
                ];
            }
        }

        return $rows;
    }

    private function groupTotal(Collection $groups, string $key, array $amounts): int
    {
        return $groups->get($key, collect())->sum(fn (object $account) => $this->normal($account, $amounts));
    }

    private function normal(object $account, array $amounts): int
    {
        $net = $amounts[$account->code] ?? 0;

        return in_array($account->type, ['liability', 'equity', 'revenue'], true) ? -$net : $net;
    }

    private function earnings(Collection $accounts, array $amounts): int
    {
        return -$accounts->whereIn('type', ['revenue', 'expense'])->sum(fn (object $account) => $amounts[$account->code] ?? 0);
    }

    private function netByAccount(Collection $entries): array
    {
        return $entries->groupBy('code')->map(fn (Collection $lines) => (int) $lines->sum('debit') - (int) $lines->sum('credit'))->all();
    }
}
