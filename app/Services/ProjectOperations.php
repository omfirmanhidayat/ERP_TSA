<?php

namespace App\Services;

use App\Http\Controllers\ProjectClosingController;
use App\Models\PayrollPeriod;
use App\Models\Project;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** What the operations tabs of an IKR, Maintenance, or Dismantle project show: PM, SLA, customers, reconciliation, billing, fees, and profit. */
class ProjectOperations
{
    /** @var array<string, string> */
    public const TABS = ['pm' => 'Preventive', 'sla' => 'SLA', 'customers' => 'Pelanggan Aktif', 'recon' => 'Rekonsiliasi', 'billing' => 'Penagihan', 'fees' => 'Fee Teknisi', 'profit' => 'Profitabilitas'];

    public function __construct(private readonly ProjectClosing $closing) {}

    /**
     * Tabs of this group the user may open on the project.
     *
     * @return array<string, string>
     */
    public function tabs(Project $project, User $user): array
    {
        $workflow = ProjectWorkflow::of($project);
        $amounts = $user->can('project.amounts.view');

        return array_filter([
            'pm' => $workflow === 'maintenance' ? self::TABS['pm'] : null,
            'sla' => $workflow === 'maintenance' ? self::TABS['sla'] : null,
            'customers' => $workflow === 'maintenance' && ($user->can('project.customers.manage') || $user->can('project.documents.view')) ? self::TABS['customers'] : null,
            'recon' => $workflow !== 'nro' && ($user->can('project.recon.manage') || $user->can('project.reports.view')) ? self::TABS['recon'] : null,
            'billing' => $user->can('project.billing.manage') || ($amounts && $user->can('project.documents.view')) ? self::TABS['billing'] : null,
            'fees' => $workflow !== 'nro' && ($user->can('project.fees.manage') || ($amounts && $user->can('project.reports.view'))) ? self::TABS['fees'] : null,
            'profit' => $amounts && $user->can('project.reports.view') ? self::TABS['profit'] : null,
        ]);
    }

    /** @return array<string, mixed> */
    public function tabData(Request $request, Project $project, string $tab): array
    {
        $month = $request->validate(['month' => ['nullable', 'date_format:Y-m']])['month'] ?? null;
        $start = $month ? CarbonImmutable::parse($month.'-01') : CarbonImmutable::today()->startOfMonth();
        $range = [$start->toDateString(), $start->endOfMonth()->toDateString()];

        return match ($tab) {
            'pm' => $this->pm($project, $start),
            'sla' => ['month' => $start, 'sla' => $this->closing->sla($project, ...$range), 'target' => $project->sla_target_percent,
                'trend' => collect(range(5, 0))->map(fn (int $back) => [$start->subMonths($back), $this->closing->sla($project, $start->subMonths($back)->toDateString(), $start->subMonths($back)->endOfMonth()->toDateString())]),
                'repeats' => DB::table('project_field_orders')->where('project_id', $project->id)->where('type', 'maintenance')->whereNotNull('service_id')
                    ->whereBetween('reported_at', [$start->subDays(30)->toDateString().' 00:00:00', $range[1].' 23:59:59'])->groupBy('service_id')
                    ->havingRaw('COUNT(*) > 1')->selectRaw('service_id, MAX(customer) as customer, COUNT(*) as total, MAX(reported_at) as last_at')->orderByDesc('total')->limit(20)->get(),
                'late' => DB::table('project_field_orders as o')->leftJoin('project_rates as r', 'r.id', '=', 'o.project_rate_id')->where('o.project_id', $project->id)
                    ->where('o.type', 'maintenance')->whereNotNull('o.due_at')->whereBetween('o.reported_at', [$range[0].' 00:00:00', $range[1].' 23:59:59'])
                    ->whereColumn('o.completed_at', '>', 'o.due_at')->orderByDesc('o.completed_at')->limit(50)->get(['o.*', 'r.penalty_amount'])],
            'customers' => $this->customers($project, $request),
            'recon' => $this->recon($project, $request),
            'billing' => $this->billing($project, $request),
            'fees' => ['month' => $start, 'fees' => $this->closing->fees($project, ...$range)->each(fn (object $row) => $row->fee = $this->closing->feeFor($project, $row->net)),
                'scheme' => DB::table('payroll_project_wo_schemes')->where('project_id', $project->id)->exists(),
                'periods' => app(ModuleConnections::class)->linked('hris', 'project')
                    ? PayrollPeriod::query()->whereIn('status', ['draft', 'calculated'])->orderByDesc('ends_on')->limit(6)->get()->mapWithKeys(fn (PayrollPeriod $period) => [$period->id => $period->period_code.' · '.$period->title()])->all()
                    : []],
            'profit' => ['rows' => $this->closing->profitability($project), 'model' => ProjectOrders::billingModel($project), 'flatRate' => $project->flat_rate],
            'inventory' => $this->fieldMaterials($project),
            default => [],
        };
    }

