<?php

namespace App\Http\Controllers;

use App\Models\Employee;
use App\Models\InventoryItem;
use App\Models\InventoryLocation;
use App\Models\InventoryMovement;
use App\Models\InventoryOpname;
use App\Models\InventoryPurchaseOrder;
use App\Models\InventorySupplier;
use App\Models\InventoryUom;
use App\Models\InventoryWarehouse;
use App\Models\Project;
use App\Models\ProjectClient;
use App\Services\InventoryStockService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class InventoryTransactionController extends Controller
{
    public function __construct(private InventoryStockService $stock) {}

    public function grn(): View
    {
        return view('inventory::transactions.grn', [
            'movements' => InventoryMovement::with(['item.baseUom', 'warehouse', 'location', 'uom', 'supplier', 'creator'])
                ->where('transaction_type', 'grn')
                ->latest('movement_date')
                ->latest('id')
                ->paginate(20),
            'openPos' => InventoryPurchaseOrder::with(['supplier', 'warehouse', 'items.item', 'items.uom'])
                ->whereIn('status', ['approved', 'partial'])
                ->latest('id')
                ->get(),
            ...$this->formReferences(),
        ]);
    }

    public function storeGrn(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'movement_date' => ['required', 'date'],
            'item_id' => ['required', 'exists:inventory_items,id'],
            'warehouse_id' => ['required', 'exists:inventory_warehouses,id'],
            'location_id' => ['nullable', 'exists:inventory_locations,id'],
            'uom_id' => ['nullable', 'exists:inventory_uoms,id'],
            'quantity' => ['required', 'numeric', 'gt:0'],
            'unit_cost' => ['nullable', 'numeric', 'min:0'],
            'supplier_id' => ['nullable', 'exists:inventory_suppliers,id'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $movement = $this->stock->recordIn([
            'item_id' => (int) $data['item_id'],
            'warehouse_id' => (int) $data['warehouse_id'],
            'location_id' => $data['location_id'] ?? null,
            'uom_id' => $data['uom_id'] ?? null,
            'quantity' => (float) $data['quantity'],
            'unit_cost' => isset($data['unit_cost']) ? (float) $data['unit_cost'] : null,
            'date' => $data['movement_date'],
            'transaction_type' => 'grn',
            'supplier_id' => $data['supplier_id'] ?? null,
            'notes' => $data['notes'] ?? null,
        ], $request->user());

        return back()->with('status', "Barang masuk {$movement->document_number} berhasil dicatat.");
    }

    public function storeGrnFromPo(Request $request, InventoryPurchaseOrder $purchaseOrder): RedirectResponse
    {
        $data = $request->validate([
            'movement_date' => ['required', 'date'],
            'notes' => ['nullable', 'string', 'max:500'],
            'lines' => ['required', 'array'],
            'lines.*.po_item_id' => ['required', 'integer'],
            'lines.*.receive_qty' => ['required', 'numeric', 'min:0'],
            'lines.*.location_id' => ['nullable', 'exists:inventory_locations,id'],
        ]);

        $movements = $this->stock->receiveFromPo($purchaseOrder, $data['lines'], [
            'date' => $data['movement_date'],
            'notes' => $data['notes'] ?? null,
        ], $request->user());

        return back()->with('status', 'Penerimaan PO '.$movements[0]->document_number.' berhasil diposting.');
    }

    public function issue(): View
    {
        return view('inventory::transactions.issue', [
            'movements' => InventoryMovement::with(['item.baseUom', 'warehouse', 'location', 'uom', 'project', 'employee', 'client', 'creator'])
                ->where('transaction_type', 'issue')
                ->latest('movement_date')
                ->latest('id')
                ->paginate(20),
            ...$this->formReferences(),
        ]);
    }

    public function storeIssue(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'movement_date' => ['required', 'date'],
            'item_id' => ['required', 'exists:inventory_items,id'],
            'warehouse_id' => ['required', 'exists:inventory_warehouses,id'],
            'location_id' => ['nullable', 'exists:inventory_locations,id'],
            'uom_id' => ['nullable', 'exists:inventory_uoms,id'],
            'quantity' => ['required', 'numeric', 'gt:0'],
            'project_id' => ['nullable', 'exists:projects,id'],
            'employee_id' => ['nullable', 'exists:employees,id'],
            'project_client_id' => ['nullable', 'exists:project_clients,id'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $movement = $this->stock->recordOut([
            'item_id' => (int) $data['item_id'],
            'warehouse_id' => (int) $data['warehouse_id'],
            'location_id' => $data['location_id'] ?? null,
            'uom_id' => $data['uom_id'] ?? null,
            'quantity' => (float) $data['quantity'],
            'date' => $data['movement_date'],
            'transaction_type' => 'issue',
            'project_id' => $data['project_id'] ?? null,
            'employee_id' => $data['employee_id'] ?? null,
            'project_client_id' => $data['project_client_id'] ?? null,
            'notes' => $data['notes'] ?? null,
        ], $request->user());

        return back()->with('status', "Barang keluar {$movement->document_number} berhasil dicatat.");
    }

    public function transfer(): View
    {
        return view('inventory::transactions.transfer', [
            'movements' => InventoryMovement::with(['item.baseUom', 'warehouse', 'location', 'uom', 'creator'])
                ->whereIn('transaction_type', ['transfer_out', 'transfer_in'])
                ->latest('movement_date')
                ->latest('id')
                ->paginate(24),
            ...$this->formReferences(),
        ]);
    }

    public function storeTransfer(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'movement_date' => ['required', 'date'],
            'item_id' => ['required', 'exists:inventory_items,id'],
            'from_warehouse_id' => ['required', 'exists:inventory_warehouses,id'],
            'from_location_id' => ['nullable', 'exists:inventory_locations,id'],
            'to_warehouse_id' => ['required', 'exists:inventory_warehouses,id'],
            'to_location_id' => ['nullable', 'exists:inventory_locations,id'],
            'uom_id' => ['nullable', 'exists:inventory_uoms,id'],
            'quantity' => ['required', 'numeric', 'gt:0'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $result = $this->stock->transfer([
            ...$data,
            'date' => $data['movement_date'],
        ], $request->user());

        return back()->with('status', "Transfer antar gudang {$result['out']->document_number} berhasil dicatat.");
    }

    public function returns(): View
    {
        return view('inventory::transactions.return', [
            'movements' => InventoryMovement::with(['item.baseUom', 'warehouse', 'location', 'uom', 'supplier', 'project', 'employee', 'creator'])
                ->whereIn('transaction_type', ['return_supplier', 'return_field'])
                ->latest('movement_date')
                ->latest('id')
                ->paginate(20),
            ...$this->formReferences(),
        ]);
    }

    public function storeReturn(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'return_kind' => ['required', Rule::in(['supplier', 'field'])],
            'movement_date' => ['required', 'date'],
            'item_id' => ['required', 'exists:inventory_items,id'],
            'warehouse_id' => ['required', 'exists:inventory_warehouses,id'],
            'location_id' => ['nullable', 'exists:inventory_locations,id'],
            'uom_id' => ['nullable', 'exists:inventory_uoms,id'],
            'quantity' => ['required', 'numeric', 'gt:0'],
            'unit_cost' => ['nullable', 'numeric', 'min:0'],
            'supplier_id' => ['nullable', 'exists:inventory_suppliers,id'],
            'project_id' => ['nullable', 'exists:projects,id'],
            'employee_id' => ['nullable', 'exists:employees,id'],
            'project_client_id' => ['nullable', 'exists:project_clients,id'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $payload = [
            'item_id' => (int) $data['item_id'],
            'warehouse_id' => (int) $data['warehouse_id'],
            'location_id' => $data['location_id'] ?? null,
            'uom_id' => $data['uom_id'] ?? null,
            'quantity' => (float) $data['quantity'],
            'unit_cost' => isset($data['unit_cost']) ? (float) $data['unit_cost'] : null,
            'date' => $data['movement_date'],
            'supplier_id' => $data['supplier_id'] ?? null,
            'project_id' => $data['project_id'] ?? null,
            'employee_id' => $data['employee_id'] ?? null,
            'project_client_id' => $data['project_client_id'] ?? null,
            'notes' => $data['notes'] ?? null,
        ];

        $movement = $data['return_kind'] === 'supplier'
            ? $this->stock->returnToSupplier($payload, $request->user())
            : $this->stock->returnFromField($payload, $request->user());

        return back()->with('status', "Retur {$movement->document_number} berhasil dicatat.");
    }

    public function adjustment(): View
    {
        return view('inventory::transactions.adjustment', [
            'movements' => InventoryMovement::with(['item.baseUom', 'warehouse', 'location', 'uom', 'creator'])
                ->where('transaction_type', 'adjustment')
                ->latest('movement_date')
                ->latest('id')
                ->paginate(20),
            ...$this->formReferences(),
        ]);
    }

    public function storeAdjustment(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'movement_date' => ['required', 'date'],
            'item_id' => ['required', 'exists:inventory_items,id'],
            'warehouse_id' => ['required', 'exists:inventory_warehouses,id'],
            'location_id' => ['nullable', 'exists:inventory_locations,id'],
            'uom_id' => ['nullable', 'exists:inventory_uoms,id'],
            'direction' => ['required', Rule::in(['in', 'out'])],
            'quantity' => ['required', 'numeric', 'gt:0'],
            'unit_cost' => ['nullable', 'numeric', 'min:0'],
            'notes' => ['required', 'string', 'max:500'],
        ]);

        $movement = $this->stock->adjust([
            ...$data,
            'date' => $data['movement_date'],
        ], $request->user());

        return back()->with('status', "Stock adjustment {$movement->document_number} berhasil dicatat.");
    }

    public function opname(): View
    {
        return view('inventory::transactions.opname', [
            'opnames' => InventoryOpname::with(['warehouse', 'creator', 'poster'])->withCount('items')->latest('id')->paginate(20),
            'warehouses' => InventoryWarehouse::where('is_active', true)->orderBy('name')->get(),
        ]);
    }

    public function storeOpname(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'opname_date' => ['required', 'date'],
            'warehouse_id' => ['required', 'exists:inventory_warehouses,id'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $opname = $this->stock->createOpname((int) $data['warehouse_id'], $data['opname_date'], $data['notes'] ?? null, $request->user());

        return redirect()->route('inventory.transactions.opname.show', $opname)->with('status', "Draf Stock Opname {$opname->document_number} siap dihitung.");
    }

    public function showOpname(InventoryOpname $opname): View
    {
        $opname->load(['warehouse', 'items.item.baseUom', 'items.location', 'creator', 'poster']);

        return view('inventory::transactions.opname-show', [
            'opname' => $opname,
        ]);
    }

    public function postOpname(Request $request, InventoryOpname $opname): RedirectResponse
    {
        $data = $request->validate([
            'counts' => ['required', 'array'],
            'counts.*.physical_qty' => ['required', 'numeric', 'min:0'],
            'counts.*.notes' => ['nullable', 'string', 'max:255'],
        ]);

        $this->stock->postOpname($opname, $data['counts'], $request->user());

        return back()->with('status', "Stock Opname {$opname->document_number} berhasil diposting ke kartu stok.");
    }

    /** @return array<string, mixed> */
    private function formReferences(): array
    {
        return [
            'items' => InventoryItem::with('baseUom')->where('is_active', true)->orderBy('code')->get(),
            'warehouses' => InventoryWarehouse::with('locations')->where('is_active', true)->orderBy('name')->get(),
            'locations' => InventoryLocation::with('warehouse')->where('is_active', true)->orderBy('code')->get(),
            'uoms' => InventoryUom::where('is_active', true)->orderBy('code')->get(),
            'suppliers' => InventorySupplier::where('is_active', true)->orderBy('name')->get(),
            'projects' => Project::orderBy('name')->get(),
            'employees' => Employee::where('employment_status', 'active')->orderBy('full_name')->get(),
            'clients' => ProjectClient::orderBy('name')->get(),
        ];
    }
}
