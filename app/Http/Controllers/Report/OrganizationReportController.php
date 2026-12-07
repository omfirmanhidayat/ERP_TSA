<?php

namespace App\Http\Controllers\Report;

use App\Exports\TableExport;
use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Models\Position;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** Laporan > Rank jabatan and the two organization charts: by position and by employee. */
class OrganizationReportController extends Controller
{
    public function ranks(): View
    {
        $positions = $this->rankedPositions();

        return view('report::organization.ranks', [
            'ranks' => $positions->groupBy('rank'),
            'stats' => $this->statsFrom($positions),
        ]);
    }

    /** @return array{positions: int, ranks: int, filled: int, unassigned: int, employees: int, without_manager: int} for the Overview */
    public function stats(): array
    {
        return $this->statsFrom($this->rankedPositions()) + [
            'employees' => Employee::where('employment_status', 'active')->count(),
            'without_manager' => Employee::where('employment_status', 'active')->whereNull('manager_id')->count(),
        ];
    }

    /**
     * @param  Collection<int, Position>  $positions
     * @return array{positions: int, ranks: int, filled: int, unassigned: int}
     */
    private function statsFrom(Collection $positions): array
    {
        return [
            'positions' => $positions->count(),
            'ranks' => $positions->pluck('rank')->unique()->count(),
            'filled' => $positions->filter(fn (Position $position) => $position->employees->isNotEmpty())->count(),
            'unassigned' => Employee::where('employment_status', 'active')->whereNull('position_id')->count(),
        ];
    }

    public function positions(): View
    {
        $positions = $this->rankedPositions();
        $byParent = $positions->groupBy(fn (Position $position) => $position->parent_id ?? 0);

        return view('report::organization.positions', [
            'roots' => $positions->filter(fn (Position $position) => ! $position->parent_id || ! $positions->has($position->parent_id))->values(),
            'byParent' => $byParent,
            'unassigned' => Employee::with('unit')->where('employment_status', 'active')->whereNull('position_id')->orderBy('full_name')->get(),
        ]);
    }

    public function employees(Request $request): View
    {
        $employees = $this->activeEmployees();
        $focus = $request->integer('employee') ? $employees->get($request->integer('employee')) : null;
        $byManager = $employees->groupBy(fn (Employee $employee) => $employee->manager_id && $employees->has($employee->manager_id) ? $employee->manager_id : 0);

        return view('report::organization.employees', [
            'roots' => $focus ? collect([$focus]) : ($byManager->get(0) ?? collect())->sortBy(fn (Employee $employee) => [$employee->position?->rank ?? Position::LOWEST_RANK + 1, $employee->full_name])->values(),
            'byManager' => $byManager,
            'focus' => $focus,
            'everyone' => $employees->sortBy('full_name')->mapWithKeys(fn (Employee $employee) => [$employee->id => $employee->full_name.($employee->job_title ? ' · '.$employee->job_title : '')]),
            'total' => $employees->count(),
            'withoutManager' => $employees->filter(fn (Employee $employee) => ! $employee->manager_id)->count(),
        ]);
    }

    public function exportRanks(): BinaryFileResponse
    {
        $rows = $this->rankedPositions()->map(fn (Position $position) => [
            $position->rank, Position::rankLabel($position->rank), $position->name, $position->code, $position->parent?->name ?? '',
            $position->employees->count(), $position->employees->pluck('full_name')->join(', '), $position->is_active ? 'Dipakai' : 'Tidak dipakai',
        ])->all();

        return Excel::download(new TableExport('Rank jabatan', ['Rank', 'Tingkat', 'Jabatan', 'Kode', 'Atasan default', 'Jumlah pemegang', 'Pemegang', 'Status'], $rows),
            'rank-jabatan-'.today()->format('Y-m-d').'.xlsx');
    }

    public function exportStructure(): BinaryFileResponse
    {
        $employees = $this->activeEmployees();
        $chain = function (Employee $employee) use ($employees): string {
            $names = [];
            $seen = [$employee->id];
            for ($boss = $employees->get((int) $employee->manager_id); $boss && ! in_array($boss->id, $seen, true); $boss = $employees->get((int) $boss->manager_id)) {
                array_unshift($names, $boss->full_name);
                $seen[] = $boss->id;
            }

            return implode(' > ', [...$names, $employee->full_name]);
        };
        $counts = $employees->countBy('manager_id');
        $rows = $employees->sortBy(fn (Employee $employee) => [$employee->position?->rank ?? Position::LOWEST_RANK + 1, $employee->full_name])
            ->map(fn (Employee $employee) => [
                $employee->employee_number, $employee->full_name, $employee->position?->name ?? $employee->job_title ?? '', $employee->position?->rank ?? '',
                $employee->unit?->name ?? '', $employee->manager?->full_name ?? '', $employee->manager?->job_title ?? '', $counts->get($employee->id, 0), $chain($employee),
            ])->values()->all();

        return Excel::download(new TableExport('Struktur organisasi', ['NIP', 'Nama', 'Jabatan', 'Rank', 'Unit', 'Atasan langsung', 'Jabatan atasan', 'Bawahan langsung', 'Jalur atasan'], $rows),
            'struktur-organisasi-'.today()->format('Y-m-d').'.xlsx');
    }

    /**
     * Every position, highest rank first, with its active holders.
     *
     * @return Collection<int, Position>
     */
    private function rankedPositions(): Collection
    {
        return Position::with(['parent', 'employees' => fn ($query) => $query->where('employment_status', 'active')->with('unit')->orderBy('full_name')])
            ->ranked()->get()->keyBy('id');
    }

    /** @return Collection<int, Employee> */
    private function activeEmployees(): Collection
    {
        return Employee::with(['position', 'unit', 'manager'])->where('employment_status', 'active')->orderBy('full_name')->get()->keyBy('id');
    }
}