    /**
     * Figures for the operations panel on the project overview.
     *
     * @return array{model: string, active: ?int, outstanding: ?int, overdue: int, recon: ?object, unreconciled: int}
     */
    public function overview(Project $project, User $user): array
    {
        $recon = DB::table('project_recons')->where('project_id', $project->id)->orderByDesc('period_end')->first(['id', 'number', 'period_end', 'status']);
        $billed = DB::table('project_invoices')->where('project_id', $project->id)->whereIn('status', ['draft', 'sent']);

        return [
            'model' => ProjectOrders::billingModel($project),
            'active' => ProjectOrders::billingModel($project) === 'flat_active' ? $this->closing->activeCustomers($project, today()->toDateString()) : null,
            'outstanding' => $user->can('project.amounts.view') && $user->can('project.documents.view') ? (int) (clone $billed)->sum('net') : null,
            'overdue' => (clone $billed)->where('status', 'sent')->whereNotNull('due_on')->where('due_on', '<', today()->toDateString())->count(),
            'recon' => $recon,
            'unreconciled' => $this->closing->candidates($project, '1900-01-01', today()->toDateString())->count(),
        ];
    }

    /** @return array<string, mixed> */
    public function fieldMaterials(Project $project): array
    {
        $devices = DB::table('project_order_devices as d')->join('project_field_orders as o', 'o.id', '=', 'd.project_field_order_id')
            ->where('d.project_id', $project->id)->orderByRaw('d.project_device_handover_id IS NOT NULL')->orderBy('o.number')->orderBy('d.id')
            ->get(['d.*', 'o.number', 'o.customer']);
        $counts = $devices->countBy('status');
        $settled = $devices->whereIn('status', ['retrieved', 'failed', 'lost', 'damaged'])->count();

        return [
            'orderUsage' => DB::table('project_order_materials as m')->join('project_field_orders as o', 'o.id', '=', 'm.project_field_order_id')
                ->where('o.project_id', $project->id)->groupBy('m.name', 'm.unit')->orderBy('m.name')
                ->selectRaw('m.name, m.unit, SUM(m.quantity_milli) as quantity, COUNT(DISTINCT m.project_field_order_id) as orders')->get(),
            'minimums' => DB::table('project_stock_minimums as s')->join('inventory_items as i', 'i.id', '=', 's.inventory_item_id')
                ->leftJoin('project_areas as a', 'a.id', '=', 's.project_area_id')->where('s.project_id', $project->id)->orderBy('i.name')
                ->get(['s.*', 'i.code as item_code', 'i.name as item_name', 'a.code as area_code'])
                ->each(fn (object $row) => $row->stock = (float) DB::table('inventory_stocks')->where('item_id', $row->inventory_item_id)->sum('quantity')),
            'deviceRows' => $devices, 'deviceCounts' => $counts,
            'retrievalRate' => $settled ? (int) round(100 * (($counts['retrieved'] ?? 0) + ($counts['damaged'] ?? 0)) / $settled) : null,
            'salvages' => DB::table('project_salvages as s')->leftJoin('project_field_orders as o', 'o.id', '=', 's.project_field_order_id')
                ->leftJoin('project_areas as a', 'a.id', '=', 's.project_area_id')->where('s.project_id', $project->id)->orderByDesc('s.recovered_on')->orderByDesc('s.id')
                ->limit(100)->get(['s.*', 'o.number as order_number', 'a.code as area_code']),
            'itemChoices' => DB::table('inventory_items')->where('is_active', true)->orderBy('name')->limit(500)->get(['id', 'code', 'name'])
                ->mapWithKeys(fn (object $item) => [$item->id => $item->code.' · '.$item->name])->all(),
            'areaChoices' => DB::table('project_areas')->where('project_id', $project->id)->orderBy('code')->get()->mapWithKeys(fn (object $area) => [$area->id => $area->code.' · '.$area->name])->all(),
        ];
    }

