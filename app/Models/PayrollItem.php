<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One employee's pay in one period. */
class PayrollItem extends Model
{
    protected $fillable = [
        'payroll_period_id', 'employee_id', 'gross_amount', 'taxable_gross', 'pension_contribution', 'employee_deductions',
        'employer_contributions', 'income_tax', 'employer_income_tax', 'net_amount', 'calculation_snapshot', 'status',
    ];

    protected function casts(): array
    {
        return [
            'gross_amount' => 'float', 'taxable_gross' => 'float', 'pension_contribution' => 'float', 'employee_deductions' => 'float',
            'employer_contributions' => 'float', 'income_tax' => 'float', 'employer_income_tax' => 'float', 'net_amount' => 'float', 'calculation_snapshot' => 'array',
        ];
    }

    public function period(): BelongsTo
    {
        return $this->belongsTo(PayrollPeriod::class, 'payroll_period_id');
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class)->withTrashed();
    }

    public function lines(): HasMany
    {
        return $this->hasMany(PayrollItemLine::class)->orderBy('id');
    }

    /** @return list<string> what HR has to look at before approving */
    public function notes(): array
    {
        return $this->calculation_snapshot['notes'] ?? [];
    }
}
