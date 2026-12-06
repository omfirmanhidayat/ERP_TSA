<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Income and tax of the months in a year that were paid before payroll ran in this system. */
class TaxOpeningBalance extends Model
{
    protected $fillable = ['employee_id', 'year', 'through_month', 'taxable_gross', 'pension_contribution', 'tax_withheld'];

    protected function casts(): array
    {
        return ['year' => 'integer', 'through_month' => 'integer', 'taxable_gross' => 'float', 'pension_contribution' => 'float', 'tax_withheld' => 'float'];
    }
}
