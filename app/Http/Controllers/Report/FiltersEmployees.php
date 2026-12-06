<?php

namespace App\Http\Controllers\Report;

use App\Models\OrganizationalUnit;
use App\Models\Position;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/** The search, unit and position filters every HR report shares. */
trait FiltersEmployees
{
    /** Narrow a query that has the employees table in it by ?q=, ?unit= and ?position=. */
    protected function filterEmployees(EloquentBuilder|QueryBuilder $query, Request $request): EloquentBuilder|QueryBuilder
    {
        $request->validate(['q' => ['nullable', 'string', 'max:100'], 'unit' => ['nullable', 'integer'], 'position' => ['nullable', 'integer']]);
        $search = trim((string) $request->query('q'));

        return $query
            ->when($search !== '', fn ($inner) => $inner->where(fn ($match) => $match->where('employees.full_name', 'like', "%{$search}%")->orWhere('employees.employee_number', 'like', "%{$search}%")))
            ->when($request->integer('unit'), fn ($inner, int $unit) => $inner->where('employees.organizational_unit_id', $unit))
            ->when($request->integer('position'), fn ($inner, int $position) => $inner->where('employees.position_id', $position));
    }

    /** @return array{units: Collection<int, string>, positions: Collection<int, string>} */
    protected function filterOptions(): array
    {
        return [
            'units' => OrganizationalUnit::where('is_active', true)->orderBy('name')->pluck('name', 'id'),
            'positions' => Position::ranked()->pluck('name', 'id'),
        ];
    }
}
