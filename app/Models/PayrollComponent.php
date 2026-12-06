<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class PayrollComponent extends Model
{
    /** Filled in by the calculation itself, so never assigned to an employee by hand. */
    public const AUTOMATIC = ['OVERTIME', 'CASH_ADVANCE'];

    public const TYPES = ['earning' => 'Penghasilan', 'deduction' => 'Potongan'];

    public const CALCULATIONS = ['fixed' => 'Per bulan', 'daily' => 'Per hari hadir'];

    protected $fillable = ['code', 'name', 'component_type', 'calculation_type', 'default_amount', 'taxable', 'bpjs_basis', 'is_active'];

    protected function casts(): array
    {
        return ['default_amount' => 'float', 'taxable' => 'boolean', 'bpjs_basis' => 'boolean', 'is_active' => 'boolean'];
    }

    public function scopeAssignable(Builder $query): void
    {
        $query->where('is_active', true)->whereNotIn('code', self::AUTOMATIC);
    }
}
