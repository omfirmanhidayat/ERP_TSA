<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Collection;

/** What an employee is paid for one component, from a date on until the next amount starts. */
class EmployeePayrollComponent extends Model
{
    protected $fillable = ['employee_id', 'payroll_component_id', 'amount', 'effective_from', 'effective_until'];

    protected function casts(): array
    {
        return ['amount' => 'float', 'effective_from' => 'immutable_date', 'effective_until' => 'immutable_date'];
    }

    public function component(): BelongsTo
    {
        return $this->belongsTo(PayrollComponent::class, 'payroll_component_id');
    }

    /**
     * The newest amount of every component that applies on a date, zero amounts left out.
     *
     * @param  Collection<int, int>|list<int>  $employeeIds
     * @return Collection<int, Collection<int, self>> employee id => amounts
     */
    public static function inForce(Collection|array $employeeIds, CarbonInterface $on): Collection
    {
        return self::with('component')->whereIn('employee_id', $employeeIds)
            ->whereDate('effective_from', '<=', $on->toDateString())
            ->where(fn ($query) => $query->whereNull('effective_until')->orWhereDate('effective_until', '>=', $on->toDateString()))
            ->whereHas('component', fn ($query) => $query->where('is_active', true))
            ->orderByDesc('effective_from')->orderByDesc('id')->get()
            ->groupBy('employee_id')
            ->map(fn (Collection $rows) => $rows->unique('payroll_component_id')->filter(fn (self $row) => $row->amount > 0)
                ->sortBy(fn (self $row) => [$row->component->component_type === 'deduction', ! $row->component->bpjs_basis, $row->payroll_component_id])->values());
    }
}
