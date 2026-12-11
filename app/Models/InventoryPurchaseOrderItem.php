<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InventoryPurchaseOrderItem extends Model
{
    protected $fillable = ['purchase_order_id', 'item_id', 'uom_id', 'quantity', 'base_quantity', 'received_base_quantity', 'unit_price', 'subtotal', 'notes'];

    protected function casts(): array
    {
        return [
            'quantity' => 'float',
            'base_quantity' => 'float',
            'received_base_quantity' => 'float',
            'unit_price' => 'float',
            'subtotal' => 'float',
        ];
    }

    public function purchaseOrder(): BelongsTo
    {
        return $this->belongsTo(InventoryPurchaseOrder::class, 'purchase_order_id');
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
