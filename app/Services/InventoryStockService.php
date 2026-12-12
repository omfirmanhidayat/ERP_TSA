<?php

namespace App\Services;

use App\Models\InventoryItem;
use App\Models\InventoryMovement;
use App\Models\InventoryOpname;
use App\Models\InventoryOpnameItem;
use App\Models\InventoryPurchaseOrder;
use App\Models\InventoryStock;
use App\Models\InventoryStockLayer;
use App\Models\InventoryUomConversion;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Atomic inventory ledger engine handling UoM conversion, stock balances per warehouse/bin,
 * Weighted Average & FIFO layer tracking, transfers, returns, adjustments, and opname posting.
 */
class InventoryStockService
{
    public function __construct(private InventorySettingsService $settings) {}

    public function resolveConversionFactor(int $itemId, ?int $uomId): float
    {
        $item = InventoryItem::findOrFail($itemId);
        if ($uomId === null || $uomId === $item->base_uom_id) {
            return 1.0;
        }

        $direct = InventoryUomConversion::query()
            ->where('is_active', true)
            ->where(fn ($q) => $q->where('item_id', $itemId)->orWhereNull('item_id'))
            ->where('from_uom_id', $uomId)
            ->where('to_uom_id', $item->base_uom_id)
            ->orderByRaw('item_id IS NULL ASC')
            ->first();

        if ($direct && $direct->factor > 0) {
            return (float) $direct->factor;
        }

        $reverse = InventoryUomConversion::query()
            ->where('is_active', true)
            ->where(fn ($q) => $q->where('item_id', $itemId)->orWhereNull('item_id'))
            ->where('from_uom_id', $item->base_uom_id)
            ->where('to_uom_id', $uomId)
            ->orderByRaw('item_id IS NULL ASC')
            ->first();

        if ($reverse && $reverse->factor > 0) {
            return round(1 / (float) $reverse->factor, 6);
        }

        throw ValidationException::withMessages([
            'uom_id' => 'Konversi satuan untuk item ini belum diatur.',
        ]);
    }

