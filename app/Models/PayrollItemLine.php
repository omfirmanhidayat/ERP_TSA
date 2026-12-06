<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PayrollItemLine extends Model
{
    protected $fillable = ['payroll_item_id', 'payroll_component_id', 'code', 'label', 'component_type', 'amount', 'calculation_detail'];

    protected function casts(): array
    {
        return ['amount' => 'float', 'calculation_detail' => 'array'];
    }
}
