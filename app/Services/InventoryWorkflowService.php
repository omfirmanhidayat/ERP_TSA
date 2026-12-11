<?php

namespace App\Services;

use App\Models\InventoryApproval;
use App\Models\InventoryItem;
use App\Models\InventoryPurchaseOrder;
use App\Models\InventoryPurchaseOrderItem;
use App\Models\InventoryRequest;
use App\Models\InventoryRequestItem;
use App\Models\User;
use App\Notifications\AppNotice;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

/**
 * Multi-level approval workflows for technician Material Requests (web & mobile),
 * Purchase Requests, PO conversion/approval, and Material Request fulfillment.
 */
class InventoryWorkflowService
{
    public function __construct(
        private InventorySettingsService $settings,
        private InventoryStockService $stock,
    ) {}

    /**
     * @param  array{request_date?: ?string, needed_date?: ?string, warehouse_id?: ?int, project_id?: ?int, employee_id?: ?int, notes?: ?string, items: list<array{item_id: int, uom_id?: ?int, quantity: float|int, estimated_price?: float|int|null, notes?: ?string}>}  $data
     */
    public function createRequest(string $type, array $data, User $actor, string $source = 'web'): InventoryRequest
    {
        if (! in_array($type, ['mr', 'pr'], true)) {
            throw ValidationException::withMessages(['type' => 'Jenis permintaan tidak valid.']);
        }

        $date = ($data['request_date'] ?? null)
            ? CarbonImmutable::parse($data['request_date'])->toDateString()
            : CarbonImmutable::today()->toDateString();
        $this->settings->assertDateOpen($date);

        $request = DB::transaction(function () use ($type, $data, $date, $actor, $source): InventoryRequest {
            $req = InventoryRequest::create([
                'type' => $type,
                'document_number' => $this->settings->nextNumber($type, $date),
                'request_date' => $date,
                'needed_date' => $data['needed_date'] ?? null,
                'warehouse_id' => $data['warehouse_id'] ?? null,
                'project_id' => $data['project_id'] ?? null,
                'employee_id' => $data['employee_id'] ?? $actor->employee?->id,
                'source' => $source,
                'status' => 'pending',
                'current_level' => 1,
                'max_level' => 2,
                'notes' => $data['notes'] ?? null,
                'requested_by' => $actor->id,
            ]);

            foreach ($data['items'] as $line) {
                $item = InventoryItem::findOrFail((int) $line['item_id']);
                $uomId = isset($line['uom_id']) ? (int) $line['uom_id'] : $item->base_uom_id;
                $factor = $this->stock->resolveConversionFactor($item->id, $uomId);
                $qty = round((float) $line['quantity'], 3);
                if ($qty <= 0) {
                    throw ValidationException::withMessages(['items' => 'Jumlah item permintaan harus lebih dari 0.']);
                }

                InventoryRequestItem::create([
                    'request_id' => $req->id,
                    'item_id' => $item->id,
                    'uom_id' => $uomId,
                    'quantity' => $qty,
                    'base_quantity' => round($qty * $factor, 3),
                    'fulfilled_quantity' => 0,
                    'estimated_price' => isset($line['estimated_price']) ? (float) $line['estimated_price'] : (float) ($item->avg_cost ?: $item->standard_price),
                    'notes' => $line['notes'] ?? null,
                ]);
            }

            $l1Role = $this->settings->get($type.'_approval_l1_role') ?: 'Atasan';
            $l2Role = $this->settings->get($type.'_approval_l2_role') ?: ($type === 'mr' ? 'Warehouse' : 'Finance');

            foreach ([1 => $l1Role, 2 => $l2Role] as $level => $roleName) {
                InventoryApproval::create([
                    'approvable_type' => InventoryRequest::class,
                    'approvable_id' => $req->id,
                    'level' => $level,
                    'role_name' => $roleName,
                    'status' => 'pending',
                ]);
            }

            return $req->load(['items.item', 'items.uom', 'approvals', 'requester', 'employee', 'project']);
        });

        $this->notifyLevelApprovers($request, 1);

        return $request;
    }