    /**
     * @param  array{item_id: int, warehouse_id: int, location_id?: ?int, uom_id?: ?int, quantity: float|int, unit_cost?: float|int|null, date?: ?string, document_number?: ?string, transaction_type?: ?string, supplier_id?: ?int, project_id?: ?int, employee_id?: ?int, project_client_id?: ?int, reference_type?: ?string, reference_id?: ?int, notes?: ?string}  $data
     */
    public function recordIn(array $data, User $actor): InventoryMovement
    {
        $date = $this->dateString($data['date'] ?? null);
        $this->settings->assertDateOpen($date);

        return DB::transaction(function () use ($data, $date, $actor): InventoryMovement {
            $item = InventoryItem::whereKey($data['item_id'])->lockForUpdate()->firstOrFail();
            $uomId = $data['uom_id'] ?? $item->base_uom_id;
            $factor = $this->resolveConversionFactor($item->id, $uomId);
            $inputQty = round((float) $data['quantity'], 3);
            if ($inputQty <= 0) {
                throw ValidationException::withMessages(['quantity' => 'Jumlah barang masuk harus lebih dari 0.']);
            }
            $baseQty = round($inputQty * $factor, 3);
            $inputCost = ($data['unit_cost'] ?? null) !== null ? (float) $data['unit_cost'] : ((float) ($item->avg_cost ?: $item->standard_price) * $factor);
            $baseUnitCost = $factor > 0 ? round($inputCost / $factor, 2) : round($inputCost, 2);
            $totalCost = round($baseQty * $baseUnitCost, 2);

            $locationId = $data['location_id'] ?? null;
            $stock = $this->lockStockRow($item->id, (int) $data['warehouse_id'], $locationId);

            $itemOldQty = (float) InventoryStock::where('item_id', $item->id)->sum('quantity');
            $itemOldAvg = (float) $item->avg_cost;
            $newItemAvg = ($itemOldQty + $baseQty) > 0
                ? round((($itemOldQty * $itemOldAvg) + $totalCost) / ($itemOldQty + $baseQty), 2)
                : $baseUnitCost;

            $rowOldQty = (float) $stock->quantity;
            $newRowAvg = ($rowOldQty + $baseQty) > 0
                ? round((($rowOldQty * (float) $stock->avg_cost) + $totalCost) / ($rowOldQty + $baseQty), 2)
                : $baseUnitCost;

            $stock->update([
                'quantity' => round($rowOldQty + $baseQty, 3),
                'avg_cost' => $newRowAvg,
                'last_in_at' => $date.' '.now()->format('H:i:s'),
            ]);
            $item->update(['avg_cost' => $newItemAvg]);

            $warehouseBalance = (float) InventoryStock::where('item_id', $item->id)
                ->where('warehouse_id', (int) $data['warehouse_id'])
                ->sum('quantity');

            $docType = match ($data['transaction_type'] ?? 'grn') {
                'transfer_in' => 'trf',
                'return_field' => 'ret',
                'adjustment' => 'adj',
                'opname' => 'opn',
                default => 'grn',
            };
            $docNumber = $data['document_number'] ?? $this->settings->nextNumber($docType, $date);

            $movement = InventoryMovement::create([
                'document_number' => $docNumber,
                'transaction_type' => $data['transaction_type'] ?? 'grn',
                'receipt_source' => $data['receipt_source'] ?? null,
                'movement_date' => $date,
                'item_id' => $item->id,
                'warehouse_id' => (int) $data['warehouse_id'],
                'location_id' => $locationId,
                'uom_id' => $uomId,
                'input_qty' => $inputQty,
                'conversion_factor' => $factor,
                'direction' => 'in',
                'base_qty' => $baseQty,
                'signed_qty' => $baseQty,
                'balance_after' => round($warehouseBalance, 3),
                'unit_cost' => $baseUnitCost,
                'total_cost' => $totalCost,
                'project_id' => $data['project_id'] ?? null,
                'project_area_id' => isset($data['project_id']) ? ($data['project_area_id'] ?? null) : null,
                'employee_id' => $data['employee_id'] ?? null,
                'project_client_id' => $data['project_client_id'] ?? null,
                'supplier_id' => $data['supplier_id'] ?? null,
                'reference_type' => $data['reference_type'] ?? null,
                'reference_id' => $data['reference_id'] ?? null,
                'notes' => $data['notes'] ?? null,
                'created_by' => $actor->id,
            ]);

            InventoryStockLayer::create([
                'item_id' => $item->id,
                'warehouse_id' => (int) $data['warehouse_id'],
                'location_id' => $locationId,
                'movement_id' => $movement->id,
                'received_date' => $date,
                'initial_qty' => $baseQty,
                'remaining_qty' => $baseQty,
                'unit_cost' => $baseUnitCost,
            ]);

            return $movement;
        });
    }

