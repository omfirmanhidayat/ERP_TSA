<?php

namespace App\Services;

use App\Models\Project;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Reports of one project and of the portfolio: physical progress against the schedule (S-curve), profitability,
 * crew productivity, cash flow, and material against the BOQ. Money comes from Accounting journals and material from
 * Inventory movements, each only while its module is linked to Project and the user may read it.
 */
class ProjectReports
{
    private const NET = 'CAST(l.debit AS SIGNED) - CAST(l.credit AS SIGNED)';

    private const MAX_POINTS = 26;

    public function __construct(private readonly ProjectFieldWork $field) {}

    /**
     * Planned and actual physical progress at regular dates from the project start. The plan spreads each scheduled
     * task evenly over its days, or the whole project over its duration when it has no tasks; the actual line repeats
     * the physical progress formula over the volumes reported up to each date.
     *
     * @return array{points: list<array{date: string, planned: ?int, actual: ?int}>, planned: ?int, actual: ?int}
     */
    public function sCurve(Project $project): array
    {
        $start = CarbonImmutable::parse($project->starts_on);
        $today = CarbonImmutable::today();
        $tasks = DB::table('project_milestones')->where('project_id', $project->id)->where('kind', 'task')
            ->whereNotNull('starts_on')->get(['starts_on', 'due_on'])
            ->map(fn (object $task) => [CarbonImmutable::parse($task->starts_on), CarbonImmutable::parse($task->due_on)]);
        $end = $tasks->isNotEmpty() ? $tasks->max(fn (array $task) => $task[1]) : ($project->ends_on ? CarbonImmutable::parse($project->ends_on) : null);
        $last = $end && $end->greaterThan($today) ? $end : $today;
        if ($last->lessThan($start)) {
            $last = $start;
        }

        $days = $start->diffInDays($last) + 1;
        $step = $days <= 7 * self::MAX_POINTS ? 7 : (int) ceil($days / self::MAX_POINTS);
        $dates = collect();
        for ($date = $start->addDays($step - 1); $date->lessThan($last); $date = $date->addDays($step)) {
            $dates->push($date);
        }
        $dates->push($last);
        if ($today->between($start, $last) && ! $dates->contains(fn (CarbonImmutable $date) => $date->isSameDay($today))) {
            $dates = $dates->push($today)->sort()->values();
        }

        $items = DB::table('project_work_items')->where('project_id', $project->id)->where('target_milli', '>', 0)->pluck('target_milli', 'id');
        $reports = $items->isEmpty() ? collect() : DB::table('project_daily_reports')->where('project_id', $project->id)
            ->whereIn('project_work_item_id', $items->keys())->orderBy('report_date')->get(['report_date', 'project_work_item_id', 'volume_milli']);

        $plan = function (CarbonImmutable $date) use ($tasks, $start, $end): ?int {
            if ($tasks->isNotEmpty()) {
                return (int) round(100 * $tasks->avg(fn (array $task) => $this->share($date, $task[0], $task[1])));
            }

            return $end ? (int) round(100 * $this->share($date, $start, $end)) : null;
        };
        $actual = function (CarbonImmutable $date) use ($items, $reports): ?int {
            if ($items->isEmpty()) {
                return null;
            }
            $done = $reports->filter(fn (object $report) => $report->report_date <= $date->toDateString())
                ->groupBy('project_work_item_id')->map(fn (Collection $rows) => $rows->sum('volume_milli'));

            return (int) round(100 * $items->map(fn (int $target, int $item) => min(1, ($done[$item] ?? 0) / $target))->avg());
        };

        $points = $dates->map(fn (CarbonImmutable $date) => [
            'date' => $date->toDateString(),
            'planned' => $plan($date),
            'actual' => $date->greaterThan($today) ? null : $actual($date),
        ])->values()->all();

        return ['points' => $points, 'planned' => $plan($today), 'actual' => $actual($today)];
    }

