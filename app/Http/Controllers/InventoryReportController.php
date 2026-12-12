<?php

namespace App\Http\Controllers;

use App\Models\Employee;
use App\Models\InventoryItem;
use App\Models\InventoryWarehouse;
use App\Models\Project;
use App\Services\InventoryReportService;
use App\Services\ModuleConnections;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\View\View;

class InventoryReportController extends Controller
{
    public function __construct(private InventoryReportService $reports) {}

    public function currentStock(Request $request): View
    {
        $warehouseId = $request->filled('warehouse_id') ? (int) $request->query('warehouse_id') : null;
        $search = $request->query('q');

        return view('inventory::reports.current-stock', [
            'stocks' => $this->reports->currentStock($warehouseId, is_string($search) ? $search : null),
            'warehouses' => InventoryWarehouse::where('is_active', true)->orderBy('name')->get(),
            'warehouseId' => $warehouseId,
            'search' => (string) $search,
        ]);
    }

    public function stockCard(Request $request): View
    {
        $itemId = $request->filled('item_id') ? (int) $request->query('item_id') : null;
        $warehouseId = $request->filled('warehouse_id') ? (int) $request->query('warehouse_id') : null;
        $from = $request->filled('from') ? (string) $request->query('from') : null;
        $to = $request->filled('to') ? (string) $request->query('to') : null;

        return view('inventory::reports.stock-card', [
            'card' => $this->reports->stockCard($itemId, $warehouseId, $from, $to),
            'items' => InventoryItem::orderBy('code')->get(),
            'warehouses' => InventoryWarehouse::where('is_active', true)->orderBy('name')->get(),
            'warehouseId' => $warehouseId,
            'from' => $from,
            'to' => $to,
        ]);
    }

    public function reorderAlerts(): View
    {
        return view('inventory::reports.reorder-alerts', [
            'alerts' => $this->reports->reorderAlerts(),
        ]);
    }

    public function mutations(Request $request): View
    {
        $from = (string) ($request->query('from') ?: CarbonImmutable::today()->startOfMonth()->toDateString());
        $to = (string) ($request->query('to') ?: CarbonImmutable::today()->toDateString());
        $warehouseId = $request->filled('warehouse_id') ? (int) $request->query('warehouse_id') : null;

        return view('inventory::reports.mutations', [
            'rows' => $this->reports->mutationReport($from, $to, $warehouseId),
            'warehouses' => InventoryWarehouse::where('is_active', true)->orderBy('name')->get(),
            'warehouseId' => $warehouseId,
            'from' => $from,
            'to' => $to,
        ]);
    }

    public function valuation(Request $request): View
    {
        $warehouseId = $request->filled('warehouse_id') ? (int) $request->query('warehouse_id') : null;

        return view('inventory::reports.valuation', [
            'report' => $this->reports->valuationReport($warehouseId),
            'warehouses' => InventoryWarehouse::where('is_active', true)->orderBy('name')->get(),
            'warehouseId' => $warehouseId,
        ]);
    }

    public function usage(Request $request): View
    {
        $from = $request->filled('from') ? (string) $request->query('from') : null;
        $to = $request->filled('to') ? (string) $request->query('to') : null;
        $projectId = $request->filled('project_id') && app(ModuleConnections::class)->linked('inventory', 'project') ? (int) $request->query('project_id') : null;
        $employeeId = $request->filled('employee_id') ? (int) $request->query('employee_id') : null;

        return view('inventory::reports.usage', [
            'report' => $this->reports->usageReport($from, $to, $projectId, $employeeId),
            'projects' => Project::linkedList('inventory'),
            'employees' => Employee::orderBy('full_name')->get(),
            'from' => $from,
            'to' => $to,
            'projectId' => $projectId,
            'employeeId' => $employeeId,
        ]);
    }

    public function aging(Request $request): View
    {
        $warehouseId = $request->filled('warehouse_id') ? (int) $request->query('warehouse_id') : null;
        $slowDays = max(1, (int) ($request->query('slow_days') ?: 60));

        return view('inventory::reports.aging', [
            'rows' => $this->reports->agingReport($warehouseId, $slowDays),
            'warehouses' => InventoryWarehouse::where('is_active', true)->orderBy('name')->get(),
            'warehouseId' => $warehouseId,
            'slowDays' => $slowDays,
        ]);
    }
}
