<?php

namespace App\Http\Controllers;

use App\Models\Employee;
use App\Models\InventoryItem;
use App\Models\InventoryLocation;
use App\Models\InventoryPurchaseOrder;
use App\Models\InventoryRequest;
use App\Models\InventorySupplier;
use App\Models\InventoryUom;
use App\Models\InventoryWarehouse;
use App\Models\Project;
use App\Services\InventoryAccess;
use App\Services\InventoryWorkflowService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class InventoryRequestController extends Controller
{
    public function __construct(private InventoryWorkflowService $workflow) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        $canViewAll = InventoryAccess::can($user, 'inventory.requests.approve')
            || InventoryAccess::can($user, 'inventory.transactions.view')
            || InventoryAccess::can($user, 'inventory.reports.view');

        $requests = InventoryRequest::with(['items.item.baseUom', 'items.uom', 'approvals.approver', 'warehouse', 'project', 'employee', 'requester'])
            ->when(! $canViewAll, fn ($q) => $q->where(fn ($sub) => $sub->where('requested_by', $user->id)->orWhere('employee_id', $user->employee?->id)))
            ->when($request->filled('type'), fn ($q) => $q->where('type', $request->query('type')))
            ->latest('id')
            ->paginate(20)
            ->withQueryString();

        return view('inventory::requests.index', [
            'requests' => $requests,
            'pendingIds' => $this->workflow->pendingFor($user)->pluck('id')->all(),
            'items' => InventoryItem::with('baseUom')->where('is_active', true)->orderBy('code')->get(),
            'warehouses' => InventoryWarehouse::with('locations')->where('is_active', true)->orderBy('name')->get(),
            'locations' => InventoryLocation::with('warehouse')->where('is_active', true)->orderBy('code')->get(),
            'uoms' => InventoryUom::where('is_active', true)->orderBy('code')->get(),
            'projects' => Project::orderBy('name')->get(),
            'employees' => Employee::where('employment_status', 'active')->orderBy('full_name')->get(),
            'suppliers' => InventorySupplier::where('is_active', true)->orderBy('name')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'type' => ['required', Rule::in(['mr', 'pr'])],
            'request_date' => ['required', 'date'],
            'needed_date' => ['nullable', 'date'],
            'warehouse_id' => ['nullable', 'exists:inventory_warehouses,id'],
            'project_id' => ['nullable', 'exists:projects,id'],
            'employee_id' => ['nullable', 'exists:employees,id'],
            'notes' => ['nullable', 'string', 'max:500'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.item_id' => ['required', 'exists:inventory_items,id'],
            'items.*.uom_id' => ['nullable', 'exists:inventory_uoms,id'],
            'items.*.quantity' => ['required', 'numeric', 'gt:0'],
        ]);

        $created = $this->workflow->createRequest($data['type'], $data, $request->user(), 'web');

        return back()->with('status', (InventoryRequest::TYPES[$created->type] ?? 'Permintaan')." {$created->document_number} diajukan.");
    }

    public function decide(Request $request, InventoryRequest $inventoryRequest): RedirectResponse
    {
        $data = $request->validate([
            'decision' => ['required', Rule::in(['approve', 'reject'])],
            'notes' => ['nullable', 'string', 'max:255'],
        ]);

        $updated = $this->workflow->decideApproval($inventoryRequest, $data['decision'], $request->user(), $data['notes'] ?? null);

        return back()->with('status', "Keputusan untuk {$updated->document_number} disimpan.");
    }

    public function fulfill(Request $request, InventoryRequest $inventoryRequest): RedirectResponse
    {
        $data = $request->validate([
            'warehouse_id' => ['required', 'exists:inventory_warehouses,id'],
            'location_id' => ['nullable', 'exists:inventory_locations,id'],
            'movement_date' => ['required', 'date'],
            'notes' => ['nullable', 'string', 'max:500'],
            'quantities' => ['required', 'array'],
            'quantities.*' => ['required', 'numeric', 'min:0'],
        ]);

        $this->workflow->fulfillMaterialRequest(
            $inventoryRequest,
            (int) $data['warehouse_id'],
            $data['quantities'],
            $data['location_id'] ?? null,
            $data['movement_date'],
            $data['notes'] ?? null,
            $request->user()
        );

        return back()->with('status', "Barang untuk {$inventoryRequest->document_number} berhasil diserahkan dari gudang.");
    }

    public function purchaseOrders(): View
    {
        return view('inventory::requests.purchase-orders', [
            'orders' => InventoryPurchaseOrder::with(['supplier', 'warehouse', 'project', 'request', 'items.item', 'items.uom', 'creator', 'approver'])
                ->latest('id')
                ->paginate(20),
            'approvedPrs' => InventoryRequest::with(['items.item.baseUom', 'items.uom', 'project'])
                ->where('type', 'pr')
                ->where('status', 'approved')
                ->latest('id')
                ->get(),
            'suppliers' => InventorySupplier::where('is_active', true)->orderBy('name')->get(),
            'warehouses' => InventoryWarehouse::where('is_active', true)->orderBy('name')->get(),
            'items' => InventoryItem::with('baseUom')->where('is_active', true)->orderBy('code')->get(),
            'uoms' => InventoryUom::where('is_active', true)->orderBy('code')->get(),
            'projects' => Project::orderBy('name')->get(),
        ]);
    }

    public function storePurchaseOrder(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'request_id' => ['nullable', 'exists:inventory_requests,id'],
            'order_date' => ['required', 'date'],
            'expected_date' => ['nullable', 'date'],
            'supplier_id' => ['required', 'exists:inventory_suppliers,id'],
            'warehouse_id' => ['required', 'exists:inventory_warehouses,id'],
            'project_id' => ['nullable', 'exists:projects,id'],
            'notes' => ['nullable', 'string', 'max:500'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.item_id' => ['required', 'exists:inventory_items,id'],
            'items.*.uom_id' => ['nullable', 'exists:inventory_uoms,id'],
            'items.*.quantity' => ['required', 'numeric', 'gt:0'],
            'items.*.unit_price' => ['required', 'numeric', 'min:0'],
        ]);

        $fromPr = isset($data['request_id']) ? InventoryRequest::findOrFail((int) $data['request_id']) : null;
        $po = $this->workflow->createPurchaseOrder($data, $request->user(), $fromPr);

        return back()->with('status', "Purchase Order {$po->document_number} berhasil dibuat.");
    }

    public function approvePurchaseOrder(Request $request, InventoryPurchaseOrder $purchaseOrder): RedirectResponse
    {
        $po = $this->workflow->approvePurchaseOrder($purchaseOrder, $request->user());

        return back()->with('status', "Purchase Order {$po->document_number} disetujui dan siap diterima di GRN.");
    }
}