    /** @return array<string, mixed> */
    private function pm(Project $project, CarbonImmutable $start): array
    {
        $base = DB::table('project_field_orders')->where('project_id', $project->id)->where('type', 'preventive');

        return [
            'month' => $start,
            'plan' => (clone $base)->where('scheduled_on', '>=', $start->subMonths(5)->toDateString())->where('scheduled_on', '<=', $start->endOfMonth()->toDateString())
                ->get(['scheduled_on', 'status'])->groupBy(fn (object $order) => substr($order->scheduled_on, 0, 7))
                ->map(fn ($orders) => ['planned' => $orders->where('status', '!=', 'cancelled')->count(), 'done' => $orders->where('status', 'done')->count()]),
            'visits' => DB::table('project_field_orders as o')->leftJoin('project_network_points as p', 'p.id', '=', 'o.network_point_id')
                ->leftJoin('project_areas as a', 'a.id', '=', 'o.project_area_id')->leftJoin('project_teams as t', 't.id', '=', 'o.project_team_id')
                ->where('o.project_id', $project->id)->where('o.type', 'preventive')->whereBetween('o.scheduled_on', [$start->toDateString(), $start->endOfMonth()->toDateString()])
                ->orderBy('o.scheduled_on')->orderBy('o.id')->get(['o.*', 'p.code as point_code', 'p.type as point_type', 'a.code as area_code', 't.name as team_name']),
            'points' => DB::table('project_network_points')->where('project_id', $project->id)->whereIn('type', ['odp', 'odc'])->orderBy('type')->orderBy('code')
                ->get(['id', 'type', 'code'])->mapWithKeys(fn (object $point) => [$point->id => strtoupper($point->type).' '.$point->code])->all(),
            'qcTemplates' => DB::table('project_qc_templates')->where('is_active', true)->orderBy('name')->pluck('name', 'id')->all(),
            'pmRates' => DB::table('project_rates')->where('project_id', $project->id)->where('kind', 'preventive')->where('is_active', true)->pluck('name', 'id')->all(),
            'teamChoices' => DB::table('project_teams')->where('project_id', $project->id)->orderBy('name')->pluck('name', 'id')->all(),
            'areaChoices' => DB::table('project_areas')->where('project_id', $project->id)->orderBy('code')->get()->mapWithKeys(fn (object $area) => [$area->id => $area->code.' · '.$area->name])->all(),
        ];
    }

    /** @return array<string, mixed> */
    private function customers(Project $project, Request $request): array
    {
        $snapshots = DB::table('project_customer_snapshots')->where('project_id', $project->id)->orderByDesc('period')->limit(24)->get();
        $snapshots->each(function (object $snapshot, int $index) use ($snapshots) {
            $previous = $snapshots->get($index + 1);
            $snapshot->change = $previous ? $snapshot->active_count - $previous->active_count : null;
            $snapshot->previous_id = $previous?->id;
        });
        $chosen = $request->validate(['snapshot' => ['nullable', 'integer']])['snapshot'] ?? $snapshots->first()?->id;
        $current = $snapshots->firstWhere('id', $chosen);
        $diff = null;
        if ($current && $current->previous_id) {
            $now = DB::table('project_customer_rows')->where('project_customer_snapshot_id', $current->id);
            $before = DB::table('project_customer_rows')->where('project_customer_snapshot_id', $current->previous_id);
            if ((clone $now)->exists() && (clone $before)->exists()) {
                $diff = [
                    'new' => (clone $now)->whereNotIn('service_id', (clone $before)->select('service_id'))->orderBy('service_id')->limit(200)->get(),
                    'gone' => (clone $before)->whereNotIn('service_id', (clone $now)->select('service_id'))->orderBy('service_id')->limit(200)->get(),
                ];
            }
        }

        return ['snapshots' => $snapshots, 'current' => $current, 'diff' => $diff];
    }

