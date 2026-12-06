<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A kind of asset: one model of laptop, one type of splicer. Each tagged unit of it is an Asset. */
class AssetItem extends Model
{
    protected $fillable = ['asset_category_id', 'code', 'name', 'brand', 'model', 'unit', 'specification', 'min_stock', 'default_cost', 'is_requestable', 'is_active'];

    protected function casts(): array
    {
        return ['min_stock' => 'integer', 'default_cost' => 'float', 'is_requestable' => 'boolean', 'is_active' => 'boolean'];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(AssetCategory::class, 'asset_category_id');
    }

    public function assets(): HasMany
    {
        return $this->hasMany(Asset::class);
    }

    public function label(): string
    {
        return trim($this->name.($this->brand || $this->model ? ' · '.trim($this->brand.' '.$this->model) : ''));
    }
}
