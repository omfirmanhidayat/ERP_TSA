<?php

namespace App\Services;

use App\Models\Employee;
use App\Models\InventoryItem;
use App\Models\InventoryMovement;
use App\Models\InventoryOpname;
use App\Models\InventoryPurchaseOrder;
use App\Models\InventoryRequest;
use App\Models\InventoryStock;
use App\Models\InventoryStockLayer;
use App\Models\InventoryWarehouse;
use App\Models\Project;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Queries for Inventory dashboard KPIs, stock cards, warehouse/bin balances, reorder alerts,
 * period mutations, FIFO vs Weighted Average valuation, project/technician usage, and aging stock.
 */
class InventoryReportService
{
    public function __construct(private InventorySettingsService $settings) {}

    /** @return array<string, mixed> */
    public function overview(): array
    {
        $today = CarbonImmutable::today();
        $valuation = $this->valuationReport();
        $alerts = $this->reorderAlerts();
        $aging = $this->agingReport();
        $method = $this->settings->valuationMethod();

        $start6m = $today->startOfMonth()->subMonths(5);
        $trendBuckets = [];
        for ($i = 0; $i < 6; $i++) {
            $m = $start6m->addMonths($i);
            $key = $m->format('Y-m');
            $trendBuckets[$key] = [
                'key' => $key,
                'label' => $m->translatedFormat('M y'),
                'from' => $m->toDateString(),
                'to' => $m->endOfMonth()->toDateString(),
                'in_qty' => 0.0,
                'out_qty' => 0.0,
                'in_value' => 0.0,
                'out_value' => 0.0,
                'tx_count' => 0,
            ];
        }

        $periodMovements = InventoryMovement::whereDate('movement_date', '>=', $start6m->toDateString())
            ->get(['movement_date', 'direction', 'base_qty', 'total_cost']);

        foreach ($periodMovements as $mov) {
            $key = $mov->movement_date->format('Y-m');
            if (! isset($trendBuckets[$key])) {
                continue;
            }
            $trendBuckets[$key]['tx_count']++;
            if ($mov->direction === 'in') {
                $trendBuckets[$key]['in_qty'] = round($trendBuckets[$key]['in_qty'] + (float) $mov->base_qty, 3);
                $trendBuckets[$key]['in_value'] = round($trendBuckets[$key]['in_value'] + (float) $mov->total_cost, 2);
            } else {
                $trendBuckets[$key]['out_qty'] = round($trendBuckets[$key]['out_qty'] + (float) $mov->base_qty, 3);
                $trendBuckets[$key]['out_value'] = round($trendBuckets[$key]['out_value'] + (float) $mov->total_cost, 2);
            }
        }

        $trend6m = array_values($trendBuckets);
        $currentMonthTrend = $trend6m[array_key_last($trend6m)];
        $trendMaxValue = max(1.0, collect($trend6m)->max(fn (array $row) => max($row['in_value'], $row['out_value'])));

        $whStocks = InventoryStock::select(
            'warehouse_id',
            DB::raw('COUNT(DISTINCT CASE WHEN quantity > 0 THEN item_id END) as sku_count'),
            DB::raw('SUM(quantity) as total_qty'),
            DB::raw('SUM(quantity * avg_cost) as avg_value')
        )->groupBy('warehouse_id')->get()->keyBy('warehouse_id');

        $whLayers = InventoryStockLayer::select(
            'warehouse_id',
            DB::raw('SUM(remaining_qty * unit_cost) as fifo_value')
        )->where('remaining_qty', '>', 0)->groupBy('warehouse_id')->pluck('fifo_value', 'warehouse_id');

        $byWarehouse = InventoryWarehouse::withCount('locations')
            ->where('is_active', true)
            ->orderBy('name')
            ->get()
            ->map(function (InventoryWarehouse $wh) use ($whStocks, $whLayers, $method): array {
                $stock = $whStocks->get($wh->id);
                $avgValue = round((float) ($stock->avg_value ?? 0), 2);
                $fifoValue = round((float) ($whLayers[$wh->id] ?? 0), 2);

                return [
                    'warehouse' => $wh,
                    'locations_count' => (int) $wh->locations_count,
                    'sku_count' => (int) ($stock->sku_count ?? 0),
                    'total_qty' => round((float) ($stock->total_qty ?? 0), 3),
                    'valuation' => $method === 'fifo' ? $fifoValue : $avgValue,
                    'fifo_value' => $fifoValue,
                    'average_value' => $avgValue,
                ];
            })
            ->sortByDesc('valuation')
            ->values();

        $byCategory = $valuation['rows']
            ->groupBy(fn (array $row) => $row['item']->category?->name ?? 'Tanpa Kategori')
            ->map(function (Collection $group, string $name) use ($method): array {
                $totalValuation = $group->sum(fn (array $row) => $method === 'fifo' ? $row['fifo_value'] : $row['average_value']);

                return [
                    'name' => $name,
                    'sku_count' => $group->count(),
                    'total_qty' => round((float) $group->sum('qty'), 3),
                    'valuation' => round((float) $totalValuation, 2),
                ];
            })
            ->sortByDesc('valuation')
            ->values();

        $agingBuckets = ['0_30' => 0.0, '31_60' => 0.0, '61_90' => 0.0, 'over_90' => 0.0];
        foreach ($aging as $agingRow) {
            foreach ($agingBuckets as $bucketKey => $val) {
                $agingBuckets[$bucketKey] = round($agingBuckets[$bucketKey] + (float) ($agingRow['buckets'][$bucketKey] ?? 0), 3);
            }
        }
        $slowMovingItems = $aging->where('is_slow_moving', true)->values();

        $allRequests = InventoryRequest::get(['status', 'type', 'source']);
        $requestSummary = [
            'total' => $allRequests->count(),
            'pending' => $allRequests->where('status', 'pending')->count(),
            'approved' => $allRequests->where('status', 'approved')->count(),
            'fulfilled' => $allRequests->where('status', 'fulfilled')->count(),
            'rejected' => $allRequests->where('status', 'rejected')->count(),
            'converted' => $allRequests->where('status', 'converted')->count(),
            'mr_count' => $allRequests->where('type', 'mr')->count(),
            'pr_count' => $allRequests->where('type', 'pr')->count(),
            'mobile_count' => $allRequests->where('source', 'mobile')->count(),
            'web_count' => $allRequests->where('source', '!=', 'mobile')->count(),
        ];

        $usage90d = $this->usageReport($today->subDays(90)->toDateString(), $today->toDateString());
        $openPoQuery = InventoryPurchaseOrder::whereIn('status', ['draft', 'approved', 'partial']);

        return [
            'today' => $today,
            'sku_count' => InventoryItem::where('is_active', true)->count(),
            'warehouse_count' => $byWarehouse->count(),
            'total_qty' => round((float) InventoryStock::sum('quantity'), 3),
            'valuation_method' => $method,
            'valuation_total' => $method === 'fifo' ? $valuation['total_fifo'] : $valuation['total_average'],
            'total_fifo' => $valuation['total_fifo'],
            'total_average' => $valuation['total_average'],
            'low_stock_count' => $alerts->count(),
            'low_stock_items' => $alerts->take(6),
            'pending_requests' => $requestSummary['pending'],
            'approved_mr_waiting' => $allRequests->where('type', 'mr')->where('status', 'approved')->count(),
            'open_po' => (clone $openPoQuery)->count(),
            'open_po_amount' => round((float) (clone $openPoQuery)->sum('total_amount'), 2),
            'trend_6m' => $trend6m,
            'trend_max_value' => $trendMaxValue,
            'month_in_value' => $currentMonthTrend['in_value'],
            'month_out_value' => $currentMonthTrend['out_value'],
            'month_tx_count' => $currentMonthTrend['tx_count'],
            'by_warehouse' => $byWarehouse,
            'by_category' => $byCategory,
            'aging_buckets' => $agingBuckets,
            'slow_moving_count' => $slowMovingItems->count(),
            'slow_moving_value' => round((float) $slowMovingItems->sum('total_value'), 2),
            'slow_moving_items' => $slowMovingItems->take(5),
            'request_summary' => $requestSummary,
            'top_usage_projects' => $usage90d['by_project']->sortByDesc('net_cost')->take(5)->values(),
            'top_usage_employees' => $usage90d['by_employee']->sortByDesc('net_cost')->take(5)->values(),
            'recent_opnames' => InventoryOpname::with('warehouse')->latest('opname_date')->latest('id')->limit(3)->get(),
            'recent_movements' => InventoryMovement::with(['item.baseUom', 'warehouse', 'project', 'employee'])
                ->latest('movement_date')
                ->latest('id')
                ->limit(10)
                ->get(),
        ];
    }

