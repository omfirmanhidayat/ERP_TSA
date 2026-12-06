<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A branch, office or warehouse where assets are kept. */
class AssetBranch extends Model
{
    protected $fillable = ['code', 'name', 'city', 'address', 'pic_employee_id', 'phone', 'is_warehouse', 'is_active'];

    protected function casts(): array
    {
        return ['is_warehouse' => 'boolean', 'is_active' => 'boolean'];
    }

    public function pic(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'pic_employee_id');
    }

    public function assets(): HasMany
    {
        return $this->hasMany(Asset::class);
    }
}