    /** @return array<string, int|null> */
    public function profitability(Project $project): array
    {
        $totals = DB::table('accounting_journals as j')->join('accounting_lines as l', 'l.journal_id', '=', 'j.id')
            ->join('accounting_accounts as a', 'a.id', '=', 'l.account_id')->where('j.project_id', $project->id)->whereIn('a.type', ['revenue', 'expense'])
            ->groupBy('a.type')->selectRaw('a.type, SUM('.self::NET.') as amount')->pluck('amount', 'type');
        $revenue = -(int) ($totals['revenue'] ?? 0);
        $expense = (int) ($totals['expense'] ?? 0);
        $invoices = DB::table('accounting_documents')->where('project_id', $project->id)->where('kind', 'invoice')->whereNotNull('posted_at')
            ->selectRaw('COALESCE(SUM(amount + tax), 0) as billed, COALESCE(SUM(paid), 0) as received')->first();

        return [
            'contract' => $project->contract_value === null ? null : (int) $project->contract_value,
            'budget' => (int) $project->budget,
            'revenue' => $revenue,
            'expense' => $expense,
            'profit' => $revenue - $expense,
            'margin' => $revenue > 0 ? (int) round(100 * ($revenue - $expense) / $revenue) : null,
            'billed' => (int) $invoices->billed,
            'received' => (int) $invoices->received,
            'receivable' => (int) $invoices->billed - (int) $invoices->received,
        ];
    }

    /**
     * Cash in and out of the project per month from journals on cash accounts. A journal counts once, by its net
     * effect on cash, so a transfer between two cash accounts does not inflate both sides.
     *
     * @return Collection<int, array{month: string, in: int, out: int, net: int, balance: int}>
     */
    public function cashflow(Project $project): Collection
    {
        $journals = DB::table('accounting_journals as j')->join('accounting_lines as l', 'l.journal_id', '=', 'j.id')
            ->join('accounting_accounts as a', 'a.id', '=', 'l.account_id')->where('j.project_id', $project->id)->where('a.is_cash', true)
            ->groupBy('j.id', 'j.date')->selectRaw('SUBSTR(j.date, 1, 7) as month, SUM('.self::NET.') as net')->get();
        $balance = 0;

        return $journals->groupBy('month')->sortKeys()->map(function (Collection $rows, string $month) use (&$balance) {
            $in = (int) $rows->where('net', '>', 0)->sum('net');
            $out = -(int) $rows->where('net', '<', 0)->sum('net');
            $balance += $in - $out;

            return ['month' => $month, 'in' => $in, 'out' => $out, 'net' => $in - $out, 'balance' => $balance];
        })->values();
    }

    /**
     * Work done by each crew in a period: daily reports, volume per work item, finished work orders, and active days.
     *
     * @return Collection<int, object>
     */
    public function crewProductivity(Project $project, string $from, string $to): Collection
    {
        $reports = DB::table('project_daily_reports as r')->leftJoin('project_work_items as w', 'w.id', '=', 'r.project_work_item_id')
            ->where('r.project_id', $project->id)->whereNotNull('r.project_team_id')->whereBetween('r.report_date', [$from, $to])
            ->get(['r.project_team_id', 'r.report_date', 'r.volume_milli', 'w.name', 'w.unit', 'w.target_milli']);
        $orders = DB::table('project_field_orders')->where('project_id', $project->id)->where('status', 'done')
            ->whereNotNull('project_team_id')->whereBetween('completed_on', [$from, $to])
            ->groupBy('project_team_id')->selectRaw('project_team_id, COUNT(*) as total')->pluck('total', 'project_team_id');

        return DB::table('project_teams as t')->leftJoin('employees as e', 'e.id', '=', 't.leader_employee_id')->where('t.project_id', $project->id)
            ->orderBy('t.name')->get(['t.id', 't.name', 'e.full_name as leader'])
            ->each(function (object $team) use ($reports, $orders) {
                $rows = $reports->where('project_team_id', $team->id);
                $team->members = DB::table('project_team_members')->where('project_team_id', $team->id)->count();
                $team->reports = $rows->count();
                $team->days = $rows->pluck('report_date')->unique()->count();
                $team->orders = (int) ($orders[$team->id] ?? 0);
                $team->per_day = $team->days > 0 ? round($team->orders / $team->days, 1) : null;
                $team->volumes = $rows->whereNotNull('name')->groupBy('name')
                    ->map(fn (Collection $items, string $name) => ['name' => $name, 'unit' => $items->first()->unit, 'milli' => (int) $items->sum('volume_milli')])->values();
            });
    }

