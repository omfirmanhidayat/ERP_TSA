<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A group of items that share how they lose value, such as computers or measuring tools. */
class AssetCategory extends Model
{
    public const METHODS = ['straight_line' => 'Garis lurus', 'declining_balance' => 'Saldo menurun', 'none' => 'Tidak disusutkan'];

    /** PMK 72/2023 groups of non-building assets: useful life in months. */
    public const FISCAL_GROUPS = ['1' => ['Kelompok 1', 48], '2' => ['Kelompok 2', 96], '3' => ['Kelompok 3', 192], '4' => ['Kelompok 4', 240]];

    protected $fillable = ['code', 'name', 'description', 'depreciation_method', 'useful_life_months', 'residual_percent', 'fiscal_group', 'is_active'];

    protected function casts(): array
    {
        return ['useful_life_months' => 'integer', 'residual_percent' => 'float', 'is_active' => 'boolean'];
    }

    public function items(): HasMany
    {
        return $this->hasMany(AssetItem::class);
    }
}
