<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class InventoryScanReport extends Model
{
    public const STATUS_PENDING = 'pending';

    public const STATUS_APPROVED = 'approved';

    public const STATUS_REJECTED = 'rejected';

    protected $fillable = [
        'document_number', 'warehouse_id', 'target_warehouse_id', 'scanner_user_id',
        'approver_user_id', 'status', 'scan_date', 'total_quantity', 'total_value',
        'notes', 'rejection_reason', 'approved_at', 'rejected_at',
    ];

    protected function casts(): array
    {
        return [
            'scan_date' => 'date',
            'total_quantity' => 'float',
            'total_value' => 'float',
            'approved_at' => 'datetime',
            'rejected_at' => 'datetime',
        ];
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(InventoryWarehouse::class, 'warehouse_id');
    }

    public function targetWarehouse(): BelongsTo
    {
        return $this->belongsTo(InventoryWarehouse::class, 'target_warehouse_id');
    }

    public function scanner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'scanner_user_id');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approver_user_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(InventoryScanReportItem::class, 'scan_report_id');
    }

    public function serialNumbers(): HasMany
    {
        return $this->hasMany(InventorySerialNumber::class, 'scan_report_id');
    }
}
