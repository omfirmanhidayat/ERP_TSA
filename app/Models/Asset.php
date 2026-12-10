<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One tagged unit. Its place, holder, condition and value change only through transactions. */
class Asset extends Model
{
    public const STATUSES = [
        'available' => 'Tersedia', 'assigned' => 'Dipakai karyawan', 'in_transit' => 'Dalam mutasi', 'maintenance' => 'Diperbaiki',
        'loaned' => 'Dipinjam pihak luar', 'lost' => 'Hilang', 'disposed' => 'Dihapuskan',
    ];

    public const CONDITIONS = ['good' => 'Baik', 'minor_damage' => 'Rusak ringan', 'major_damage' => 'Rusak berat'];

    /** Statuses that still count as the company's assets. */
    public const HELD = ['available', 'assigned', 'in_transit', 'maintenance', 'loaned'];

    protected $fillable = [
        'asset_item_id', 'asset_branch_id', 'project_id', 'asset_tag', 'serial_number', 'status', 'condition', 'acquired_on', 'acquisition_cost', 'residual_value',
        'depreciation_method', 'useful_life_months', 'accumulated_depreciation', 'depreciated_until', 'assigned_employee_id', 'assigned_at',
        'destination_branch_id', 'supplier', 'purchase_reference', 'warranty_until', 'notes', 'is_demo',
    ];

    protected function casts(): array
    {
        return [
            'acquired_on' => 'immutable_date', 'depreciated_until' => 'immutable_date', 'assigned_at' => 'immutable_date', 'warranty_until' => 'immutable_date',
            'acquisition_cost' => 'float', 'residual_value' => 'float', 'accumulated_depreciation' => 'float', 'useful_life_months' => 'integer', 'is_demo' => 'boolean',
        ];
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(AssetItem::class, 'asset_item_id');
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(AssetBranch::class, 'asset_branch_id');
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function destination(): BelongsTo
    {
        return $this->belongsTo(AssetBranch::class, 'destination_branch_id');
    }

    public function holder(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'assigned_employee_id');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(AssetTransactionLine::class);
    }

    public function bookValue(): float
    {
        return round($this->acquisition_cost - $this->accumulated_depreciation, 2);
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }
}