    /**
     * @param  array{item_id: int, warehouse_id: int, location_id?: ?int, uom_id?: ?int, quantity: float|int, date?: ?string, document_number?: ?string, transaction_type?: ?string, supplier_id?: ?int, project_id?: ?int, employee_id?: ?int, project_client_id?: ?int, reference_type?: ?string, reference_id?: ?int, notes?: ?string}  $data
     */
    public function recordOut(array $data, User $actor): InventoryMovement
    {
        $date = $this->dateString($data['date'] ?? null);
        $this->settings->assertDateOpen($date);

        return DB::transaction(function () use ($data, $date, $actor): InventoryMovement {
            $item = InventoryItem::whereKey($data['item_id'])->lockForUpdate()->firstOrFail();
            $uomId = $data['uom_id'] ?? $item->base_uom_id;
            $factor = $this->resolveConversionFactor($item->id, $uomId);
            $inputQty = round((float) $data['quantity'], 3);
            if ($inputQty <= 0) {
                throw ValidationException::withMessages(['quantity' => 'Jumlah barang keluar harus lebih dari 0.']);
            }
            $baseQty = round($inputQty * $factor, 3);
            $warehouseId = (int) $data['warehouse_id'];
            $locationId = $data['location_id'] ?? null;

            $availableQuery = InventoryStock::where('item_id', $item->id)
                ->where('warehouse_id', $warehouseId)
                ->when($locationId !== null, fn ($q) => $q->where('location_id', $locationId))
                ->orderByRaw('location_id IS NULL ASC, quantity DESC')
                ->lockForUpdate();
            $stocks = $availableQuery->get();
            $available = round((float) $stocks->sum('quantity'), 3);

            if ($available + 0.0001 < $baseQty) {
                throw ValidationException::withMessages([
                    'quantity' => "Stok {$item->name} tidak cukup (tersedia {$available}, diminta {$baseQty}).",
                ]);
            }

            $remainingToDeduct = $baseQty;
            foreach ($stocks as $stockRow) {
                if ($remainingToDeduct <= 0) {
                    break;
                }
                $take = min((float) $stockRow->quantity, $remainingToDeduct);
                if ($take <= 0) {
                    continue;
                }
                $stockRow->update([
                    'quantity' => round((float) $stockRow->quantity - $take, 3),
                    'last_out_at' => $date.' '.now()->format('H:i:s'),
                ]);
                $remainingToDeduct = round($remainingToDeduct - $take, 3);
            }

            $avgUnitCost = (float) ($stocks->first()?->avg_cost ?: $item->avg_cost ?: $item->standard_price);
            $fifoTotalCost = $this->consumeLayers($item->id, $warehouseId, $locationId, $baseQty, $avgUnitCost);
            $valuation = $this->settings->valuationMethod();

            $totalCost = $valuation === 'fifo'
                ? round($fifoTotalCost, 2)
                : round($baseQty * $avgUnitCost, 2);
            $unitCost = $baseQty > 0 ? round($totalCost / $baseQty, 2) : $avgUnitCost;

            $warehouseBalance = (float) InventoryStock::where('item_id', $item->id)
                ->where('warehouse_id', $warehouseId)
                ->sum('quantity');

            $docType = match ($data['transaction_type'] ?? 'issue') {
                'transfer_out' => 'trf',
                'return_supplier' => 'ret',
                'adjustment' => 'adj',
                'opname' => 'opn',
                default => 'out',
            };
            $docNumber = $data['document_number'] ?? $this->settings->nextNumber($docType, $date);

            return InventoryMovement::create([
                'document_number' => $docNumber,
                'transaction_type' => $data['transaction_type'] ?? 'issue',
                'movement_date' => $date,
                'item_id' => $item->id,
                'warehouse_id' => $warehouseId,
                'location_id' => $locationId,
                'uom_id' => $uomId,
                'input_qty' => $inputQty,
                'conversion_factor' => $factor,
                'direction' => 'out',
                'base_qty' => $baseQty,
                'signed_qty' => -$baseQty,
                'balance_after' => round($warehouseBalance, 3),
                'unit_cost' => $unitCost,
                'total_cost' => $totalCost,
                'project_id' => $data['project_id'] ?? null,
                'project_area_id' => isset($data['project_id']) ? ($data['project_area_id'] ?? null) : null,
                'employee_id' => $data['employee_id'] ?? null,
                'project_client_id' => $data['project_client_id'] ?? null,
                'supplier_id' => $data['supplier_id'] ?? null,
                'reference_type' => $data['reference_type'] ?? null,
                'reference_id' => $data['reference_id'] ?? null,
                'notes' => $data['notes'] ?? null,
                'created_by' => $actor->id,
            ]);
        });
    }

