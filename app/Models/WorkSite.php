<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class WorkSite extends Model
{
    protected $fillable = ['code', 'name', 'address', 'latitude', 'longitude', 'geofence_radius_meters', 'is_active'];

    protected function casts(): array
    {
        return ['latitude' => 'float', 'longitude' => 'float', 'is_active' => 'boolean'];
    }

    public function employees(): BelongsToMany
    {
        return $this->belongsToMany(Employee::class, 'employee_work_sites')
            ->withPivot(['id', 'effective_from', 'effective_until'])->withTimestamps();
    }

    public function currentEmployees(): BelongsToMany
    {
        return $this->employees()->where('employees.employment_status', 'active')
            ->tap(fn (Builder $query) => self::effectiveOn($query, today()->toDateString()));
    }

    /** Keep only assignments that apply on the given date. */
    public static function effectiveOn(Builder $query, string $date): void
    {
        $query->whereDate('employee_work_sites.effective_from', '<=', $date)
            ->where(fn ($inner) => $inner->whereNull('employee_work_sites.effective_until')
                ->orWhereDate('employee_work_sites.effective_until', '>=', $date));
    }

    /** Great-circle distance in metres between this site and a coordinate. */
    public function distanceTo(float $latitude, float $longitude): int
    {
        $lat1 = deg2rad($this->latitude);
        $lat2 = deg2rad($latitude);
        $deltaLat = deg2rad($latitude - $this->latitude);
        $deltaLon = deg2rad($longitude - $this->longitude);
        $a = sin($deltaLat / 2) ** 2 + cos($lat1) * cos($lat2) * sin($deltaLon / 2) ** 2;

        return (int) round(2 * 6371000 * atan2(sqrt($a), sqrt(1 - $a)));
    }
}
