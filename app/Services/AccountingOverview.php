<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class AccountingOverview
{
    public function __construct(private readonly AccountingLedger $ledger) {}

    public function build(CarbonImmutable $today): array
    {
        $to = $today->toDateString();
        $monthStart = $today->startOfMonth();
        $trendStart = $monthStart->subMonths(5);
        $summary = $this->ledger->page('overview', $monthStart->toDateString(), $to, null);
        $lines = DB::table('accounting_lines as l')->join('accounting_journals as j', 'j.id', '=', 'l.journal_id')
            ->join('accounting_accounts as a', 'a.id', '=', 'l.account_id');
        $net = fn (object $row): int => (int) $row->debit - (int) $row->credit;
        $periods = (clone $lines)->whereBetween('j.date', [$trendStart->toDateString(), $to])
            ->whereIn('a.type', ['expense', 'revenue'])->groupBy('period', 'a.type')
            ->selectRaw('SUBSTR(j.date, 1, 7) AS period, a.type, SUM(l.debit) AS debit, SUM(l.credit) AS credit')
            ->get()->groupBy('period');
        $trend = [];
        for ($month = $trendStart; $month->lessThanOrEqualTo($today); $month = $month->addMonth()) {
            $totals = $periods->get($month->format('Y-m'), collect())->mapWithKeys(fn (object $row) => [$row->type => $net($row)]);

            $trend[] = [
                'label' => $month->translatedFormat('M Y'),
                'from' => $month->toDateString(), 'to' => $month->endOfMonth()->min($today)->toDateString(),
                'revenue' => -$totals->get('revenue', 0), 'expense' => $totals->get('expense', 0),
            ];
        }

        $cashFlow = (clone $lines)->whereBetween('j.date', [$monthStart->toDateString(), $to])
            ->where('a.is_cash', true)->whereNotNull('j.cash_flow')->groupBy('j.cash_flow')
            ->selectRaw('j.cash_flow, SUM(l.debit) AS debit, SUM(l.credit) AS credit')->get()
            ->mapWithKeys(fn (object $row) => [$row->cash_flow => $net($row)]);
        $outstanding = DB::table('accounting_documents')->whereNotNull('posted_at')->where('date', '<=', $to)
            ->whereRaw('paid < amount + tax');
        $aging = (clone $outstanding)->groupBy('kind', 'bucket')->selectRaw(
            "kind, CASE WHEN due_date >= ? THEN 'current' WHEN due_date >= ? THEN 'late_30' WHEN due_date >= ? THEN 'late_60' ELSE 'late_more' END AS bucket, SUM(amount + tax - paid) AS balance",
            [$to, $today->subDays(30)->toDateString(), $today->subDays(60)->toDateString()],
        )->get()->groupBy('bucket')->map(fn ($items) => $items->pluck('balance', 'kind'));

        return [
            ...$summary, 'today' => $today, 'trend' => $trend, 'cashFlow' => $cashFlow, 'aging' => $aging,
            'dueSoon' => $outstanding->where('due_date', '<=', $today->addDays(7)->toDateString())
                ->orderBy('due_date')->orderBy('id')->limit(6)->get(),
            'recentJournals' => DB::table('accounting_journals')->where('date', '<=', $to)
                ->orderByDesc('date')->orderByDesc('id')->limit(6)->get(),
            'includesExamples' => DB::table('accounting_journals')->where('is_simulation', true)->where('date', '<=', $to)->exists(),
        ];
    }
}
