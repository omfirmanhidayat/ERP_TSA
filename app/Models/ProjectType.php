<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ProjectType extends Model
{
    use HasFactory;

    /** Kinds of work a project type belongs to. */
    public const CATEGORIES = ['deployment' => 'Deployment', 'maintenance' => 'Maintenance', 'dismantle' => 'Dismantle', 'other' => 'Lainnya'];

    protected $fillable = ['code', 'name', 'category', 'is_ftth', 'is_active'];

    protected function casts(): array
    {
        return ['is_ftth' => 'boolean', 'is_active' => 'boolean'];
    }

    public function projects(): HasMany
    {
        return $this->hasMany(Project::class);
    }

    public function getLabelAttribute(): string
    {
        return $this->code === $this->name ? $this->code : $this->code.' · '.$this->name;
    }
}