    /** @return Collection<int, InventoryStock> */
    public function currentStock(?int $warehouseId = null, ?string $search = null): Collection
    {
        return InventoryStock::with(['item.category', 'item.baseUom', 'warehouse', 'location'])
            ->when($warehouseId !== null, fn ($q) => $q->where('warehouse_id', $warehouseId))
            ->when($search !== null && trim($search) !== '', function ($q) use ($search) {
                $term = '%'.trim($search).'%';
                $q->whereHas('item', fn ($iq) => $iq->where('code', 'like', $term)->orWhere('name', 'like', $term));
            })
            ->where(fn ($q) => $q->where('quantity', '>', 0)->orWhereNotNull('last_in_at'))
            ->orderBy('warehouse_id')
            ->orderBy('item_id')
            ->get();
    }

    /** @return array{item: ?InventoryItem, opening_balance: float, movements: Collection<int, InventoryMovement>, closing_balance: float} */
    public function stockCard(?int $itemId, ?int $warehouseId = null, ?string $from = null, ?string $to = null): array
    {
        $item = $itemId ? InventoryItem::with(['baseUom', 'category'])->find($itemId) : InventoryItem::with(['baseUom', 'category'])->where('is_active', true)->orderBy('code')->first();
        if (! $item) {
            return ['item' => null, 'opening_balance' => 0.0, 'movements' => collect(), 'closing_balance' => 0.0];
        }

        $baseQuery = InventoryMovement::with(['warehouse', 'location', 'uom', 'project', 'employee', 'supplier', 'creator'])
            ->where('item_id', $item->id)
            ->when($warehouseId !== null, fn ($q) => $q->where('warehouse_id', $warehouseId));

        $opening = $from
            ? (float) (clone $baseQuery)->whereDate('movement_date', '<', $from)->sum('signed_qty')
            : 0.0;

        $movements = (clone $baseQuery)
            ->when($from, fn ($q) => $q->whereDate('movement_date', '>=', $from))
            ->when($to, fn ($q) => $q->whereDate('movement_date', '<=', $to))
            ->orderBy('movement_date')
            ->orderBy('id')
            ->get();

        $running = $opening;
        foreach ($movements as $row) {
            $running = round($running + (float) $row->signed_qty, 3);
            $row->running_balance = $running;
        }

        return [
            'item' => $item,
            'opening_balance' => round($opening, 3),
            'movements' => $movements,
            'closing_balance' => round($running, 3),
        ];
    }

