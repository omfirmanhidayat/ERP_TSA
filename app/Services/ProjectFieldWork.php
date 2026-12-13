<?php

namespace App\Services;

use App\Models\InventoryRequest;
use App\Models\Project;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Field work of a project: the work items per area or cluster with their targets, daily progress reports, work
 * orders for crews and technicians, and field issues. Volumes are kept in thousandths so 12,5 meter stays exact.
 */
class ProjectFieldWork
{
    public const ORDER_TYPES = ['install' => 'Pasang baru', 'maintenance' => 'Tiket gangguan', 'preventive' => 'Preventive', 'dismantle' => 'Dismantle', 'other' => 'Lainnya'];

    public const ORDER_STATUSES = ['inbox' => 'Inbox', 'open' => 'Terjadwal', 'in_progress' => 'Dikerjakan', 'pending' => 'Pending', 'submitted' => 'Menunggu QC', 'rejected' => 'Rework', 'done' => 'Selesai', 'cancelled' => 'Batal'];

    /** Statuses of an order that is still being worked. */
    public const ACTIVE_STATUSES = ['open', 'in_progress', 'pending', 'rejected'];

    public const SEVERITIES = ['low' => 'Rendah', 'medium' => 'Sedang', 'high' => 'Tinggi'];

    public const PERIODS = ['day' => 'per hari', 'week' => 'per minggu'];

    /** Reads a volume such as 12, 12,5, or 1.250,75 and returns it in thousandths, or null when it is not one. */
    public static function milli(mixed $value): ?int
    {
        if (! is_scalar($value)) {
            return null;
        }
        $text = trim((string) $value);
        if (preg_match('/^\d{1,3}(?:\.\d{3})+(?:,\d{1,3})?$/D', $text)) {
            $text = str_replace('.', '', $text);
        }
        if (! preg_match('/^\d{1,9}(?:[.,]\d{1,3})?$/D', $text)) {
            return null;
        }
        [$whole, $fraction] = array_pad(preg_split('/[.,]/', $text), 2, '');

        return (int) $whole * 1000 + (int) str_pad($fraction, 3, '0');
    }

    public static function quantity(int|string|null $milli): string
    {
        return rtrim(rtrim(number_format(((int) $milli) / 1000, 3, ',', '.'), '0'), ',');
    }

    /** Value for an input field: no thousands separator so it parses back the same. */
    public static function inputQuantity(int|string|null $milli): string
    {
        return $milli === null ? '' : rtrim(rtrim(number_format(((int) $milli) / 1000, 3, ',', ''), '0'), ',');
    }

    /**
     * Work items with what the daily reports realised in total, today, and this week.
     *
     * @return Collection<int, object>
     */
    public function workItems(Project $project): Collection
    {
        $today = CarbonImmutable::today();
        $weekStart = $today->startOfWeek(CarbonInterface::MONDAY)->toDateString();
        $done = DB::table('project_daily_reports')->where('project_id', $project->id)->whereNotNull('project_work_item_id')
            ->groupBy('project_work_item_id')
            ->selectRaw('project_work_item_id, SUM(volume_milli) as total, SUM(CASE WHEN report_date = ? THEN volume_milli ELSE 0 END) as today, SUM(CASE WHEN report_date >= ? THEN volume_milli ELSE 0 END) as week', [$today->toDateString(), $weekStart])
            ->get()->keyBy('project_work_item_id');

        return DB::table('project_work_items as w')->leftJoin('project_areas as a', 'a.id', '=', 'w.project_area_id')
            ->leftJoin('project_type_components as c', 'c.id', '=', 'w.project_type_component_id')
            ->where('w.project_id', $project->id)->orderByRaw('a.code IS NULL')->orderBy('a.code')
            ->orderByRaw('c.sort_order IS NULL')->orderBy('c.sort_order')->orderBy('w.id')
            ->get(['w.*', 'a.code as area_code', 'a.name as area_name', 'c.group as component_group'])
            ->each(function (object $item) use ($done) {
                $row = $done->get($item->id);
                $item->done_milli = (int) ($row->total ?? 0);
                $item->period_milli = (int) ($item->production_period === 'week' ? ($row->week ?? 0) : ($row->today ?? 0));
                $item->percent = $item->target_milli > 0 ? min(100, (int) floor(100 * $item->done_milli / $item->target_milli)) : 0;
            });
    }

