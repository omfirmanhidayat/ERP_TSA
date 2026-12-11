<?php

namespace App\Services;

use App\Models\InventoryItem;
use App\Models\InventoryScanReport;
use App\Models\InventoryScanReportItem;
use App\Models\InventorySerialNumber;
use App\Models\User;
use App\Notifications\AppNotice;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

/**
 * Coordinates mobile & web barcode/serial scanning across warehouses:
 * validates global SN uniqueness, records remote scan reports, and posts
 * GRN stock upon approval by the receiving/controlling warehouse.
 */
class InventoryScannerService
{
    public function __construct(
        private InventoryStockService $stock,
        private InventorySettingsService $settings,
    ) {}

    /** @return array{available: bool, serial: string, message: string, status?: string, matched_item?: array{id: int, code: string, name: string, standard_price: float, barcode: ?string}} */
    public function checkSerial(string $serial): array
    {
        $clean = trim($serial);
        if ($clean === '') {
            return [
                'available' => false,
                'serial' => '',
                'message' => 'Barcode / Serial Number tidak boleh kosong.',
            ];
        }

        $existing = InventorySerialNumber::with(['item:id,code,name', 'warehouse:id,name'])
            ->whereRaw('UPPER(serial_number) = ?', [strtoupper($clean)])
            ->first();

        if ($existing) {
            return [
                'available' => false,
                'serial' => $existing->serial_number,
                'status' => $existing->status,
                'message' => "Barcode / SN {$existing->serial_number} sudah pernah discan ({$existing->item?->name} · {$existing->warehouse?->name}) dan tidak bisa muncul ulang.",
            ];
        }

        $matchedItem = InventoryItem::where('is_active', true)
            ->where('uses_barcode_scanner', true)
            ->where(fn ($q) => $q->whereRaw('UPPER(barcode) = ?', [strtoupper($clean)])->orWhereRaw('UPPER(code) = ?', [strtoupper($clean)]))
            ->first(['id', 'code', 'name', 'standard_price', 'barcode']);

        return [
            'available' => true,
            'serial' => strtoupper($clean),
            'message' => 'Barcode / Serial Number unik dan siap discan.',
            'matched_item' => $matchedItem ? [
                'id' => $matchedItem->id,
                'code' => $matchedItem->code,
                'name' => $matchedItem->name,
                'standard_price' => (float) $matchedItem->standard_price,
                'barcode' => $matchedItem->barcode,
            ] : null,
        ];
    }