    /**
     * Progress, money, and field figures for a page of projects in the portfolio report.
     *
     * @param  Collection<int, Project>  $projects
     * @return array<int, array<string, int|null>>
     */
    public function portfolio(Collection $projects, bool $finance): array
    {
        $ids = $projects->pluck('id');
        $targets = DB::table('project_work_items')->whereIn('project_id', $ids)->where('target_milli', '>', 0)->get(['id', 'project_id', 'target_milli']);
        $done = DB::table('project_daily_reports')->whereIn('project_work_item_id', $targets->pluck('id'))
            ->groupBy('project_work_item_id')->selectRaw('project_work_item_id, SUM(volume_milli) as total')->pluck('total', 'project_work_item_id');
        $physical = $targets->groupBy('project_id')->map(fn (Collection $items) => (int) round(100 * $items->avg(fn (object $item) => min(1, ($done[$item->id] ?? 0) / $item->target_milli))));
        $revenue = $finance ? DB::table('accounting_journals as j')->join('accounting_lines as l', 'l.journal_id', '=', 'j.id')
            ->join('accounting_accounts as a', 'a.id', '=', 'l.account_id')->whereIn('j.project_id', $ids)->where('a.type', 'revenue')
            ->groupBy('j.project_id')->selectRaw('j.project_id, -SUM('.self::NET.') as amount')->pluck('amount', 'project_id') : collect();
        $tasks = DB::table('project_milestones')->whereIn('project_id', $ids)->where('kind', 'task')->whereNotNull('starts_on')->get(['project_id', 'starts_on', 'due_on'])->groupBy('project_id');
        $openOrders = DB::table('project_field_orders')->whereIn('project_id', $ids)->whereIn('status', ProjectFieldWork::ACTIVE_STATUSES)
            ->groupBy('project_id')->selectRaw('project_id, COUNT(*) as total')->pluck('total', 'project_id');

        return $projects->mapWithKeys(fn (Project $project) => [$project->id => [
            'physical' => $physical[$project->id] ?? null,
            'planned' => $this->plannedToday($project, $tasks->get($project->id, collect())),
            'revenue' => $finance ? (int) ($revenue[$project->id] ?? 0) : null,
            'open_orders' => (int) ($openOrders[$project->id] ?? 0),
        ]])->all();
    }

    /**
     * @param  array<string, bool>  $access
     * @return array<string, mixed>
     */
    public function tabData(Request $request, Project $project, string $tab, array $access): array
    {
        if ($tab !== 'report') {
            return [];
        }
        $month = $request->validate(['month' => ['nullable', 'date_format:Y-m']])['month'] ?? today()->format('Y-m');
        $from = CarbonImmutable::parse($month.'-01');

        return [
            'curve' => $this->sCurve($project),
            'reportMonth' => $month,
            'profit' => $access['finance'] ? $this->profitability($project) : null,
            'cashflow' => $access['finance'] ? $this->cashflow($project) : null,
            'crews' => $access['employees'] ? $this->crewProductivity($project, $from->toDateString(), $from->endOfMonth()->toDateString()) : null,
            'materials' => $access['materials'] ? $this->field->materials($project) : null,
        ];
    }

    /** @param  Collection<int, object>  $tasks */
    private function plannedToday(Project $project, Collection $tasks): ?int
    {
        $today = CarbonImmutable::today();
        if ($tasks->isNotEmpty()) {
            return (int) round(100 * $tasks->avg(fn (object $task) => $this->share($today, CarbonImmutable::parse($task->starts_on), CarbonImmutable::parse($task->due_on))));
        }

        return $project->ends_on ? (int) round(100 * $this->share($today, CarbonImmutable::parse($project->starts_on), CarbonImmutable::parse($project->ends_on))) : null;
    }

    /** Share of the days from [start] to [end] that have passed by the end of [date], between 0 and 1. */
    private function share(CarbonImmutable $date, CarbonImmutable $start, CarbonImmutable $end): float
    {
        if ($date->lessThan($start)) {
            return 0;
        }
        $length = $start->diffInDays($end) + 1;

        return min(1, ($start->diffInDays($date) + 1) / $length);
    }
}
