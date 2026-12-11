<?php

namespace App\Http\Controllers;

use App\Models\InventoryItem;
use App\Models\InventoryScanReport;
use App\Models\InventorySerialNumber;
use App\Models\InventoryWarehouse;
use App\Services\InventoryAccess;
use App\Services\InventoryScannerService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class InventoryScannerController extends Controller
{
    public function __construct(private InventoryScannerService $scanner) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        $canUse = InventoryAccess::can($user, 'inventory.scanner.use');
        $canApprove = InventoryAccess::can($user, 'inventory.scanner.approve');
        abort_unless($canUse || $canApprove, 403);

        $statusFilter = trim((string) $request->query('status'));

        $reports = InventoryScanReport::with(['warehouse', 'targetWarehouse', 'scanner', 'approver', 'items.item.baseUom'])
            ->when(! $canApprove, fn ($q) => $q->where('scanner_user_id', $user->id))
            ->when($statusFilter !== '', fn ($q) => $q->where('status', $statusFilter))
            ->latest('id')
            ->paginate(20)
            ->withQueryString();

        $pendingCount = $canApprove
            ? InventoryScanReport::where('status', InventoryScanReport::STATUS_PENDING)->count()
            : 0;

        $serials = InventorySerialNumber::with(['item.baseUom', 'warehouse', 'scannedBy'])
            ->latest('id')
            ->limit(40)
            ->get();

        return view('inventory::scanner.index', [
            'reports' => $reports,
            'pendingCount' => $pendingCount,
            'serials' => $serials,
            'canUse' => $canUse,
            'canApprove' => $canApprove,
            'statusFilter' => $statusFilter,
            'warehouses' => InventoryWarehouse::where('is_active', true)->orderBy('name')->get(),
            'items' => InventoryItem::with('baseUom')->where('is_active', true)->where('uses_barcode_scanner', true)->orderBy('code')->get(),
        ]);
    }

    public function checkSerial(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless(
            InventoryAccess::can($user, 'inventory.scanner.use')
            || InventoryAccess::can($user, 'inventory.scanner.approve')
            || InventoryAccess::can($user, 'inventory.transactions.manage'),
            403
        );

        return response()->json($this->scanner->checkSerial((string) $request->query('serial', '')));
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless(InventoryAccess::can($request->user(), 'inventory.scanner.use'), 403);

        $data = $request->validate([
            'warehouse_id' => ['required', 'exists:inventory_warehouses,id'],
            'target_warehouse_id' => ['nullable', 'exists:inventory_warehouses,id'],
            'scan_date' => ['required', 'date'],
            'notes' => ['nullable', 'string', 'max:500'],
            'lines' => ['required', 'array', 'min:1', 'max:50'],
            'lines.*.item_id' => ['required', Rule::exists('inventory_items', 'id')->where('is_active', true)->where('uses_barcode_scanner', true)],
            'lines.*.serial_number' => ['required', 'string', 'max:120'],
            'lines.*.unit_value' => ['nullable', 'numeric', 'min:0'],
            'lines.*.notes' => ['nullable', 'string', 'max:255'],
        ]);

        $report = $this->scanner->submitReport($data, $request->user());

        return back()->with('status', "Laporan scan {$report->document_number} (".((int) $report->total_quantity).' SN) dikirim untuk persetujuan gudang.');
    }

    public function approve(Request $request, InventoryScanReport $scanReport): RedirectResponse
    {
        abort_unless(InventoryAccess::can($request->user(), 'inventory.scanner.approve'), 403);

        $data = $request->validate([
            'notes' => ['nullable', 'string', 'max:300'],
        ]);

        $updated = $this->scanner->approveReport($scanReport, $request->user(), $data['notes'] ?? null);

        return back()->with('status', "Laporan scan {$updated->document_number} disetujui dan stok +".((int) $updated->total_quantity)." SN telah diposting ke {$updated->warehouse?->name}.");
    }

    public function reject(Request $request, InventoryScanReport $scanReport): RedirectResponse
    {
        abort_unless(InventoryAccess::can($request->user(), 'inventory.scanner.approve'), 403);

        $data = $request->validate([
            'rejection_reason' => ['required', 'string', 'max:300'],
        ]);

        $updated = $this->scanner->rejectReport($scanReport, $request->user(), $data['rejection_reason']);

        return back()->with('status', "Laporan scan {$updated->document_number} ditolak.");
    }
}