    public function canDecide(InventoryRequest $request, User $user): bool
    {
        if ($request->status !== 'pending' || ! InventoryAccess::can($user, 'inventory.requests.approve')) {
            return false;
        }
        if ($user->hasRole('Super Admin') || $user->can('approval.override') || $user->can('inventory.manage')) {
            return true;
        }

        $request->loadMissing('approvals', 'employee.manager');
        $current = $request->approvals->firstWhere('level', $request->current_level);
        if (! $current || $current->status !== 'pending') {
            return false;
        }

        if ($user->hasRole($current->role_name)) {
            return true;
        }

        return $current->role_name === 'Atasan' && $request->employee?->manager?->user_id === $user->id;
    }

    /** @return Collection<int, InventoryRequest> */
    public function pendingFor(User $user): Collection
    {
        if (! InventoryAccess::can($user, 'inventory.requests.approve')) {
            return collect();
        }

        return InventoryRequest::with(['items.item', 'items.uom', 'approvals', 'requester', 'employee.manager', 'project', 'warehouse'])
            ->where('status', 'pending')
            ->latest('id')
            ->get()
            ->filter(fn (InventoryRequest $req) => $this->canDecide($req, $user))
            ->values();
    }

    public function decideApproval(InventoryRequest $request, string $decision, User $actor, ?string $notes = null): InventoryRequest
    {
        if (! $this->canDecide($request, $actor)) {
            throw ValidationException::withMessages(['approval' => 'Anda tidak berhak memutus persetujuan tahap ini.']);
        }
        if (! in_array($decision, ['approve', 'reject'], true)) {
            throw ValidationException::withMessages(['decision' => 'Keputusan harus approve atau reject.']);
        }

        $updated = DB::transaction(function () use ($request, $decision, $actor, $notes): InventoryRequest {
            $request->refresh()->load('approvals');
            $step = $request->approvals->firstWhere('level', $request->current_level);
            if (! $step || $step->status !== 'pending') {
                throw ValidationException::withMessages(['approval' => 'Tahap persetujuan sudah diproses.']);
            }

            $step->update([
                'status' => $decision === 'approve' ? 'approved' : 'rejected',
                'approver_id' => $actor->id,
                'decided_at' => now(),
                'notes' => $notes,
            ]);

            if ($decision === 'reject') {
                $request->approvals
                    ->where('level', '>', $request->current_level)
                    ->each(fn (InventoryApproval $a) => $a->update(['status' => 'skipped']));

                $request->update(['status' => 'rejected']);
            } elseif ($request->current_level < $request->max_level) {
                $request->update(['current_level' => $request->current_level + 1]);
            } else {
                $request->update(['status' => 'approved']);
            }

            return $request->fresh(['items.item', 'items.uom', 'approvals.approver', 'requester', 'employee', 'project', 'warehouse']);
        });

        if ($updated->status === 'pending') {
            $this->notifyLevelApprovers($updated, $updated->current_level);
        } elseif ($updated->status === 'approved') {
            $this->notifyRequester($updated, 'disetujui');
            if ($updated->type === 'mr') {
                $this->notifyWarehouseReady($updated);
            }
        } elseif ($updated->status === 'rejected') {
            $this->notifyRequester($updated, 'ditolak');
        }

        return $updated;
    }

