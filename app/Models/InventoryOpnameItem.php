<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InventoryOpnameItem extends Model
{
    protected $fillable = ['opname_id', 'item_id', 'location_id', 'system_qty', 'physical_qty', 'difference_qty', 'unit_cost', 'notes'];

    protected function casts(): array
    {
        return [
            'system_qty' => 'float',
            'physical_qty' => 'float',
            'difference_qty' => 'float',
            'unit_cost' => 'float',
        ];
    }

    public function opname(): BelongsTo
    {
        return $this->belongsTo(InventoryOpname::class, 'opname_id');
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(InventoryItem::class, 'item_id');
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(InventoryLocation::class, 'location_id');
    }
}
