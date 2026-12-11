<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InventoryStockLayer extends Model
{
    protected $fillable = ['item_id', 'warehouse_id', 'location_id', 'movement_id', 'received_date', 'initial_qty', 'remaining_qty', 'unit_cost'];

    protected function casts(): array
    {
        return [
            'received_date' => 'date',
            'initial_qty' => 'float',
            'remaining_qty' => 'float',
            'unit_cost' => 'float',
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

    public function location(): BelongsTo
    {
        return $this->belongsTo(InventoryLocation::class, 'location_id');
    }
}