    /**
     * What the project page needs for the work, field, material, and overview tabs.
     *
     * @param  array<string, bool>  $access
     * @return array<string, mixed>
     */
    public function tabData(Request $request, Project $project, string $tab, array $access): array
    {
        $hris = app(ModuleConnections::class)->linked('hris', 'project');

        return match ($tab) {
            'overview' => ['fieldSummary' => $this->summary($project)],
            'work' => $this->workTab($project),
            'field' => $this->fieldTab($request, $project, $hris),
            'inventory' => $access['materials'] ? [
                'materials' => $this->materials($project),
                'materialRequests' => InventoryRequest::with('items')->where('project_id', $project->id)->latest('id')->limit(10)->get(),
            ] : [],
            default => [],
        };
    }

    /** @return array{physical: ?int, items: int, open_orders: int, inbox_orders: int, qc_orders: int, rework_orders: int, done_orders: int, open_issues: int, high_issues: int, today_reports: int, overdue_orders: int, done_this_month: int, sla_met: ?int} */
    public function summary(Project $project): array
    {
        $items = $this->workItems($project);
        $orders = DB::table('project_field_orders')->where('project_id', $project->id)->groupBy('status')->selectRaw('status, COUNT(*) as total')->pluck('total', 'status');
        $issues = DB::table('project_issues')->where('project_id', $project->id)->where('status', 'open')->groupBy('severity')->selectRaw('severity, COUNT(*) as total')->pluck('total', 'severity');

        return [
            'physical' => self::physicalProgress($items), 'items' => $items->count(),
            'open_orders' => (int) collect(self::ACTIVE_STATUSES)->sum(fn (string $status) => (int) ($orders[$status] ?? 0)), 'done_orders' => (int) ($orders['done'] ?? 0),
            'inbox_orders' => (int) ($orders['inbox'] ?? 0), 'qc_orders' => (int) ($orders['submitted'] ?? 0), 'rework_orders' => (int) ($orders['rejected'] ?? 0),
            'open_issues' => (int) $issues->sum(), 'high_issues' => (int) ($issues['high'] ?? 0),
            'today_reports' => DB::table('project_daily_reports')->where('project_id', $project->id)->where('report_date', today()->toDateString())->count(),
            'overdue_orders' => $this->overdue(DB::table('project_field_orders')->where('project_id', $project->id))->count(),
            'done_this_month' => DB::table('project_field_orders')->where('project_id', $project->id)->where('status', 'done')
                ->whereBetween('completed_on', [today()->startOfMonth()->toDateString(), today()->toDateString()])->count(),
            'sla_met' => $this->slaMet($project),
        ];
    }

    /**
     * Orders still open past their SLA deadline, or past their scheduled day when they have none.
     *
     * @param  Builder  $query  orders, aliased or not
     */
    public function overdue(Builder $query, string $alias = ''): Builder
    {
        $column = fn (string $name) => $alias !== '' ? $alias.'.'.$name : $name;

        return $query->whereIn($column('status'), self::ACTIVE_STATUSES)->where(fn ($late) => $late
            ->where(fn ($sla) => $sla->whereNotNull($column('due_at'))->where($column('due_at'), '<', now()->toDateTimeString()))
            ->orWhere(fn ($plan) => $plan->whereNull($column('due_at'))->where($column('scheduled_on'), '<', today()->toDateString())));
    }

    /** Share of finished tickets closed within their SLA deadline, or null while none has a deadline. */
    public function slaMet(Project $project): ?int
    {
        $closed = DB::table('project_field_orders')->where('project_id', $project->id)->where('status', 'done')->whereNotNull('due_at')->whereNotNull('completed_at');
        $total = (clone $closed)->count();

        return $total ? (int) round(100 * (clone $closed)->whereColumn('completed_at', '<=', 'due_at')->count() / $total) : null;
    }

    /** @return array<string, mixed> */
    private function workTab(Project $project): array
    {
        $items = $this->workItems($project);
        $areas = DB::table('project_areas')->where('project_id', $project->id)->orderBy('code')->get();

        return [
            'workItems' => $items, 'areas' => $areas, 'physical' => self::physicalProgress($items),
            'components' => app(ProjectComponents::class)->forProject($project),
            'areaChoices' => $areas->mapWithKeys(fn (object $area) => [$area->id => $area->code.' · '.$area->name])->all(),
        ];
    }