    /**
     * @param  array<int, array{po_item_id: int, receive_qty: float|int, location_id?: ?int}>  $lines
     * @param  array{date?: ?string, notes?: ?string}  $meta
     * @return list<InventoryMovement>
     */
    public function receiveFromPo(InventoryPurchaseOrder $po, array $lines, array $meta, User $actor): array
    {
        if (! $po->isReceivable()) {
            throw ValidationException::withMessages(['purchase_order_id' => 'PO ini belum disetujui atau sudah selesai diterima.']);
        }

        $date = $this->dateString($meta['date'] ?? null);
        $this->settings->assertDateOpen($date);

        return DB::transaction(function () use ($po, $lines, $meta, $date, $actor): array {
            $po->refresh()->load('items');
            $docNumber = $this->settings->nextNumber('grn', $date);
            $movements = [];

            foreach ($lines as $line) {
                $qty = round((float) ($line['receive_qty'] ?? 0), 3);
                if ($qty <= 0) {
                    continue;
                }
                $poItem = $po->items->firstWhere('id', (int) $line['po_item_id']);
                if (! $poItem) {
                    continue;
                }

                $factor = $this->resolveConversionFactor($poItem->item_id, $poItem->uom_id);
                $baseQty = round($qty * $factor, 3);
                $remaining = round((float) $poItem->base_quantity - (float) $poItem->received_base_quantity, 3);
                if ($baseQty - 0.001 > $remaining) {
                    throw ValidationException::withMessages([
                        'lines' => "Jumlah terima melebihi sisa PO ({$remaining}).",
                    ]);
                }

                $movements[] = $this->recordIn([
                    'item_id' => $poItem->item_id,
                    'warehouse_id' => $po->warehouse_id,
                    'location_id' => $line['location_id'] ?? null,
                    'uom_id' => $poItem->uom_id,
                    'quantity' => $qty,
                    'unit_cost' => (float) $poItem->unit_price,
                    'date' => $date,
                    'document_number' => $docNumber,
                    'transaction_type' => 'grn',
                    'receipt_source' => 'purchase_po',
                    'supplier_id' => $po->supplier_id,
                    'project_id' => $po->project_id,
                    'reference_type' => InventoryPurchaseOrder::class,
                    'reference_id' => $po->id,
                    'notes' => $meta['notes'] ?? 'Penerimaan dari '.$po->document_number,
                ], $actor);

                $poItem->update([
                    'received_base_quantity' => round((float) $poItem->received_base_quantity + $baseQty, 3),
                ]);
            }

            if ($movements === []) {
                throw ValidationException::withMessages(['lines' => 'Masukkan minimal satu item yang diterima.']);
            }

            $po->load('items');
            $allDone = $po->items->every(fn ($item) => (float) $item->received_base_quantity + 0.001 >= (float) $item->base_quantity);
            $po->update(['status' => $allDone ? 'received' : 'partial']);

            return $movements;
        });
    }

    /**
     * @param  array{item_id: int, from_warehouse_id: int, from_location_id?: ?int, to_warehouse_id: int, to_location_id?: ?int, uom_id?: ?int, quantity: float|int, date?: ?string, notes?: ?string}  $data
     * @return array{out: InventoryMovement, in: InventoryMovement}
     */
    public function transfer(array $data, User $actor): array
    {
        $fromWarehouse = (int) $data['from_warehouse_id'];
        $toWarehouse = (int) $data['to_warehouse_id'];
        $fromLocation = $data['from_location_id'] ?? null;
        $toLocation = $data['to_location_id'] ?? null;

        if ($fromWarehouse === $toWarehouse && $fromLocation === $toLocation) {
            throw ValidationException::withMessages(['to_warehouse_id' => 'Gudang/lokasi tujuan harus berbeda dari asal.']);
        }

        $date = $this->dateString($data['date'] ?? null);
        $this->settings->assertDateOpen($date);

        return DB::transaction(function () use ($data, $fromWarehouse, $toWarehouse, $fromLocation, $toLocation, $date, $actor): array {
            $docNumber = $this->settings->nextNumber('trf', $date);
            $out = $this->recordOut([
                'item_id' => (int) $data['item_id'],
                'warehouse_id' => $fromWarehouse,
                'location_id' => $fromLocation,
                'uom_id' => $data['uom_id'] ?? null,
                'quantity' => $data['quantity'],
                'date' => $date,
                'document_number' => $docNumber,
                'transaction_type' => 'transfer_out',
                'notes' => $data['notes'] ?? null,
            ], $actor);

            $in = $this->recordIn([
                'item_id' => (int) $data['item_id'],
                'warehouse_id' => $toWarehouse,
                'location_id' => $toLocation,
                'uom_id' => null,
                'quantity' => $out->base_qty,
                'unit_cost' => $out->unit_cost,
                'date' => $date,
                'document_number' => $docNumber,
                'transaction_type' => 'transfer_in',
                'reference_type' => InventoryMovement::class,
                'reference_id' => $out->id,
                'notes' => $data['notes'] ?? null,
            ], $actor);

            return ['out' => $out, 'in' => $in];
        });
    }

