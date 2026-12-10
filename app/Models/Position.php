<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A job position (jabatan). Rank 1 is the top; the parent is the position it usually reports to. */
class Position extends Model
{
    /** Rank => what that rank means. Ranks without a name are shown as "Rank N". */
    public const RANKS = [
        1 => 'Pimpinan tertinggi',
        2 => 'Direksi',
        3 => 'Manajer',
        4 => 'Supervisor',
        5 => 'Staf',
        6 => 'Pelaksana lapangan',
        7 => 'Staf pendukung',
    ];

    public const LOWEST_RANK = 10;

    /** Ranks up to this one are level C (CEO and directors): each such position is held by one person. */
    public const LEVEL_C_RANK = 2;

    protected $fillable = ['code', 'name', 'rank', 'sort_order', 'parent_id', 'organizational_unit_id', 'description', 'is_active'];

    protected function casts(): array
    {
        return ['rank' => 'integer', 'sort_order' => 'integer', 'is_active' => 'boolean'];
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    /** The unit this position belongs to; choosing the position on the employee form fills it in. */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(OrganizationalUnit::class, 'organizational_unit_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    public function employees(): HasMany
    {
        return $this->hasMany(Employee::class);
    }

    /** Highest rank first, then the order HR set. */
    public function scopeRanked(Builder $query): void
    {
        $query->orderBy('rank')->orderBy('sort_order')->orderBy('name');
    }

    public function isLevelC(): bool
    {
        return $this->rank <= self::LEVEL_C_RANK;
    }

    public function requiresSupervisor(): bool
    {
        return $this->parent_id !== null || $this->rank > 1;
    }

    /** The active employee already holding this position, leaving out [$except]. */
    public function holderOtherThan(?Employee $except): ?Employee
    {
        return $this->employees()->where('employment_status', 'active')->when($except?->exists, fn ($query) => $query->whereKeyNot($except->id))->orderBy('id')->first();
    }

    /** Whether a level C position of this rank is held by someone active. */
    public static function levelCFilled(int $rank): bool
    {
        return $rank <= self::LEVEL_C_RANK && Employee::where('employment_status', 'active')->whereHas('position', fn ($query) => $query->where('rank', $rank))->exists();
    }

    public static function rankLabel(int $rank): string
    {
        return self::RANKS[$rank] ?? "Rank {$rank}";
    }

    /**
     * Ids of this position and every position under it, so a position never reports to itself.
     *
     * @return list<int>
     */
    public function lineIds(): array
    {
        $found = [$this->id];
        $level = [$this->id];
        while ($level !== []) {
            $level = self::whereIn('parent_id', $level)->whereNotIn('id', $found)->pluck('id')->all();
            $found = [...$found, ...$level];
        }

        return $found;
    }
}