    /** @return array<string, mixed> */
    private function fieldTab(Request $request, Project $project, bool $hris): array
    {
        $sections = ProjectWorkflow::visibleSections($project, 'field') ?: ['orders'];
        $section = in_array($request->query('section'), $sections, true) ? $request->query('section') : $sections[0];
        $filters = $request->validate([
            'status' => ['nullable', Rule::in(array_keys(self::ORDER_STATUSES))],
            'type' => ['nullable', Rule::in(array_keys(self::ORDER_TYPES))],
            'overdue' => ['nullable', 'boolean'],
            'q' => ['nullable', 'string', 'max:60'],
        ]);
        $items = $this->workItems($project);
        $data = [
            'section' => $section, 'fieldSections' => $sections, 'filters' => $filters, 'hrisLinked' => $hris, 'fieldSummary' => $this->summary($project),
            'workItemChoices' => $items->mapWithKeys(fn (object $item) => [$item->id => ($item->area_code ? $item->area_code.' · ' : '').$item->name.' ('.$item->unit.')'])->all(),
            'workItemUnits' => $items->pluck('unit', 'id')->all(),
            'areaChoices' => DB::table('project_areas')->where('project_id', $project->id)->orderBy('code')->get(['id', 'code', 'name'])
                ->mapWithKeys(fn (object $area) => [$area->id => $area->code.' · '.$area->name])->all(),
            'teamChoices' => $hris ? DB::table('project_teams')->where('project_id', $project->id)->orderBy('name')->pluck('name', 'id')->all() : [],
            'employeeChoices' => $hris ? $project->employees()->where('employment_status', 'active')->orderBy('full_name')->pluck('full_name', 'employees.id')->all() : [],
            'rateChoices' => DB::table('project_rates')->where('project_id', $project->id)->where('is_active', true)->orderBy('code')->get(['id', 'code', 'name'])
                ->mapWithKeys(fn (object $rate) => [$rate->id => $rate->code.' · '.$rate->name])->all(),
            'orderChoices' => DB::table('project_field_orders')->where('project_id', $project->id)->whereIn('status', self::ACTIVE_STATUSES)
                ->orderBy('number')->get(['id', 'number', 'title'])->mapWithKeys(fn (object $order) => [$order->id => $order->number.' · '.$order->title])->all(),
        ];

        $data += match ($section) {
            'orders' => ['fieldOrders' => DB::table('project_field_orders as o')
                ->leftJoin('project_areas as a', 'a.id', '=', 'o.project_area_id')->leftJoin('project_teams as t', 't.id', '=', 'o.project_team_id')
                ->leftJoin('employees as e', 'e.id', '=', 'o.employee_id')->where('o.project_id', $project->id)
                ->when($filters['status'] ?? null, fn ($query, $status) => $query->where('o.status', $status))
                ->when($filters['type'] ?? null, fn ($query, $type) => $query->where('o.type', $type))
                ->when($filters['overdue'] ?? false, fn ($query) => $this->overdue($query, 'o'))
                ->when($filters['q'] ?? null, fn ($query, $term) => $query->where(fn ($match) => $match->where('o.number', 'like', '%'.$term.'%')
                    ->orWhere('o.title', 'like', '%'.$term.'%')->orWhere('o.customer', 'like', '%'.$term.'%')->orWhere('o.service_id', 'like', '%'.$term.'%')->orWhere('o.external_ref', 'like', '%'.$term.'%')))
                ->orderByRaw("CASE o.status WHEN 'rejected' THEN 0 WHEN 'submitted' THEN 1 WHEN 'inbox' THEN 2 WHEN 'in_progress' THEN 3 WHEN 'open' THEN 4 WHEN 'pending' THEN 5 WHEN 'done' THEN 6 ELSE 7 END")
                ->orderByRaw("CASE o.priority WHEN 'critical' THEN 0 WHEN 'high' THEN 1 WHEN 'medium' THEN 2 WHEN 'low' THEN 3 ELSE 4 END")->orderByRaw('o.due_at IS NULL')->orderBy('o.due_at')
                ->orderByDesc('o.scheduled_on')->orderByDesc('o.id')
                ->leftJoin('project_rates as r', 'r.id', '=', 'o.project_rate_id')
                ->select('o.*', 'a.code as area_code', 't.name as team_name', 'e.full_name as technician_name', 'r.code as rate_code')->paginate(20)->withQueryString()],
            'issues' => ['issues' => DB::table('project_issues as i')->leftJoin('project_areas as a', 'a.id', '=', 'i.project_area_id')
                ->leftJoin('users as u', 'u.id', '=', 'i.reported_by')->where('i.project_id', $project->id)
                ->orderByRaw("i.status = 'resolved'")->orderByRaw("CASE i.severity WHEN 'high' THEN 0 WHEN 'medium' THEN 1 ELSE 2 END")->orderByDesc('i.reported_on')
                ->select('i.*', 'a.code as area_code', 'u.name as reporter_name')->paginate(20)->withQueryString()],
            default => ['reports' => DB::table('project_daily_reports as r')->leftJoin('project_work_items as w', 'w.id', '=', 'r.project_work_item_id')
                ->leftJoin('project_teams as t', 't.id', '=', 'r.project_team_id')->leftJoin('project_field_orders as o', 'o.id', '=', 'r.project_field_order_id')
                ->leftJoin('users as u', 'u.id', '=', 'r.reported_by')->where('r.project_id', $project->id)
                ->orderByDesc('r.report_date')->orderByDesc('r.id')
                ->select('r.*', 'w.name as item_name', 'w.unit', 't.name as team_name', 'o.number as order_number', 'u.name as reporter_name')
                ->paginate(20)->withQueryString()],
        };

        return $data;
    }

