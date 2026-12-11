<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InventoryRequestItem extends Model
{
    protected $fillable = ['request_id', 'item_id', 'uom_id', 'quantity', 'base_quantity', 'fulfilled_quantity', 'estimated_price', 'notes'];

    protected function casts(): array
    {
        return [
            'quantity' => 'float',
            'base_quantity' => 'float',
            'fulfilled_quantity' => 'float',
            'estimated_price' => 'float',
        ];
    }

    public function request(): BelongsTo
    {
        return $this->belongsTo(InventoryRequest::class, 'request_id');
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(InventoryItem::class, 'item_id');
    }

    public function uom(): BelongsTo
    {
        return $this->belongsTo(InventoryUom::class, 'uom_id');
    }
}
