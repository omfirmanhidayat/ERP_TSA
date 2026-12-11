<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class InventoryItem extends Model
{
    protected $fillable = [
        'code', 'barcode', 'name', 'category_id', 'sub_category_id', 'base_uom_id',
        'default_supplier_id', 'min_stock', 'standard_price', 'avg_cost', 'description',
        'is_active', 'uses_barcode_scanner',
    ];

    protected function casts(): array
    {
        return [
            'min_stock' => 'float',
            'standard_price' => 'float',
            'avg_cost' => 'float',
            'is_active' => 'boolean',
            'uses_barcode_scanner' => 'boolean',
        ];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(InventoryCategory::class, 'category_id');
    }

    public function subCategory(): BelongsTo
    {
        return $this->belongsTo(InventoryCategory::class, 'sub_category_id');
    }

    public function baseUom(): BelongsTo
    {
        return $this->belongsTo(InventoryUom::class, 'base_uom_id');
    }

    public function defaultSupplier(): BelongsTo
    {
        return $this->belongsTo(InventorySupplier::class, 'default_supplier_id');
    }

    public function stocks(): HasMany
    {
        return $this->hasMany(InventoryStock::class, 'item_id');
    }

    public function movements(): HasMany
    {
        return $this->hasMany(InventoryMovement::class, 'item_id');
    }

    public function layers(): HasMany
    {
        return $this->hasMany(InventoryStockLayer::class, 'item_id');
    }

    public function conversions(): HasMany
    {
        return $this->hasMany(InventoryUomConversion::class, 'item_id');
    }
}