    /**
     * @param  array{warehouse_id: int, target_warehouse_id?: ?int, scan_date?: ?string, notes?: ?string, lines: array<int, array{item_id: int, serial_number: string, unit_value?: ?float, notes?: ?string}>}  $data
     */
    public function submitReport(array $data, User $scanner): InventoryScanReport
    {
        $scanDate = ($data['scan_date'] ?? null)
            ? CarbonImmutable::parse($data['scan_date'])->toDateString()
            : CarbonImmutable::today()->toDateString();

        $this->settings->assertDateOpen($scanDate);

        $seen = [];
        $normalizedLines = [];
        foreach (array_values($data['lines']) as $idx => $line) {
            $serial = strtoupper(trim((string) ($line['serial_number'] ?? '')));
            if ($serial === '') {
                throw ValidationException::withMessages(["lines.{$idx}.serial_number" => 'Serial number / barcode wajib diisi.']);
            }
            if (isset($seen[$serial])) {
                throw ValidationException::withMessages(["lines.{$idx}.serial_number" => "Barcode / SN {$serial} duplikat dalam daftar scan Anda."]);
            }
            $seen[$serial] = true;
            $normalizedLines[] = [
                'idx' => $idx,
                'item_id' => (int) $line['item_id'],
                'serial_number' => $serial,
                'unit_value' => isset($line['unit_value']) && $line['unit_value'] !== '' && $line['unit_value'] !== null ? (float) $line['unit_value'] : null,
                'notes' => isset($line['notes']) ? trim((string) $line['notes']) : null,
            ];
        }

        $report = DB::transaction(function () use ($data, $normalizedLines, $scanDate, $scanner): InventoryScanReport {
            $existingSerials = InventorySerialNumber::whereIn('serial_number', array_column($normalizedLines, 'serial_number'))
                ->lockForUpdate()
                ->pluck('serial_number')
                ->all();

            if ($existingSerials !== []) {
                $first = $existingSerials[0];
                $foundIdx = collect($normalizedLines)->firstWhere('serial_number', $first)['idx'] ?? 0;
                throw ValidationException::withMessages([
                    "lines.{$foundIdx}.serial_number" => "Barcode / SN {$first} sudah pernah discan dan tidak boleh digunakan lagi.",
                ]);
            }

            $itemsById = InventoryItem::whereIn('id', array_unique(array_column($normalizedLines, 'item_id')))->get()->keyBy('id');

            $totalValue = 0.0;
            $prepared = [];
            foreach ($normalizedLines as $line) {
                /** @var InventoryItem|null $item */
                $item = $itemsById->get($line['item_id']);
                $unitValue = $line['unit_value'] ?? (float) ($item?->standard_price ?: $item?->avg_cost ?: 0);
                $totalValue += $unitValue;
                $prepared[] = [...$line, 'unit_value' => $unitValue];
            }

            $docNumber = $this->settings->nextNumber('scn', $scanDate);

            $report = InventoryScanReport::create([
                'document_number' => $docNumber,
                'warehouse_id' => (int) $data['warehouse_id'],
                'target_warehouse_id' => ! empty($data['target_warehouse_id']) ? (int) $data['target_warehouse_id'] : null,
                'scanner_user_id' => $scanner->id,
                'status' => InventoryScanReport::STATUS_PENDING,
                'scan_date' => $scanDate,
                'total_quantity' => count($prepared),
                'total_value' => round($totalValue, 2),
                'notes' => ! empty($data['notes']) ? trim((string) $data['notes']) : null,
            ]);

            $now = now();
            foreach ($prepared as $line) {
                InventoryScanReportItem::create([
                    'scan_report_id' => $report->id,
                    'item_id' => $line['item_id'],
                    'serial_number' => $line['serial_number'],
                    'unit_value' => $line['unit_value'],
                    'notes' => $line['notes'],
                ]);

                InventorySerialNumber::create([
                    'serial_number' => $line['serial_number'],
                    'item_id' => $line['item_id'],
                    'warehouse_id' => (int) $data['warehouse_id'],
                    'scan_report_id' => $report->id,
                    'unit_value' => $line['unit_value'],
                    'status' => InventorySerialNumber::STATUS_PENDING,
                    'scanned_by_user_id' => $scanner->id,
                    'scanned_at' => $now,
                ]);
            }

            return $report->load(['warehouse', 'targetWarehouse', 'scanner', 'items.item']);
        });

        $this->notifyApprovers($report);

        return $report;
    }