    /**
     * Fulfill an approved Material Request by issuing stock to the project/technician.
     *
     * @param  array<int, float|int>  $quantities  request_item_id => input qty in item's requested UoM
     */
    public function fulfillMaterialRequest(InventoryRequest $request, int $warehouseId, array $quantities, ?int $locationId, ?string $date, ?string $notes, User $actor): InventoryRequest
    {
        if ($request->type !== 'mr' || $request->status !== 'approved') {
            throw ValidationException::withMessages(['request' => 'Hanya Material Request yang sudah disetujui yang dapat dipenuhi.']);
        }

        return DB::transaction(function () use ($request, $warehouseId, $quantities, $locationId, $date, $notes, $actor): InventoryRequest {
            $request->load(['items', 'project']);
            $issuedAny = false;

            foreach ($request->items as $itemLine) {
                $qty = isset($quantities[$itemLine->id])
                    ? round((float) $quantities[$itemLine->id], 3)
                    : max(0.0, round((float) $itemLine->quantity - (float) $itemLine->fulfilled_quantity, 3));

                if ($qty <= 0) {
                    continue;
                }

                $remaining = max(0.0, round((float) $itemLine->quantity - (float) $itemLine->fulfilled_quantity, 3));
                if ($qty - 0.001 > $remaining) {
                    throw ValidationException::withMessages([
                        'quantities' => "Jumlah pengeluaran melebihi sisa permintaan ({$remaining}).",
                    ]);
                }

                $this->stock->recordOut([
                    'item_id' => $itemLine->item_id,
                    'warehouse_id' => $warehouseId,
                    'location_id' => $locationId,
                    'uom_id' => $itemLine->uom_id,
                    'quantity' => $qty,
                    'date' => $date,
                    'transaction_type' => 'issue',
                    'project_id' => $request->project_id,
                    'employee_id' => $request->employee_id,
                    'project_client_id' => $request->project?->project_client_id,
                    'reference_type' => InventoryRequest::class,
                    'reference_id' => $request->id,
                    'notes' => $notes ?: 'Pemenuhan '.$request->document_number,
                ], $actor);

                $itemLine->update([
                    'fulfilled_quantity' => round((float) $itemLine->fulfilled_quantity + $qty, 3),
                ]);
                $issuedAny = true;
            }

            if (! $issuedAny) {
                throw ValidationException::withMessages(['quantities' => 'Minimal satu barang harus dikeluarkan.']);
            }

            $request->load('items');
            $allFulfilled = $request->items->every(fn ($line) => (float) $line->fulfilled_quantity + 0.001 >= (float) $line->quantity);
            if ($allFulfilled) {
                $request->update(['status' => 'fulfilled', 'warehouse_id' => $warehouseId]);
            }

            $fresh = $request->fresh(['items.item', 'items.uom', 'approvals.approver', 'requester']);
            $this->notifyRequester($fresh, $allFulfilled ? 'sudah diserahkan/dikeluarkan gudang' : 'diserahkan sebagian');

            return $fresh;
        });
    }

