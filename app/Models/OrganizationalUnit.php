<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class OrganizationalUnit extends Model
{
    /** unit_type => name shown. */
    public const TYPES = ['company' => 'Perusahaan', 'division' => 'Divisi', 'department' => 'Departemen', 'team' => 'Tim'];

    protected $fillable = ['parent_id', 'code', 'name', 'unit_type', 'is_active'];

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    /** The positions set up in this unit. */
    public function positions(): HasMany
    {
        return $this->hasMany(Position::class);
    }

    public function employees(): HasMany
    {
        return $this->hasMany(Employee::class);
    }

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }
}
