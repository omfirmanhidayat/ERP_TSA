<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InventorySerialNumber extends Model
{
    public const STATUS_PENDING = 'pending';

    public const STATUS_IN_STOCK = 'in_stock';

    public const STATUS_ISSUED = 'issued';

    protected $fillable = [
        'serial_number', 'item_id', 'warehouse_id', 'scan_report_id',
        'grn_movement_id', 'issue_movement_id', 'unit_value', 'status',
        'scanned_by_user_id', 'scanned_at',
    ];

    protected function casts(): array
    {
        return [
            'unit_value' => 'float',
            'scanned_at' => 'datetime',
        ];
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(InventoryItem::class, 'item_id');
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(InventoryWarehouse::class, 'warehouse_id');
    }

    public function scanReport(): BelongsTo
    {
        return $this->belongsTo(InventoryScanReport::class, 'scan_report_id');
    }

    public function grnMovement(): BelongsTo
    {
        return $this->belongsTo(InventoryMovement::class, 'grn_movement_id');
    }

    public function issueMovement(): BelongsTo
    {
        return $this->belongsTo(InventoryMovement::class, 'issue_movement_id');
    }

    public function scannedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'scanned_by_user_id');
    }
}