    /**
     * @param  array{order_date?: ?string, expected_date?: ?string, supplier_id: int, warehouse_id: int, project_id?: ?int, notes?: ?string, items: list<array{item_id: int, uom_id?: ?int, quantity: float|int, unit_price: float|int, notes?: ?string}>}  $data
     */
    public function createPurchaseOrder(array $data, User $actor, ?InventoryRequest $fromPr = null): InventoryPurchaseOrder
    {
        $date = ($data['order_date'] ?? null)
            ? CarbonImmutable::parse($data['order_date'])->toDateString()
            : CarbonImmutable::today()->toDateString();
        $this->settings->assertDateOpen($date);

        if ($fromPr && ($fromPr->type !== 'pr' || $fromPr->status !== 'approved')) {
            throw ValidationException::withMessages(['request_id' => 'Hanya Purchase Request yang sudah disetujui yang dapat dijadikan PO.']);
        }

        return DB::transaction(function () use ($data, $date, $actor, $fromPr): InventoryPurchaseOrder {
            $po = InventoryPurchaseOrder::create([
                'document_number' => $this->settings->nextNumber('po', $date),
                'order_date' => $date,
                'expected_date' => $data['expected_date'] ?? null,
                'supplier_id' => (int) $data['supplier_id'],
                'warehouse_id' => (int) $data['warehouse_id'],
                'request_id' => $fromPr?->id,
                'project_id' => $data['project_id'] ?? $fromPr?->project_id,
                'status' => 'draft',
                'total_amount' => 0,
                'notes' => $data['notes'] ?? null,
                'created_by' => $actor->id,
            ]);

            $total = 0.0;
            foreach ($data['items'] as $line) {
                $item = InventoryItem::findOrFail((int) $line['item_id']);
                $uomId = isset($line['uom_id']) ? (int) $line['uom_id'] : $item->base_uom_id;
                $factor = $this->stock->resolveConversionFactor($item->id, $uomId);
                $qty = round((float) $line['quantity'], 3);
                $unitPrice = round((float) $line['unit_price'], 2);
                $subtotal = round($qty * $unitPrice, 2);

                InventoryPurchaseOrderItem::create([
                    'purchase_order_id' => $po->id,
                    'item_id' => $item->id,
                    'uom_id' => $uomId,
                    'quantity' => $qty,
                    'base_quantity' => round($qty * $factor, 3),
                    'received_base_quantity' => 0,
                    'unit_price' => $unitPrice,
                    'subtotal' => $subtotal,
                    'notes' => $line['notes'] ?? null,
                ]);
                $total += $subtotal;
            }

            $po->update(['total_amount' => round($total, 2)]);
            if ($fromPr) {
                $fromPr->update(['status' => 'converted']);
            }

            return $po->fresh(['supplier', 'warehouse', 'items.item', 'items.uom']);
        });
    }

    public function approvePurchaseOrder(InventoryPurchaseOrder $po, User $actor): InventoryPurchaseOrder
    {
        if ($po->status !== 'draft') {
            throw ValidationException::withMessages(['purchase_order' => 'Hanya PO berstatus draf yang dapat disetujui.']);
        }

        $po->update([
            'status' => 'approved',
            'approved_by' => $actor->id,
            'approved_at' => now(),
        ]);

        return $po;
    }

    private function notifyLevelApprovers(InventoryRequest $request, int $level): void
    {
        $step = $request->approvals->firstWhere('level', $level);
        if (! $step) {
            return;
        }

        $recipients = User::role($step->role_name)->get();
        if ($step->role_name === 'Atasan' && $request->employee?->manager?->user) {
            $recipients = $recipients->push($request->employee->manager->user)->unique('id');
        }
        $recipients = $recipients->reject(fn (User $u) => $u->id === $request->requested_by)->values();

        if ($recipients->isEmpty()) {
            return;
        }

        $label = InventoryRequest::TYPES[$request->type] ?? 'Permintaan Barang';
        Notification::send($recipients, new AppNotice(
            "{$label} {$request->document_number} menunggu persetujuan",
            ($request->employee?->full_name ?? $request->requester?->name ?? 'Teknisi').' mengajukan '.$request->items->count().' item.',
            'inventory_requests',
            route('inventory.requests.index'),
        ));
    }

    private function notifyRequester(InventoryRequest $request, string $outcome): void
    {
        $requester = $request->requester;
        if (! $requester) {
            return;
        }

        $label = InventoryRequest::TYPES[$request->type] ?? 'Permintaan Barang';
        Notification::send($requester, new AppNotice(
            "{$label} {$request->document_number} {$outcome}",
            'Ketuk untuk melihat status dan riwayat persetujuan permintaan barang Anda.',
            'inventory_requests',
            route('inventory.requests.index'),
        ));
    }

    private function notifyWarehouseReady(InventoryRequest $request): void
    {
        $warehouseUsers = User::role('Warehouse')->get();
        if ($warehouseUsers->isEmpty()) {
            return;
        }

        Notification::send($warehouseUsers, new AppNotice(
            "MR {$request->document_number} siap dikeluarkan",
            'Seluruh tahap persetujuan selesai; silakan proses barang keluar untuk teknisi/project.',
            'inventory_requests',
            route('inventory.requests.index'),
        ));
    }
}