    /** @return Collection<int, array<string, mixed>> */
    public function reorderAlerts(): Collection
    {
        $stockTotals = InventoryStock::select('item_id', DB::raw('SUM(quantity) as total_qty'))
            ->groupBy('item_id')
            ->pluck('total_qty', 'item_id');

        return InventoryItem::with(['baseUom', 'category', 'defaultSupplier'])
            ->where('is_active', true)
            ->where('min_stock', '>', 0)
            ->orderBy('code')
            ->get()
            ->map(function (InventoryItem $item) use ($stockTotals): ?array {
                $qty = round((float) ($stockTotals[$item->id] ?? 0), 3);
                $min = round((float) $item->min_stock, 3);
                if ($qty > $min) {
                    return null;
                }

                return [
                    'item' => $item,
                    'current_qty' => $qty,
                    'min_stock' => $min,
                    'shortfall' => round(max(0, $min - $qty), 3),
                ];
            })
            ->filter()
            ->values();
    }

    /** @return Collection<int, array<string, mixed>> */
    public function mutationReport(string $from, string $to, ?int $warehouseId = null): Collection
    {
        $items = InventoryItem::with(['baseUom', 'category'])->where('is_active', true)->orderBy('code')->get();

        $before = InventoryMovement::select('item_id', DB::raw('SUM(signed_qty) as qty'))
            ->when($warehouseId !== null, fn ($q) => $q->where('warehouse_id', $warehouseId))
            ->whereDate('movement_date', '<', $from)
            ->groupBy('item_id')
            ->pluck('qty', 'item_id');

        $period = InventoryMovement::select(
            'item_id',
            DB::raw("SUM(CASE WHEN direction = 'in' THEN base_qty ELSE 0 END) as qty_in"),
            DB::raw("SUM(CASE WHEN direction = 'out' THEN base_qty ELSE 0 END) as qty_out"),
            DB::raw("SUM(CASE WHEN direction = 'in' THEN total_cost ELSE 0 END) as value_in"),
            DB::raw("SUM(CASE WHEN direction = 'out' THEN total_cost ELSE 0 END) as value_out")
        )
            ->when($warehouseId !== null, fn ($q) => $q->where('warehouse_id', $warehouseId))
            ->whereDate('movement_date', '>=', $from)
            ->whereDate('movement_date', '<=', $to)
            ->groupBy('item_id')
            ->get()
            ->keyBy('item_id');

        return $items->map(function (InventoryItem $item) use ($before, $period): array {
            $open = round((float) ($before[$item->id] ?? 0), 3);
            $in = round((float) ($period[$item->id]->qty_in ?? 0), 3);
            $out = round((float) ($period[$item->id]->qty_out ?? 0), 3);
            $close = round($open + $in - $out, 3);

            return [
                'item' => $item,
                'opening_qty' => $open,
                'in_qty' => $in,
                'out_qty' => $out,
                'closing_qty' => $close,
                'in_value' => round((float) ($period[$item->id]->value_in ?? 0), 2),
                'out_value' => round((float) ($period[$item->id]->value_out ?? 0), 2),
                'est_value' => round($close * (float) $item->avg_cost, 2),
            ];
        })->filter(fn (array $row) => $row['opening_qty'] != 0 || $row['in_qty'] != 0 || $row['out_qty'] != 0 || $row['closing_qty'] != 0)->values();
    }