    /** Physical progress: the average completion of the work items, each capped at 100%. */
    public static function physicalProgress(Collection $items): ?int
    {
        $measured = $items->filter(fn (object $item) => $item->target_milli > 0);

        return $measured->isEmpty() ? null : (int) round($measured->avg(fn (object $item) => min(1, $item->done_milli / $item->target_milli)) * 100);
    }

    /**
     * Material issued to the project by Inventory, net of field returns, next to the volume planned in the RAB/BOQ
     * rows linked to the same item. Quantities are in the item's base unit.
     *
     * @return Collection<int, object>
     */
    public function materials(Project $project): Collection
    {
        $used = DB::table('inventory_movements')->where('project_id', $project->id)->whereIn('transaction_type', ['issue', 'return_field'])
            ->groupBy('item_id')
            ->selectRaw("item_id, SUM(CASE WHEN transaction_type = 'issue' THEN base_qty ELSE 0 END) as issued, SUM(CASE WHEN transaction_type = 'return_field' THEN base_qty ELSE 0 END) as returned, SUM(CASE WHEN transaction_type = 'issue' THEN total_cost ELSE -total_cost END) as cost")
            ->get()->keyBy('item_id');
        $planned = DB::table('project_rab_items')->where('project_id', $project->id)->whereNotNull('inventory_item_id')
            ->groupBy('inventory_item_id')->selectRaw('inventory_item_id, SUM(quantity_milli) as planned')->pluck('planned', 'inventory_item_id');

        return DB::table('inventory_items as i')->leftJoin('inventory_uoms as u', 'u.id', '=', 'i.base_uom_id')
            ->whereIn('i.id', $used->keys()->merge($planned->keys())->unique())->orderBy('i.code')
            ->get(['i.id', 'i.code', 'i.name', 'u.code as unit'])
            ->each(function (object $item) use ($used, $planned) {
                $row = $used->get($item->id);
                $item->issued = (float) ($row->issued ?? 0);
                $item->returned = (float) ($row->returned ?? 0);
                $item->net = round($item->issued - $item->returned, 3);
                $item->cost = (float) ($row->cost ?? 0);
                $item->planned = $planned->has($item->id) ? $planned[$item->id] / 1000 : null;
            });
    }

    public function nextOrderNumber(Project $project): string
    {
        $last = DB::table('project_field_orders')->where('project_id', $project->id)->where('number', 'like', 'WO-%')
            ->pluck('number')->map(fn (string $number) => (int) substr($number, 3))->max() ?? 0;

        return 'WO-'.str_pad((string) ($last + 1), 4, '0', STR_PAD_LEFT);
    }

    /**
     * Finished work orders per employee between two dates. A work order given to a technician counts for that
     * technician; one given only to a crew counts for every member of the crew.
     *
     * @return Collection<int, int> employee id => work orders
     */
    public function completedOrderCounts(Project $project, string $from, string $to): Collection
    {
        $orders = DB::table('project_field_orders')->where('project_id', $project->id)->where('status', 'done')
            ->whereBetween('completed_on', [$from, $to])->get(['id', 'employee_id', 'project_team_id']);
        $members = DB::table('project_team_members')->whereIn('project_team_id', $orders->whereNull('employee_id')->pluck('project_team_id')->filter()->unique())
            ->get()->groupBy('project_team_id');

        $counts = [];
        foreach ($orders as $order) {
            $people = $order->employee_id ? [$order->employee_id] : $members->get($order->project_team_id, collect())->pluck('employee_id')->all();
            foreach ($people as $employee) {
                $counts[$employee] = ($counts[$employee] ?? 0) + 1;
            }
        }

        return collect($counts);
    }
}
