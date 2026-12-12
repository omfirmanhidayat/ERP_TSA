<?php

namespace App\Http\Controllers;

use App\Models\Employee;
use App\Models\InventoryItem;
use App\Models\InventoryLocation;
use App\Models\InventoryMovement;
use App\Models\InventoryOpname;
use App\Models\InventoryPurchaseOrder;
use App\Models\InventorySerialNumber;
use App\Models\InventorySupplier;
use App\Models\InventoryUom;
use App\Models\InventoryWarehouse;
use App\Models\Project;
use App\Models\ProjectClient;
use App\Services\InventorySettingsService;
use App\Services\InventoryStockService;
use App\Services\ModuleConnections;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class InventoryTransactionController extends Controller
{
    public function __construct(
        private InventoryStockService $stock,
        private InventorySettingsService $settings,
    ) {}

    public function grn(Request $request): View
    {
        $sourceFilter = trim((string) $request->query('source'));

        return view('inventory::transactions.grn', [
            'movements' => InventoryMovement::with(['item.baseUom', 'warehouse', 'location', 'uom', 'supplier', 'project', 'creator'])
                ->where('transaction_type', 'grn')
                ->when($sourceFilter !== '' && array_key_exists($sourceFilter, InventoryMovement::RECEIPT_SOURCES), fn ($q) => $q->where('receipt_source', $sourceFilter))
                ->latest('movement_date')
                ->latest('id')
                ->paginate(20)
                ->withQueryString(),
            'openPos' => InventoryPurchaseOrder::with(['supplier', 'warehouse', 'items.item', 'items.uom'])
                ->whereIn('status', ['approved', 'partial'])
                ->latest('id')
                ->get(),
            'sourceFilter' => $sourceFilter,
            ...$this->formReferences(),
        ]);
    }

    public function storeGrn(Request $request): RedirectResponse
    {
        if ($request->has('items')) {
            $data = $request->validate([
                'movement_date' => ['required', 'date'],
                'receipt_source' => ['nullable', Rule::in(array_keys(InventoryMovement::RECEIPT_SOURCES))],
                'warehouse_id' => ['required', 'exists:inventory_warehouses,id'],
                'location_id' => ['nullable', 'exists:inventory_locations,id'],
                'supplier_id' => ['nullable', 'exists:inventory_suppliers,id'],
                'project_id' => Project::linkedRules('inventory'),
                'borrow_from' => ['nullable', 'string', 'max:160'],
                'notes' => ['nullable', 'string', 'max:500'],
                'items' => ['required', 'array', 'min:1', 'max:50'],
                'items.*.item_id' => ['required', 'exists:inventory_items,id'],
                'items.*.location_id' => ['nullable', 'exists:inventory_locations,id'],
                'items.*.uom_id' => ['nullable', 'exists:inventory_uoms,id'],
                'items.*.quantity' => ['required', 'numeric', 'gt:0'],
                'items.*.unit_cost' => ['nullable', 'numeric', 'min:0'],
                'items.*.serial_number' => ['nullable', 'string', 'max:120'],
            ]);
            $rows = $data['items'];
        } else {
            $data = $request->validate([
                'movement_date' => ['required', 'date'],
                'receipt_source' => ['nullable', Rule::in(array_keys(InventoryMovement::RECEIPT_SOURCES))],
                'item_id' => ['required', 'exists:inventory_items,id'],
                'warehouse_id' => ['required', 'exists:inventory_warehouses,id'],
                'location_id' => ['nullable', 'exists:inventory_locations,id'],
                'uom_id' => ['nullable', 'exists:inventory_uoms,id'],
                'quantity' => ['required', 'numeric', 'gt:0'],
                'unit_cost' => ['nullable', 'numeric', 'min:0'],
                'serial_number' => ['nullable', 'string', 'max:120'],
                'supplier_id' => ['nullable', 'exists:inventory_suppliers,id'],
                'project_id' => Project::linkedRules('inventory'),
                'borrow_from' => ['nullable', 'string', 'max:160'],
                'notes' => ['nullable', 'string', 'max:500'],
            ]);
            $rows = [[
                'item_id' => $data['item_id'],
                'location_id' => $data['location_id'] ?? null,
                'uom_id' => $data['uom_id'] ?? null,
                'quantity' => $data['quantity'],
                'unit_cost' => $data['unit_cost'] ?? null,
                'serial_number' => $data['serial_number'] ?? null,
            ]];
        }

        if (($data['receipt_source'] ?? null) === 'purchase_po') {
            throw ValidationException::withMessages([
                'receipt_source' => 'Barang masuk dari pembelian wajib diproses melalui Purchase Order (PO) yang sudah disetujui.',
            ]);
        }

        if ($request->filled('receipt_source')
            && $data['receipt_source'] === 'project_supplier'
            && empty($data['project_id'])
            && empty($data['supplier_id'])) {
            throw ValidationException::withMessages(app(ModuleConnections::class)->linked('inventory', 'project')
                ? ['project_id' => 'Pilih Project atau Supplier untuk barang masuk dari Supplier Project.']
                : ['supplier_id' => 'Pilih Supplier untuk barang masuk dari Supplier Project.']);
        }

        $receiptSource = $data['receipt_source'] ?? 'project_supplier';
        $notes = trim((string) ($data['notes'] ?? ''));
        if ($receiptSource === 'borrow' && filled($data['borrow_from'] ?? null)) {
            $prefix = 'Borrow dari '.trim((string) $data['borrow_from']);
            $notes = $notes !== '' ? "{$prefix} · {$notes}" : $prefix;
        }
        $notes = $notes !== '' ? $notes : null;

        $seenSerials = [];
        $normalizedSerials = [];
        foreach ($rows as $idx => $row) {
            $sn = trim((string) ($row['serial_number'] ?? ''));
            if ($sn === '') {
                continue;
            }
            $upper = strtoupper($sn);
            if (isset($seenSerials[$upper])) {
                $key = $request->has('items') ? "items.{$idx}.serial_number" : 'serial_number';
                throw ValidationException::withMessages([$key => "Serial number / barcode {$sn} duplikat pada daftar barang masuk."]);
            }
            $seenSerials[$upper] = true;
            $normalizedSerials[$idx] = $upper;
        }

        if ($normalizedSerials !== []) {
            $existing = InventorySerialNumber::whereIn('serial_number', array_values($normalizedSerials))
                ->pluck('serial_number')
                ->all();
            if ($existing !== []) {
                $first = $existing[0];
                $firstIdx = array_search(strtoupper($first), $normalizedSerials, true);
                $key = $request->has('items') && $firstIdx !== false ? "items.{$firstIdx}.serial_number" : 'serial_number';
                throw ValidationException::withMessages([$key => "Serial number / barcode {$first} sudah pernah terdaftar di sistem dan bersifat unik."]);
            }
        }

        $docNumber = DB::transaction(function () use ($data, $rows, $normalizedSerials, $receiptSource, $notes, $request): string {
            $documentNumber = $this->settings->nextNumber('grn', $data['movement_date']);

            foreach ($rows as $idx => $row) {
                $movement = $this->stock->recordIn([
                    'document_number' => $documentNumber,
                    'item_id' => (int) $row['item_id'],
                    'warehouse_id' => (int) $data['warehouse_id'],
                    'location_id' => $row['location_id'] ?? $data['location_id'] ?? null,
                    'uom_id' => $row['uom_id'] ?? null,
                    'quantity' => (float) $row['quantity'],
                    'unit_cost' => isset($row['unit_cost']) && $row['unit_cost'] !== '' ? (float) $row['unit_cost'] : null,
                    'date' => $data['movement_date'],
                    'transaction_type' => 'grn',
                    'receipt_source' => $receiptSource,
                    'supplier_id' => $data['supplier_id'] ?? null,
                    'project_id' => $data['project_id'] ?? null,
                    'notes' => $notes,
                ], $request->user());

                if (isset($normalizedSerials[$idx])) {
                    InventorySerialNumber::create([
                        'serial_number' => $normalizedSerials[$idx],
                        'item_id' => (int) $row['item_id'],
                        'warehouse_id' => (int) $data['warehouse_id'],
                        'grn_movement_id' => $movement->id,
                        'unit_value' => (float) $movement->unit_cost,
                        'status' => InventorySerialNumber::STATUS_IN_STOCK,
                        'scanned_by_user_id' => $request->user()?->id,
                        'scanned_at' => now(),
                    ]);
                }
            }

            return $documentNumber;
        });

        $count = count($rows);

        return back()->with('status', "Barang masuk {$docNumber} ({$count} baris) berhasil dicatat.");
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
            'projectAreas' => DB::table('project_areas')->whereIn('project_id', Project::linkedList('inventory')->pluck('id'))->orderBy('code')->get(['id', 'project_id', 'code', 'name']),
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
        if ($request->has('items')) {
            $data = $request->validate([
                'movement_date' => ['required', 'date'],
                'warehouse_id' => ['required', 'exists:inventory_warehouses,id'],
                'location_id' => ['nullable', 'exists:inventory_locations,id'],
                'project_id' => Project::linkedRules('inventory'),
                'project_area_id' => ['nullable', 'integer', Rule::exists('project_areas', 'id')->where('project_id', (int) $request->input('project_id'))],
                'employee_id' => ['nullable', 'exists:employees,id'],
                'project_client_id' => ['nullable', 'exists:project_clients,id'],
                'notes' => ['nullable', 'string', 'max:500'],
                'items' => ['required', 'array', 'min:1', 'max:50'],
                'items.*.item_id' => ['required', 'exists:inventory_items,id'],
                'items.*.location_id' => ['nullable', 'exists:inventory_locations,id'],
                'items.*.uom_id' => ['nullable', 'exists:inventory_uoms,id'],
                'items.*.quantity' => ['required', 'numeric', 'gt:0'],
                'items.*.serial_number' => ['nullable', 'string', 'max:120'],
            ]);
            $rows = $data['items'];
        } else {
            $data = $request->validate([
                'movement_date' => ['required', 'date'],
                'item_id' => ['required', 'exists:inventory_items,id'],
                'warehouse_id' => ['required', 'exists:inventory_warehouses,id'],
                'location_id' => ['nullable', 'exists:inventory_locations,id'],
                'uom_id' => ['nullable', 'exists:inventory_uoms,id'],
                'quantity' => ['required', 'numeric', 'gt:0'],
                'serial_number' => ['nullable', 'string', 'max:120'],
                'project_id' => Project::linkedRules('inventory'),
                'project_area_id' => ['nullable', 'integer', Rule::exists('project_areas', 'id')->where('project_id', (int) $request->input('project_id'))],
                'employee_id' => ['nullable', 'exists:employees,id'],
                'project_client_id' => ['nullable', 'exists:project_clients,id'],
                'notes' => ['nullable', 'string', 'max:500'],
            ]);
            $rows = [[
                'item_id' => $data['item_id'],
                'location_id' => $data['location_id'] ?? null,
                'uom_id' => $data['uom_id'] ?? null,
                'quantity' => $data['quantity'],
                'serial_number' => $data['serial_number'] ?? null,
            ]];
        }

        $docNumber = DB::transaction(function () use ($data, $rows, $request): string {
            $documentNumber = $this->settings->nextNumber('out', $data['movement_date']);

            foreach ($rows as $idx => $row) {
                $movement = $this->stock->recordOut([
                    'document_number' => $documentNumber,
                    'item_id' => (int) $row['item_id'],
                    'warehouse_id' => (int) $data['warehouse_id'],
                    'location_id' => $row['location_id'] ?? $data['location_id'] ?? null,
                    'uom_id' => $row['uom_id'] ?? null,
                    'quantity' => (float) $row['quantity'],
                    'date' => $data['movement_date'],
                    'transaction_type' => 'issue',
                    'project_id' => $data['project_id'] ?? null,
                    'project_area_id' => $data['project_area_id'] ?? null,
                    'employee_id' => $data['employee_id'] ?? null,
                    'project_client_id' => $data['project_client_id'] ?? null,
                    'notes' => $data['notes'] ?? null,
                ], $request->user());

                $sn = strtoupper(trim((string) ($row['serial_number'] ?? '')));
                if ($sn !== '') {
                    $serial = InventorySerialNumber::where('serial_number', $sn)->lockForUpdate()->first();
                    if ($serial) {
                        if ($serial->status !== InventorySerialNumber::STATUS_IN_STOCK) {
                            $key = $request->has('items') ? "items.{$idx}.serial_number" : 'serial_number';
                            throw ValidationException::withMessages([$key => "Serial number {$sn} sedang {$serial->status} dan tidak bisa dikeluarkan."]);
                        }
                        $serial->update([
                            'status' => InventorySerialNumber::STATUS_ISSUED,
                            'issue_movement_id' => $movement->id,
                        ]);
                    }
                }
            }

            return $documentNumber;
        });

        $count = count($rows);

        return back()->with('status', "Barang keluar {$docNumber} ({$count} baris) berhasil dicatat.");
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
            'project_id' => Project::linkedRules('inventory'),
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
            'projects' => Project::linkedList('inventory'),
            'employees' => Employee::where('employment_status', 'active')->orderBy('full_name')->get(),
            'clients' => ProjectClient::orderBy('name')->get(),
        ];
    }
}
