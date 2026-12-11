<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InventoryUomConversion extends Model
{
    protected $fillable = ['item_id', 'from_uom_id', 'to_uom_id', 'factor', 'is_active'];

    protected function casts(): array
    {
        return ['factor' => 'float', 'is_active' => 'boolean'];
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(InventoryItem::class, 'item_id');
    }

    public function fromUom(): BelongsTo
    {
        return $this->belongsTo(InventoryUom::class, 'from_uom_id');
    }

    public function toUom(): BelongsTo
    {
        return $this->belongsTo(InventoryUom::class, 'to_uom_id');
    }
}