    /**
     * @param  array{item_id: int, warehouse_id: int, location_id?: ?int, uom_id?: ?int, quantity: float|int, date?: ?string, supplier_id?: ?int, notes?: ?string}  $data
     */
    public function returnToSupplier(array $data, User $actor): InventoryMovement
    {
        return $this->recordOut([
            ...$data,
            'transaction_type' => 'return_supplier',
        ], $actor);
    }

    /**
     * @param  array{item_id: int, warehouse_id: int, location_id?: ?int, uom_id?: ?int, quantity: float|int, unit_cost?: float|int|null, date?: ?string, project_id?: ?int, employee_id?: ?int, project_client_id?: ?int, notes?: ?string}  $data
     */
    public function returnFromField(array $data, User $actor): InventoryMovement
    {
        return $this->recordIn([
            ...$data,
            'transaction_type' => 'return_field',
        ], $actor);
    }

    /**
     * @param  array{item_id: int, warehouse_id: int, location_id?: ?int, uom_id?: ?int, direction: string, quantity: float|int, unit_cost?: float|int|null, date?: ?string, notes?: ?string}  $data
     */
    public function adjust(array $data, User $actor): InventoryMovement
    {
        $payload = [
            ...$data,
            'transaction_type' => 'adjustment',
        ];

        return $data['direction'] === 'in'
            ? $this->recordIn($payload, $actor)
            : $this->recordOut($payload, $actor);
    }

    public function createOpname(int $warehouseId, ?string $date, ?string $notes, User $actor): InventoryOpname
    {
        $opnameDate = $this->dateString($date);
        $this->settings->assertDateOpen($opnameDate);

        return DB::transaction(function () use ($warehouseId, $opnameDate, $notes, $actor): InventoryOpname {
            $opname = InventoryOpname::create([
                'document_number' => $this->settings->nextNumber('opn', $opnameDate),
                'opname_date' => $opnameDate,
                'warehouse_id' => $warehouseId,
                'status' => 'draft',
                'notes' => $notes,
                'created_by' => $actor->id,
            ]);

            $stocks = InventoryStock::with('item')
                ->where('warehouse_id', $warehouseId)
                ->get()
                ->keyBy(fn (InventoryStock $s) => $s->item_id.':'.($s->location_id ?? '0'));

            $activeItems = InventoryItem::where('is_active', true)->orderBy('code')->get();
            foreach ($activeItems as $item) {
                $matching = $stocks->filter(fn (InventoryStock $s) => $s->item_id === $item->id);
                if ($matching->isEmpty()) {
                    InventoryOpnameItem::create([
                        'opname_id' => $opname->id,
                        'item_id' => $item->id,
                        'location_id' => null,
                        'system_qty' => 0,
                        'physical_qty' => 0,
                        'difference_qty' => 0,
                        'unit_cost' => (float) ($item->avg_cost ?: $item->standard_price),
                    ]);

                    continue;
                }

                foreach ($matching as $stock) {
                    InventoryOpnameItem::create([
                        'opname_id' => $opname->id,
                        'item_id' => $item->id,
                        'location_id' => $stock->location_id,
                        'system_qty' => (float) $stock->quantity,
                        'physical_qty' => (float) $stock->quantity,
                        'difference_qty' => 0,
                        'unit_cost' => (float) ($stock->avg_cost ?: $item->avg_cost ?: $item->standard_price),
                    ]);
                }
            }

            return $opname;
        });
    }

