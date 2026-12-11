<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InventoryScanReportItem extends Model
{
    protected $fillable = [
        'scan_report_id', 'item_id', 'serial_number', 'unit_value', 'notes',
    ];

    protected function casts(): array
    {
        return [
            'unit_value' => 'float',
        ];
    }

    public function report(): BelongsTo
    {
        return $this->belongsTo(InventoryScanReport::class, 'scan_report_id');
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(InventoryItem::class, 'item_id');
    }
}