    /** @return array<string, mixed> */
    private function recon(Project $project, Request $request): array
    {
        $recons = DB::table('project_recons as r')->leftJoin('project_recon_lines as l', 'l.project_recon_id', '=', 'r.id')
            ->where('r.project_id', $project->id)->groupBy('r.id', 'r.number', 'r.period_start', 'r.period_end', 'r.status', 'r.active_count', 'r.sla_percent', 'r.agreed_on')
            ->orderByDesc('r.period_end')->orderByDesc('r.id')
            ->selectRaw("r.id, r.number, r.period_start, r.period_end, r.status, r.active_count, r.sla_percent, r.agreed_on, COUNT(l.id) as line_count, SUM(CASE WHEN l.result = 'valid' THEN 1 ELSE 0 END) as valid_count, SUM(CASE WHEN l.result IN ('reject', 'pending', 'missing_isp', 'missing_ours') THEN 1 ELSE 0 END) as issue_count")
            ->limit(24)->get();
        $filters = $request->validate(['recon' => ['nullable', 'integer'], 'result' => ['nullable', Rule::in(array_keys(ProjectClosing::RESULTS))]]);
        $current = $recons->firstWhere('id', $filters['recon'] ?? $recons->first()?->id);
        $data = ['recons' => $recons, 'current' => $current, 'resultFilter' => $filters['result'] ?? null, 'suggested' => ProjectClosing::suggestedPeriod($project), 'model' => ProjectOrders::billingModel($project)];
        if ($current) {
            $row = DB::table('project_recons')->find($current->id);
            $data += [
                'lines' => DB::table('project_recon_lines as l')->leftJoin('project_field_orders as o', 'o.id', '=', 'l.project_field_order_id')
                    ->leftJoin('employees as e', 'e.id', '=', 'o.employee_id')->where('l.project_recon_id', $current->id)
                    ->when($filters['result'] ?? null, fn ($query, $result) => $query->where('l.result', $result))
                    ->orderByRaw("CASE l.result WHEN 'missing_ours' THEN 0 WHEN 'missing_isp' THEN 1 WHEN 'reject' THEN 2 WHEN 'pending' THEN 3 ELSE 4 END")->orderBy('o.completed_on')
                    ->select('l.*', 'o.number', 'o.customer', 'o.completed_on', 'o.type', 'e.full_name as technician')->paginate(50)->withQueryString(),
                'summary' => DB::table('project_recon_lines')->where('project_recon_id', $current->id)->groupBy('result')
                    ->selectRaw('result, COUNT(*) as total, SUM(amount) as amount, SUM(penalty) as penalty')->get()->keyBy('result'),
                'devices' => app(ProjectClosingController::class)->deviceSummary($project, $row),
                'sla' => $this->closing->sla($project, $current->period_start, $current->period_end),
                'invoicePreview' => $current->status === 'agreed' ? $this->closing->invoiceFor($project, $row) : null,
                'invoiced' => DB::table('project_invoices')->where('project_recon_id', $current->id)->where('status', '!=', 'cancelled')->value('number'),
            ];
        }

        return $data;
    }

    /** @return array<string, mixed> */
    private function billing(Project $project, Request $request): array
    {
        $invoices = DB::table('project_invoices')->where('project_id', $project->id)->orderByDesc('issued_on')->orderByDesc('id')->paginate(20)->withQueryString();
        $chosen = $request->validate(['invoice' => ['nullable', 'integer']])['invoice'] ?? null;
        $current = $chosen ? DB::table('project_invoices')->where('project_id', $project->id)->where('id', $chosen)->first() : null;
        $billed = DB::table('project_invoices')->where('project_id', $project->id)->where('status', '!=', 'cancelled');
        $sources = DB::table('project_recons')->where('project_id', $project->id)->where('status', 'agreed')
            ->whereNotIn('id', (clone $billed)->whereNotNull('project_recon_id')->select('project_recon_id'))->orderByDesc('period_end')
            ->get(['id', 'number', 'period_start', 'period_end'])->mapWithKeys(fn (object $recon) => ['recon:'.$recon->id => $recon->number.' · '.CarbonImmutable::parse($recon->period_start)->translatedFormat('j M').' – '.CarbonImmutable::parse($recon->period_end)->translatedFormat('j M Y')])
            ->merge(DB::table('project_payment_terms')->where('project_id', $project->id)
                ->whereNotIn('id', (clone $billed)->whereNotNull('project_payment_term_id')->select('project_payment_term_id'))->orderBy('planned_on')
                ->get(['id', 'name', 'percent'])->mapWithKeys(fn (object $term) => ['term:'.$term->id => 'Termin '.$term->name.' ('.rtrim(rtrim((string) $term->percent, '0'), '.').'%)']))->all();

        return [
            'invoices' => $invoices, 'current' => $current, 'sources' => $sources, 'model' => ProjectOrders::billingModel($project),
            'followups' => $current ? DB::table('project_invoice_followups as f')->leftJoin('users as u', 'u.id', '=', 'f.user_id')->where('f.project_invoice_id', $current->id)
                ->orderByDesc('f.followed_on')->orderByDesc('f.id')->get(['f.*', 'u.name as user_name']) : collect(),
            'accounting' => $current ? DB::table('accounting_documents')->where('project_invoice_id', $current->id)->first(['number', 'date', 'due_date', 'amount', 'paid']) : null,
            'totals' => [
                'outstanding' => (int) (clone $billed)->whereIn('status', ['draft', 'sent'])->sum('net'),
                'overdue' => (int) (clone $billed)->where('status', 'sent')->whereNotNull('due_on')->where('due_on', '<', today()->toDateString())->sum('net'),
                'paid' => (int) (clone $billed)->where('status', 'paid')->sum('net'),
                'followups' => DB::table('project_invoice_followups as f')->join('project_invoices as i', 'i.id', '=', 'f.project_invoice_id')
                    ->where('i.project_id', $project->id)->where('i.status', 'sent')->whereNotNull('f.next_on')->where('f.next_on', '<=', today()->toDateString())->count(),
            ],
        ];
    }
}