    /**
     * @param  array<int|string, array{physical_qty: float|int, notes?: ?string}>  $counts
     */
    public function postOpname(InventoryOpname $opname, array $counts, User $actor): InventoryOpname
    {
        if ($opname->status === 'posted') {
            throw ValidationException::withMessages(['opname' => 'Stock opname ini sudah diposting.']);
        }
        $date = $opname->opname_date->toDateString();
        $this->settings->assertDateOpen($date);

        return DB::transaction(function () use ($opname, $counts, $date, $actor): InventoryOpname {
            $opname->load('items');
            foreach ($opname->items as $line) {
                if (isset($counts[$line->id])) {
                    $physical = round(max(0, (float) $counts[$line->id]['physical_qty']), 3);
                    $diff = round($physical - (float) $line->system_qty, 3);
                    $line->update([
                        'physical_qty' => $physical,
                        'difference_qty' => $diff,
                        'notes' => $counts[$line->id]['notes'] ?? $line->notes,
                    ]);
                } else {
                    $diff = round((float) $line->physical_qty - (float) $line->system_qty, 3);
                }

                if ($diff > 0) {
                    $this->recordIn([
                        'item_id' => $line->item_id,
                        'warehouse_id' => $opname->warehouse_id,
                        'location_id' => $line->location_id,
                        'quantity' => $diff,
                        'unit_cost' => (float) $line->unit_cost,
                        'date' => $date,
                        'document_number' => $opname->document_number,
                        'transaction_type' => 'opname',
                        'reference_type' => InventoryOpname::class,
                        'reference_id' => $opname->id,
                        'notes' => $line->notes ?: 'Selisih lebih hasil Stock Opname',
                    ], $actor);
                } elseif ($diff < 0) {
                    $this->recordOut([
                        'item_id' => $line->item_id,
                        'warehouse_id' => $opname->warehouse_id,
                        'location_id' => $line->location_id,
                        'quantity' => abs($diff),
                        'date' => $date,
                        'document_number' => $opname->document_number,
                        'transaction_type' => 'opname',
                        'reference_type' => InventoryOpname::class,
                        'reference_id' => $opname->id,
                        'notes' => $line->notes ?: 'Selisih kurang hasil Stock Opname',
                    ], $actor);
                }
            }

            $opname->update([
                'status' => 'posted',
                'posted_by' => $actor->id,
                'posted_at' => now(),
            ]);

            return $opname->fresh('items');
        });
    }

    private function lockStockRow(int $itemId, int $warehouseId, ?int $locationId): InventoryStock
    {
        $row = InventoryStock::query()
            ->where('item_id', $itemId)
            ->where('warehouse_id', $warehouseId)
            ->when($locationId === null, fn ($q) => $q->whereNull('location_id'), fn ($q) => $q->where('location_id', $locationId))
            ->lockForUpdate()
            ->first();

        return $row ?? InventoryStock::create([
            'item_id' => $itemId,
            'warehouse_id' => $warehouseId,
            'location_id' => $locationId,
            'quantity' => 0,
            'avg_cost' => 0,
        ]);
    }

    private function consumeLayers(int $itemId, int $warehouseId, ?int $locationId, float $qty, float $fallbackUnitCost): float
    {
        $layers = InventoryStockLayer::query()
            ->where('item_id', $itemId)
            ->where('warehouse_id', $warehouseId)
            ->where('remaining_qty', '>', 0)
            ->when($locationId !== null, fn ($q) => $q->orderByRaw('CASE WHEN location_id = ? THEN 0 ELSE 1 END', [$locationId]))
            ->orderBy('received_date')
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        $remaining = $qty;
        $totalCost = 0.0;

        foreach ($layers as $layer) {
            if ($remaining <= 0) {
                break;
            }
            $take = min((float) $layer->remaining_qty, $remaining);
            $layer->update(['remaining_qty' => round((float) $layer->remaining_qty - $take, 3)]);
            $totalCost += $take * (float) $layer->unit_cost;
            $remaining = round($remaining - $take, 3);
        }

        if ($remaining > 0) {
            $totalCost += $remaining * $fallbackUnitCost;
        }

        return round($totalCost, 2);
    }

    private function dateString(?string $date): string
    {
        return $date && trim($date) !== ''
            ? CarbonImmutable::parse($date)->toDateString()
            : CarbonImmutable::today()->toDateString();
    }
}