    public function approveReport(InventoryScanReport $report, User $approver, ?string $notes = null): InventoryScanReport
    {
        $updated = DB::transaction(function () use ($report, $approver, $notes): InventoryScanReport {
            $locked = InventoryScanReport::with(['warehouse', 'targetWarehouse', 'items.item', 'scanner'])
                ->lockForUpdate()
                ->findOrFail($report->id);

            if ($locked->status !== InventoryScanReport::STATUS_PENDING) {
                throw ValidationException::withMessages(['status' => 'Laporan scan ini sudah diproses sebelumnya.']);
            }

            $scanDate = $locked->scan_date->toDateString();
            $this->settings->assertDateOpen($scanDate);
            $grnDoc = $this->settings->nextNumber('grn', $scanDate);

            foreach ($locked->items as $line) {
                $movement = $this->stock->recordIn([
                    'document_number' => $grnDoc,
                    'item_id' => $line->item_id,
                    'warehouse_id' => $locked->warehouse_id,
                    'quantity' => 1,
                    'unit_cost' => (float) $line->unit_value,
                    'date' => $scanDate,
                    'transaction_type' => 'grn',
                    'reference_type' => InventoryScanReport::class,
                    'reference_id' => $locked->id,
                    'notes' => trim("Hasil Scan {$locked->document_number} · SN: {$line->serial_number}".($notes ? " · {$notes}" : '')),
                ], $approver);

                InventorySerialNumber::where('scan_report_id', $locked->id)
                    ->where('serial_number', $line->serial_number)
                    ->update([
                        'status' => InventorySerialNumber::STATUS_IN_STOCK,
                        'grn_movement_id' => $movement->id,
                        'warehouse_id' => $locked->warehouse_id,
                        'unit_value' => (float) $line->unit_value,
                    ]);
            }

            $locked->update([
                'status' => InventoryScanReport::STATUS_APPROVED,
                'approver_user_id' => $approver->id,
                'approved_at' => now(),
            ]);

            return $locked->fresh(['warehouse', 'targetWarehouse', 'scanner', 'approver', 'items.item']);
        });

        if ($updated->scanner && $updated->scanner->id !== $approver->id) {
            $updated->scanner->notify(new AppNotice(
                "Laporan scan {$updated->document_number} disetujui",
                "{$approver->name} menyetujui {$updated->items->count()} SN di {$updated->warehouse?->name} (nilai Rp ".number_format((float) $updated->total_value, 0, ',', '.').').',
                'inventory_scanner',
                route('inventory.scanner.index', absolute: false),
            ));
        }

        return $updated;
    }

    public function rejectReport(InventoryScanReport $report, User $approver, string $reason): InventoryScanReport
    {
        $updated = DB::transaction(function () use ($report, $approver, $reason): InventoryScanReport {
            $locked = InventoryScanReport::with(['warehouse', 'scanner'])
                ->lockForUpdate()
                ->findOrFail($report->id);

            if ($locked->status !== InventoryScanReport::STATUS_PENDING) {
                throw ValidationException::withMessages(['status' => 'Laporan scan ini sudah diproses sebelumnya.']);
            }

            InventorySerialNumber::where('scan_report_id', $locked->id)
                ->where('status', InventorySerialNumber::STATUS_PENDING)
                ->delete();

            $locked->update([
                'status' => InventoryScanReport::STATUS_REJECTED,
                'approver_user_id' => $approver->id,
                'rejection_reason' => trim($reason),
                'rejected_at' => now(),
            ]);

            return $locked->fresh(['warehouse', 'targetWarehouse', 'scanner', 'approver', 'items.item']);
        });

        if ($updated->scanner && $updated->scanner->id !== $approver->id) {
            $updated->scanner->notify(new AppNotice(
                "Laporan scan {$updated->document_number} ditolak",
                "Alasan: {$updated->rejection_reason}",
                'inventory_scanner',
                route('inventory.scanner.index', absolute: false),
            ));
        }

        return $updated;
    }

    private function notifyApprovers(InventoryScanReport $report): void
    {
        /** @var Collection<int, User> $approvers */
        $approvers = User::where('id', '!=', $report->scanner_user_id)
            ->get()
            ->filter(fn (User $u) => InventoryAccess::can($u, 'inventory.scanner.approve'))
            ->values();

        if ($approvers->isEmpty()) {
            return;
        }

        $targetLabel = $report->targetWarehouse ? " → {$report->targetWarehouse->name}" : '';
        Notification::send($approvers, new AppNotice(
            "Laporan scan gudang {$report->document_number}",
            "{$report->scanner?->name} melaporkan ".((int) $report->total_quantity)." SN di {$report->warehouse?->name}{$targetLabel} (Rp ".number_format((float) $report->total_value, 0, ',', '.').').',
            'inventory_scanner',
            route('inventory.scanner.index', absolute: false),
        ));
    }
}