    /** @return array{method: string, total_fifo: float, total_average: float, rows: Collection<int, array<string, mixed>>} */
    public function valuationReport(?int $warehouseId = null): array
    {
        $items = InventoryItem::with(['baseUom', 'category'])->where('is_active', true)->orderBy('code')->get();

        $stocks = InventoryStock::select('item_id', DB::raw('SUM(quantity) as qty'), DB::raw('SUM(quantity * avg_cost) as avg_value'))
            ->when($warehouseId !== null, fn ($q) => $q->where('warehouse_id', $warehouseId))
            ->groupBy('item_id')
            ->get()
            ->keyBy('item_id');

        $layers = InventoryStockLayer::select('item_id', DB::raw('SUM(remaining_qty) as qty'), DB::raw('SUM(remaining_qty * unit_cost) as fifo_value'), DB::raw('COUNT(*) as batches'))
            ->when($warehouseId !== null, fn ($q) => $q->where('warehouse_id', $warehouseId))
            ->where('remaining_qty', '>', 0)
            ->groupBy('item_id')
            ->get()
            ->keyBy('item_id');

        $rows = $items->map(function (InventoryItem $item) use ($stocks, $layers): ?array {
            $qty = round((float) ($stocks[$item->id]->qty ?? 0), 3);
            $fifoVal = round((float) ($layers[$item->id]->fifo_value ?? 0), 2);
            $avgVal = round((float) ($stocks[$item->id]->avg_value ?? ($qty * (float) $item->avg_cost)), 2);
            if ($qty <= 0 && $fifoVal <= 0) {
                return null;
            }

            return [
                'item' => $item,
                'qty' => $qty,
                'avg_unit_cost' => $qty > 0 ? round($avgVal / $qty, 2) : (float) $item->avg_cost,
                'average_value' => $avgVal,
                'fifo_value' => $fifoVal,
                'batches' => (int) ($layers[$item->id]->batches ?? 0),
                'variance' => round($fifoVal - $avgVal, 2),
            ];
        })->filter()->values();

        return [
            'method' => $this->settings->valuationMethod(),
            'total_fifo' => round((float) $rows->sum('fifo_value'), 2),
            'total_average' => round((float) $rows->sum('average_value'), 2),
            'rows' => $rows,
        ];
    }

