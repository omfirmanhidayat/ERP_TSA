<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InventoryStock extends Model
{
    protected $fillable = ['item_id', 'warehouse_id', 'location_id', 'quantity', 'avg_cost', 'last_in_at', 'last_out_at'];

    protected function casts(): array
    {
        return [
            'quantity' => 'float',
            'avg_cost' => 'float',
            'last_in_at' => 'datetime',
            'last_out_at' => 'datetime',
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
