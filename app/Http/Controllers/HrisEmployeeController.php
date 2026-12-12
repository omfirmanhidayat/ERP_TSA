<?php

namespace App\Http\Controllers;

use App\Exports\TableExport;
use App\Http\Requests\EmployeeRequest;
use App\Models\Employee;
use App\Models\EmployeePayrollComponent;
use App\Models\OrganizationalUnit;
use App\Models\PayrollComponent;
use App\Models\PayrollItem;
use App\Models\Position;
use App\Models\Project;
use App\Models\RecruitmentCandidate;
use App\Models\TaxOpeningBalance;
use App\Models\WorkShift;
use App\Models\WorkSite;
use App\Services\AttendanceBoard;
use App\Services\EmployeeAccounts;
use App\Services\ImageCompressor;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class HrisEmployeeController extends Controller
{
    /** Missing data that stops an employee from using the system. */
    public const GAPS = [
        'account' => 'belum punya akun login',
        'site' => 'belum punya lokasi absen',
        'shift' => 'belum punya jam kerja',
        'manager' => 'belum punya atasan',
    ];

    private const SORTS = ['name' => 'full_name', 'number' => 'employee_number', 'join' => 'join_date'];

    public function index(Request $request): View
    {
        Gate::authorize('viewAny', Employee::class);
        $status = array_key_exists($request->query('status', 'active'), Employee::STATUSES) ? $request->query('status', 'active') : 'active';
        $sort = array_key_exists($request->query('sort', 'name'), self::SORTS) ? $request->query('sort', 'name') : 'name';

        $base = $this->filtered($request);
        $counts = (clone $base)->toBase()->groupBy('employment_status')->selectRaw('employment_status, COUNT(*) as total')->pluck('total', 'employment_status');

        return view('hris::employees.index', [
            'employees' => $base->where('employment_status', $status)->with(['unit', 'manager', 'currentSites'])
                ->orderBy(self::SORTS[$sort], $sort === 'join' ? 'desc' : 'asc')->paginate(25)->withQueryString(),
            'counts' => $counts,
            'status' => $status,
            'sort' => $sort,
            'units' => OrganizationalUnit::where('is_active', true)->orderBy('name')->get(),
            'isTeamView' => ! $request->user()->can('hris.employee.view'),
        ]);
    }

    /** With ?candidate=, the form starts with the details of an applicant accepted in the recruitment web app. */
    public function create(Request $request): View
    {
        Gate::authorize('create', Employee::class);
        $candidate = $request->filled('candidate') ? RecruitmentCandidate::where('status', 'new')->find($request->integer('candidate')) : null;

        return view('hris::employees.form', $this->formData(new Employee([
            'employee_number' => Employee::nextNumber(), 'employment_type' => 'contract',
            'employment_status' => 'active', 'join_date' => today(),
            ...($candidate?->employeeDefaults() ?? []),
        ])) + ['candidate' => $candidate]);
    }

    /** A new employee gets a login right away: username and password are the NIP. */
    public function store(EmployeeRequest $request, ImageCompressor $images, EmployeeAccounts $accounts): RedirectResponse
    {
        [$employee, $account] = DB::transaction(function () use ($request, $accounts) {
            $employee = Employee::create($request->employeeData());
            if ($candidate = $request->validated('recruitment_candidate_id')) {
                RecruitmentCandidate::whereKey($candidate)->where('status', 'new')->update(['status' => 'hired', 'employee_id' => $employee->id]);
            }
            $this->assignSites($employee, $request->siteIds());
            if ($project = $request->validated('project_id')) {
                Project::lockOpen((int) $project)->employees()->syncWithoutDetaching([$employee->id]);
            }

            return [$employee, $accounts->create($employee)];
        });
        if ($photo = $request->file('photo')) {
            EmployeePhotoController::replace($employee, $photo, $images);
        } elseif (($candidate = RecruitmentCandidate::find($request->validated('recruitment_candidate_id'))) && $candidate->isImage('foto')) {
            EmployeePhotoController::replaceWith($employee, Storage::disk('local')->get($candidate->document('foto')['path']), $images);
        }

        return redirect()->route('hris.employees.show', ['employee' => $employee, 'tab' => 'account'])
            ->with('status', $account
                ? "{$employee->full_name} ditambahkan. Akun login dibuat: username {$account->username}, kata sandi sama dengan NIP ({$employee->employee_number})."
                : "{$employee->full_name} ditambahkan. Username ".EmployeeAccounts::usernameFor($employee->employee_number).' sudah dipakai akun lain; buat akun login dengan username lain di bawah.');
    }

    public function show(Request $request, Employee $employee, AttendanceBoard $board): View
    {
        Gate::authorize('view', $employee);
        $tabs = ['profile' => 'Profil'];
        if ($request->user()->can('viewAttendance', $employee)) {
            $tabs['attendance'] = 'Kehadiran';
        }
        if ($request->user()->can('update', $employee)) {
            $tabs += ['sites' => 'Lokasi kerja', 'shift' => 'Jam kerja'];
        }
        if ($request->user()->can('hris.settings.manage')) {
            $tabs['salary'] = 'Gaji';
        }
        if ($request->user()->can('manageAccount', $employee)) {
            $tabs['account'] = 'Akun login';
        }
        $tab = array_key_exists($request->query('tab', 'profile'), $tabs) ? $request->query('tab', 'profile') : 'profile';

        $data = ['employee' => $employee->load(['unit', 'position', 'manager', 'shift', 'currentSites', 'subordinates', 'user.roles']), 'tabs' => $tabs, 'tab' => $tab];
        if ($tab === 'profile' && $request->user()->can('hris.employee.manage')) {
            $data['application'] = RecruitmentCandidate::where('employee_id', $employee->id)->first();
        }
        if (Project::available($request->user(), 'hris')) {
            $employee->load('projects');
        }
        if ($tab === 'attendance') {
            $month = self::month($request);
            $days = $board->build(collect([$employee]), $month, $month->endOfMonth()->startOfDay())[$employee->id];
            $data += ['month' => $month, 'days' => array_reverse($days), 'totals' => $board->totals($days)];
        }
        if ($tab === 'salary') {
            $data += [
                'current' => EmployeePayrollComponent::inForce([$employee->id], CarbonImmutable::today())->get($employee->id) ?? collect(),
                'amounts' => EmployeePayrollComponent::with('component')->where('employee_id', $employee->id)->orderByDesc('effective_from')->orderBy('payroll_component_id')->get(),
                'components' => PayrollComponent::assignable()->orderBy('component_type', 'desc')->orderBy('id')->get(),
                'payslips' => PayrollItem::with('period')->where('employee_id', $employee->id)->get()->sortByDesc('period.ends_on')->take(12),
                'opening' => TaxOpeningBalance::where('employee_id', $employee->id)->where('year', today()->year)->first(),
            ];
        }
        if ($tab === 'sites') {
            $data += [
                'sites' => WorkSite::where('is_active', true)->orWhereIn('id', $employee->currentSites->modelKeys())->orderBy('name')->get(),
                'assignedSites' => $employee->currentSites->modelKeys(),
                'siteHistory' => DB::table('employee_work_sites')->join('work_sites', 'work_sites.id', '=', 'employee_work_sites.work_site_id')
                    ->where('employee_id', $employee->id)->orderByDesc('effective_from')->orderBy('work_sites.name')
                    ->get(['work_sites.name', 'employee_work_sites.effective_from', 'employee_work_sites.effective_until']),
            ];
        }
        if ($tab === 'shift') {
            $data['shifts'] = WorkShift::where('is_active', true)->orWhere('id', $employee->work_shift_id)->orderByDesc('is_default')->orderBy('name')->get();
        }
        if ($tab === 'account') {
            $data['roles'] = $this->assignableRoles($request);
        }

        return view('hris::employees.show', $data);
    }

    public function edit(Employee $employee): View
    {
        Gate::authorize('update', $employee);

        return view('hris::employees.form', $this->formData($employee));
    }

    public function update(EmployeeRequest $request, Employee $employee, ImageCompressor $images, EmployeeAccounts $accounts): RedirectResponse
    {
        $oldNumber = $employee->employee_number;
        DB::transaction(function () use ($request, $employee, $accounts, $oldNumber) {
            $employee->update($request->employeeData());
            $this->assignSites($employee, $request->siteIds());
            if ($project = $request->validated('project_id')) {
                Project::lockOpen((int) $project)->employees()->syncWithoutDetaching([$employee->id]);
            }
            $accounts->followNumber($employee, $oldNumber);
        });
        if ($photo = $request->file('photo')) {
            EmployeePhotoController::replace($employee, $photo, $images);
        }

        return redirect()->route('hris.employees.show', $employee)->with('status', 'Perubahan data disimpan.');
    }

    /**
     * Removes the employee from every list and deletes their login (EmployeeAccounts::remove). The employee record is
     * soft-deleted, so attendance, requests and payslips keep their name. Direct reports move up to the deleted employee's own superior.
     */
    public function destroy(Employee $employee, EmployeeAccounts $accounts): RedirectResponse
    {
        Gate::authorize('delete', $employee);
        DB::transaction(function () use ($employee, $accounts) {
            Employee::where('manager_id', $employee->id)->update(['manager_id' => $employee->manager_id]);
            $accounts->remove($employee);
            $employee->delete();
        });

        return redirect()->route('hris.employees.index')->with('status', $employee->full_name.' dihapus dari daftar karyawan.');
    }

    /** The Lokasi kerja tab: the sites this employee may check in at. */
    public function updateSites(Request $request, Employee $employee): RedirectResponse
    {
        Gate::authorize('update', $employee);
        $ids = $request->validate([
            'work_site_ids' => ['nullable', 'array'],
            'work_site_ids.*' => ['integer', 'exists:work_sites,id'],
        ])['work_site_ids'] ?? [];
        $this->assignSites($employee, array_values(array_unique(array_map('intval', $ids))));

        return redirect()->route('hris.employees.show', ['employee' => $employee, 'tab' => 'sites'])
            ->with('status', $ids === [] ? 'Semua lokasi kerja dilepas. Karyawan ini tidak bisa absen sampai diberi lokasi.' : 'Lokasi kerja disimpan.');
    }

    /** The Jam kerja tab: the shift lateness and work days are counted from. */
    public function updateShift(Request $request, Employee $employee): RedirectResponse
    {
        Gate::authorize('update', $employee);
        $data = $request->validate(['work_shift_id' => ['nullable', 'integer', 'exists:work_shifts,id']]);
        $employee->update(['work_shift_id' => $data['work_shift_id'] ?? null]);

        return redirect()->route('hris.employees.show', ['employee' => $employee, 'tab' => 'shift'])->with('status', 'Jam kerja disimpan.');
    }

    public function export(Request $request): BinaryFileResponse
    {
        Gate::authorize('create', Employee::class);
        $rows = $this->filtered($request)->with(['unit', 'manager', 'shift', 'currentSites'])->orderBy('employee_number')->get()
            ->map(fn (Employee $employee) => [
                $employee->employee_number, $employee->full_name, $employee->job_title, $employee->unit?->name, $employee->manager?->full_name,
                Employee::TYPES[$employee->employment_type] ?? $employee->employment_type, Employee::STATUSES[$employee->employment_status] ?? $employee->employment_status,
                $employee->join_date->format('d/m/Y'), $employee->end_date?->format('d/m/Y'), $employee->shift?->name,
                $employee->currentSites->pluck('name')->join(', '), $employee->phone, $employee->email,
            ])->all();

        return Excel::download(new TableExport('Karyawan', [
            'NIP', 'Nama', 'Jabatan', 'Unit', 'Atasan', 'Jenis', 'Status', 'Bergabung', 'Berakhir', 'Jam kerja', 'Lokasi absen', 'Telepon', 'Email',
        ], $rows), 'data-karyawan-'.today()->format('Y-m-d').'.xlsx');
    }

    public static function applyGap(Builder $query, string $gap): void
    {
        match ($gap) {
            'account' => $query->whereNull('user_id'),
            'site' => $query->whereDoesntHave('currentSites'),
            'shift' => $query->whereNull('work_shift_id'),
            'manager' => $query->whereNull('manager_id')->whereDoesntHave('subordinates'),
            default => null,
        };
    }

    /** First day of the month in ?month=YYYY-MM, never in the future. */
    public static function month(Request $request): CarbonImmutable
    {
        $value = (string) $request->query('month');
        $current = CarbonImmutable::today()->startOfMonth();
        if (! preg_match('/^20\d{2}-(0[1-9]|1[0-2])$/', $value)) {
            return $current;
        }

        return CarbonImmutable::parse($value.'-01')->min($current);
    }

    private function filtered(Request $request): Builder
    {
        $search = trim((string) $request->query('q'));
        $project = $request->validate(['project_id' => Project::referenceRules($request->user(), openOnly: false, from: 'hris')])['project_id'] ?? null;
        $query = Employee::visibleTo($request->user())
            ->when($project, fn (Builder $query, $id) => $query->whereHas('projects', fn (Builder $projects) => $projects->whereKey($id)))
            ->when($search !== '', fn (Builder $query) => $query->where(fn (Builder $inner) => $inner
                ->where('full_name', 'like', "%{$search}%")->orWhere('employee_number', 'like', "%{$search}%")
                ->orWhere('job_title', 'like', "%{$search}%")->orWhere('phone', 'like', "%{$search}%")))
            ->when($request->integer('unit'), fn (Builder $query, int $unit) => $query->where('organizational_unit_id', $unit))
            ->when(array_key_exists((string) $request->query('type'), Employee::TYPES), fn (Builder $query) => $query->where('employment_type', $request->query('type')));
        self::applyGap($query, (string) $request->query('missing'));

        return $query;
    }

    /** @return array<string, mixed> */
    private function formData(Employee $employee): array
    {
        $excluded = $employee->exists ? [$employee->id, ...$employee->teamIds()] : [];

        return [
            'employee' => $employee,
            'units' => OrganizationalUnit::where(fn (Builder $query) => $query->where('is_active', true)->orWhereIn('id', Position::where('is_active', true)->whereNotNull('organizational_unit_id')->select('organizational_unit_id'))
                ->when($employee->organizational_unit_id, fn (Builder $inner, int $current) => $inner->orWhere('id', $current)))->orderBy('name')->get(),
            'managers' => Employee::where(fn (Builder $query) => $query->where('employment_status', 'active')
                ->when($employee->manager_id, fn (Builder $inside, int $current) => $inside->orWhere('id', $current)))
                ->whereNotIn('id', $excluded)->orderBy('full_name')->get(['id', 'full_name', 'job_title', 'position_id', 'employment_status']),
            'positions' => Position::where(fn (Builder $query) => $query->where('is_active', true)->when($employee->position_id, fn (Builder $inner, int $current) => $inner->orWhere('id', $current)))
                ->ranked()->get(),
            'levelCHolders' => Employee::where('employment_status', 'active')->whereKeyNot($employee->id ?? 0)
                ->whereHas('position', fn (Builder $query) => $query->where('rank', '<=', Position::LEVEL_C_RANK))
                ->orderBy('id')->get(['position_id', 'full_name'])->unique('position_id')->pluck('full_name', 'position_id'),
            'shifts' => WorkShift::where('is_active', true)->orderByDesc('is_default')->orderBy('name')->get(),
            'sites' => WorkSite::where('is_active', true)->orderBy('name')->get(),
            'assignedSites' => $employee->exists ? $employee->currentSites->pluck('id')->all() : [],
        ];
    }

    /** @return list<string> */
    private function assignableRoles(Request $request): array
    {
        return AccessController::assignableRoles($request->user())->all();
    }

    /**
     * Assignments are history: a removed site ends yesterday instead of disappearing.
     *
     * @param  list<int>  $siteIds
     */
    private function assignSites(Employee $employee, array $siteIds): void
    {
        $current = DB::table('employee_work_sites')->where('employee_id', $employee->id)
            ->where(fn ($query) => $query->whereNull('effective_until')->orWhereDate('effective_until', '>=', today()->toDateString()))->get();

        foreach ($current->whereNotIn('work_site_id', $siteIds) as $assignment) {
            $row = DB::table('employee_work_sites')->where('id', $assignment->id);
            $assignment->effective_from >= today()->toDateString()
                ? $row->delete()
                : $row->update(['effective_until' => today()->subDay()->toDateString(), 'updated_at' => now()]);
        }
        foreach (array_diff($siteIds, $current->pluck('work_site_id')->all()) as $siteId) {
            DB::table('employee_work_sites')->insert([
                'employee_id' => $employee->id, 'work_site_id' => $siteId, 'effective_from' => today()->toDateString(),
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }
}