    /** @return array{by_project: Collection<int, array<string, mixed>>, by_employee: Collection<int, array<string, mixed>>, movements: Collection<int, InventoryMovement>} */
    public function usageReport(?string $from = null, ?string $to = null, ?int $projectId = null, ?int $employeeId = null): array
    {
        $movements = InventoryMovement::with(['item.baseUom', 'warehouse', 'project', 'employee'])
            ->whereIn('transaction_type', ['issue', 'return_field'])
            ->when($from, fn ($q) => $q->whereDate('movement_date', '>=', $from))
            ->when($to, fn ($q) => $q->whereDate('movement_date', '<=', $to))
            ->when($projectId !== null, fn ($q) => $q->where('project_id', $projectId))
            ->when($employeeId !== null, fn ($q) => $q->where('employee_id', $employeeId))
            ->latest('movement_date')
            ->latest('id')
            ->get();

        $projects = Project::whereIn('id', $movements->pluck('project_id')->filter()->unique())->get()->keyBy('id');
        $employees = Employee::whereIn('id', $movements->pluck('employee_id')->filter()->unique())->get()->keyBy('id');

        $summarize = fn (Collection $group) => [
            'issued_qty' => round((float) $group->where('transaction_type', 'issue')->sum('base_qty'), 3),
            'returned_qty' => round((float) $group->where('transaction_type', 'return_field')->sum('base_qty'), 3),
            'net_qty' => round((float) $group->where('transaction_type', 'issue')->sum('base_qty') - (float) $group->where('transaction_type', 'return_field')->sum('base_qty'), 3),
            'net_cost' => round((float) $group->where('transaction_type', 'issue')->sum('total_cost') - (float) $group->where('transaction_type', 'return_field')->sum('total_cost'), 2),
        ];

        $byProject = $movements->whereNotNull('project_id')
            ->groupBy('project_id')
            ->map(fn (Collection $group, $id) => [
                'project' => $projects[$id] ?? null,
                ...$summarize($group),
            ])
            ->values();

        $byEmployee = $movements->whereNotNull('employee_id')
            ->groupBy('employee_id')
            ->map(fn (Collection $group, $id) => [
                'employee' => $employees[$id] ?? null,
                ...$summarize($group),
            ])
            ->values();

        return [
            'by_project' => $byProject,
            'by_employee' => $byEmployee,
            'movements' => $movements,
        ];
    }

    /** @return Collection<int, array<string, mixed>> */
    public function agingReport(?int $warehouseId = null, int $slowDays = 60): Collection
    {
        $today = CarbonImmutable::today();
        $layers = InventoryStockLayer::with(['item.baseUom', 'item.category', 'warehouse'])
            ->when($warehouseId !== null, fn ($q) => $q->where('warehouse_id', $warehouseId))
            ->where('remaining_qty', '>', 0)
            ->get()
            ->groupBy('item_id');

        $lastOuts = InventoryMovement::select('item_id', DB::raw('MAX(movement_date) as last_out'))
            ->whereIn('transaction_type', ['issue', 'transfer_out', 'return_supplier'])
            ->when($warehouseId !== null, fn ($q) => $q->where('warehouse_id', $warehouseId))
            ->groupBy('item_id')
            ->pluck('last_out', 'item_id');

        return $layers->map(function (Collection $itemLayers, int $itemId) use ($today, $lastOuts, $slowDays): array {
            /** @var InventoryItem $item */
            $item = $itemLayers->first()->item;
            $buckets = ['0_30' => 0.0, '31_60' => 0.0, '61_90' => 0.0, 'over_90' => 0.0];
            $totalQty = 0.0;
            $totalValue = 0.0;
            $maxAge = 0;

            foreach ($itemLayers as $layer) {
                $age = max(0, $layer->received_date->diffInDays($today));
                $qty = (float) $layer->remaining_qty;
                $totalQty += $qty;
                $totalValue += $qty * (float) $layer->unit_cost;
                $maxAge = max($maxAge, $age);

                match (true) {
                    $age <= 30 => $buckets['0_30'] += $qty,
                    $age <= 60 => $buckets['31_60'] += $qty,
                    $age <= 90 => $buckets['61_90'] += $qty,
                    default => $buckets['over_90'] += $qty,
                };
            }

            $lastOut = isset($lastOuts[$itemId]) ? CarbonImmutable::parse($lastOuts[$itemId]) : null;
            $idleDays = $lastOut ? (int) $lastOut->diffInDays($today) : $maxAge;

            return [
                'item' => $item,
                'total_qty' => round($totalQty, 3),
                'total_value' => round($totalValue, 2),
                'buckets' => array_map(fn (float $v) => round($v, 3), $buckets),
                'max_age_days' => (int) $maxAge,
                'last_out_date' => $lastOut?->toDateString(),
                'idle_days' => $idleDays,
                'is_slow_moving' => $idleDays >= $slowDays,
            ];
        })->sortByDesc('max_age_days')->values();
    }
}
