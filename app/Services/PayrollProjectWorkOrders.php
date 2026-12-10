<?php

namespace App\Services;

use App\Models\Employee;
use App\Models\PayrollPeriod;
use App\Models\Project;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PayrollProjectWorkOrders
{
    public const PAGE_SIZE = 100;

    public function __construct(private readonly PayrollWorkOrderBonuses $bonuses) {}

    public function members(Project $project, PayrollPeriod $period): BelongsToMany
    {
        return $project->employees()->employedDuring($period->starts_on, $period->ends_on);
    }

    public function scheme(Project $project): ?object
    {
        $scheme = DB::table('payroll_project_wo_schemes')->where('project_id', $project->id)->first();
        if ($scheme) {
            $scheme->rules = json_decode($scheme->rules, true, flags: JSON_THROW_ON_ERROR);
        }

        return $scheme;
    }

    public function saveScheme(PayrollPeriod $period, Project $project, array $rules, int $version): void
    {
        DB::transaction(function () use ($period, $project, $rules, $version) {
            $period->lockForBonusEdit();
            Project::whereKey($project)->lockForUpdate()->firstOrFail();
            $this->checkVersion($this->scheme($project), $version);

            DB::table('payroll_project_wo_schemes')->upsert([
                'project_id' => $project->id, 'rules' => json_encode($rules, JSON_THROW_ON_ERROR),
                'version' => $version + 1, 'created_at' => now(), 'updated_at' => now(),
            ], ['project_id'], ['rules', 'version', 'updated_at']);
        });
    }

    public function saveCounts(PayrollPeriod $period, Project $project, array $counts, int $version, bool $refresh, int $actor): int
    {
        return DB::transaction(function () use ($period, $project, $counts, $version, $refresh, $actor) {
            $locked = $period->lockForBonusEdit();
            Project::whereKey($project)->lockForUpdate()->firstOrFail();
            $scheme = $this->scheme($project);
            if (! $scheme) {
                throw ValidationException::withMessages(['counts' => 'Simpan skema Bonus WO project terlebih dahulu.']);
            }
            $this->checkVersion($scheme, $version);

            $counts = collect($counts)->reject(fn ($count) => $count === null)->map(fn ($count) => (int) $count);
            $members = $this->members($project, $locked)->whereIn('employees.id', $counts->keys())->pluck('full_name', 'employees.id');
            foreach ($counts->keys() as $employeeId) {
                if (! $members->has($employeeId)) {
                    throw ValidationException::withMessages(['counts' => 'Ada karyawan yang sudah tidak terdaftar pada project atau periode gaji ini. Muat ulang daftar karyawan.']);
                }
            }

            $entries = $this->bonuses->projectRows($locked)->where('project_id', $project->id)
                ->whereIn('employee_id', $members->keys())->pluck('wo_count', 'employee_id');
            $changes = $counts->filter(fn (int $count, $id) => $refresh || ! $entries->has($id) || (int) $entries[$id] !== $count);
            if ($changes->isEmpty()) {
                return 0;
            }

            $ids = $changes->keys()->all();
            $this->checkRecipients($locked, $project, $members, $ids, $scheme->rules['use_tier_base']);
            $rules = json_encode($scheme->rules, JSON_THROW_ON_ERROR);
            DB::table('payroll_project_wo_entries')->upsert($changes->map(fn (int $count, $id) => [
                'payroll_period_id' => $locked->id, 'project_id' => $project->id, 'employee_id' => $id,
                'wo_count' => $count, 'rules' => $rules, 'recorded_by' => $actor, 'created_at' => now(), 'updated_at' => now(),
            ])->values()->all(), ['payroll_period_id', 'project_id', 'employee_id'], ['wo_count', 'rules', 'recorded_by', 'updated_at']);
            $locked->invalidateCalculation();

            return $changes->count();
        });
    }

    public function remove(PayrollPeriod $period, Project $project, int $employeeId): void
    {
        DB::transaction(function () use ($period, $project, $employeeId) {
            $locked = $period->lockForBonusEdit();
            abort_unless($this->bonuses->projectRows($locked)->where('project_id', $project->id)->where('employee_id', $employeeId)->delete() === 1, 404);
            $locked->invalidateCalculation();
        });
    }

    /**
     * @param  list<int>  $projectIds
     * @param  Collection<int, object>  $projectEntries
     * @return Collection<int, object>
     */
    public function projectSummaries(PayrollPeriod $period, array $projectIds, Collection $projectEntries): Collection
    {
        if ($projectIds === []) {
            return collect();
        }

        $projects = Project::whereIn('id', $projectIds)->orderBy('code')->get(['id', 'code', 'name', 'status', 'is_demo']);
        $schemes = DB::table('payroll_project_wo_schemes')->whereIn('project_id', $projectIds)->get()->keyBy('project_id');
        $memberCounts = DB::table('project_employee')
            ->whereIn('project_employee.project_id', $projectIds)
            ->whereIn('project_employee.employee_id', Employee::employedDuring($period->starts_on, $period->ends_on)->select('employees.id'))
            ->groupBy('project_employee.project_id')
            ->selectRaw('project_employee.project_id, count(*) as aggregate')
            ->pluck('aggregate', 'project_employee.project_id');
        $byProject = $projectEntries->groupBy('project_id');

        return $projects->map(function (Project $item) use ($schemes, $memberCounts, $byProject): object {
            $rawScheme = $schemes->get($item->id);
            $rules = $rawScheme ? json_decode($rawScheme->rules, true, flags: JSON_THROW_ON_ERROR) : null;
            $rows = $byProject->get($item->id, collect());

            return (object) [
                'id' => $item->id,
                'code' => $item->code,
                'name' => $item->name,
                'label' => $item->label,
                'status_label' => Project::STATUSES[$item->status] ?? $item->status,
                'has_scheme' => $rules !== null,
                'scheme_summary' => $rules ? PayrollWorkOrderBonuses::describeRules($rules) : null,
                'member_count' => (int) ($memberCounts[$item->id] ?? 0),
                'recorded_count' => $rows->count(),
                'wo_count' => (int) $rows->sum('wo_count'),
                'bonus_amount' => (int) $rows->sum('numbers.amount'),
            ];
        })->sortByDesc(fn (object $row): array => [
            $row->recorded_count > 0 ? 1 : 0,
            $row->has_scheme ? 1 : 0,
            $row->member_count,
        ])->values();
    }

    private function checkVersion(?object $scheme, int $version): void
    {
        if ((int) ($scheme->version ?? 0) !== $version) {
            throw ValidationException::withMessages(['scheme_version' => 'Skema Bonus WO sudah berubah. Periksa skema terbaru sebelum menyimpan ulang.']);
        }
    }

    private function checkRecipients(PayrollPeriod $period, Project $project, Collection $members, array $ids, bool $tierBase): void
    {
        $legacy = $this->bonuses->legacyRecipientIds($period, $ids)
            ->merge($this->bonuses->entryRows($period)->whereIn('employee_id', $ids)->pluck('employee_id'));
        if ($legacy->isNotEmpty()) {
            throw ValidationException::withMessages(['counts' => 'Masih ada catatan WO lama untuk '.$members->only($legacy->all())->join(', ').'. Periksa riwayat Bonus WO.']);
        }

        if ($tierBase) {
            $otherBase = $this->bonuses->projectRows($period)->where('project_id', '<>', $project->id)
                ->whereIn('employee_id', $ids)->where('rules->use_tier_base', true)->pluck('employee_id');
            if ($otherBase->isNotEmpty()) {
                throw ValidationException::withMessages(['counts' => 'Gaji pokok tier sudah dicatat pada project lain untuk '.$members->only($otherBase->all())->join(', ').'. Satu karyawan hanya boleh mendapat satu gaji pokok tier per periode.']);
            }
        }
    }
}
