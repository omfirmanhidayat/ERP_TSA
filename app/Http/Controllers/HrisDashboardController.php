<?php

namespace App\Http\Controllers;

use App\Enums\AttendanceStatus;
use App\Models\AttendanceCorrection;
use App\Models\Employee;
use App\Models\PayrollPeriod;
use App\Models\User;
use App\Services\AttendanceBoard;
use App\Services\EmployeeRequests;
use App\Services\TeamOverview;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;

class HrisDashboardController extends Controller
{
    private const CHART_DAYS = 12;

    public function __construct(private readonly AttendanceBoard $board, private readonly TeamOverview $overview) {}

    public function __invoke(Request $request, EmployeeRequests $requests): View|RedirectResponse
    {
        $user = $request->user();
        if (! $user->can('viewAny', Employee::class)) {
            return $user->employee ? redirect()->route('hris.me') : view('hris::no-access');
        }

        $today = CarbonImmutable::today();
        $attendance = $this->overview->attendance($user, self::CHART_DAYS);
        $waiting = [AttendanceStatus::Waiting, AttendanceStatus::Absent];
        $corrections = AttendanceCorrection::reviewableBy($user)->where('status', 'pending')->with('employee')->oldest()->get();
        $contracts = $this->endingContracts($user);

        return view('hris::dashboard', [
            'today' => $today,
            'totals' => $attendance->totals,
            'scheduled' => $attendance->scheduled,
            'trend' => $attendance->trend,
            'missing' => $attendance->rows->filter(fn (object $row) => in_array($row->day->status, $waiting, true))->values(),
            'late' => $attendance->rows->filter(fn (object $row) => $row->day->status === AttendanceStatus::Late)->sortByDesc(fn (object $row) => $row->day->record->late_minutes)->values(),
            'units' => $this->unitsToday($attendance->rows),
            'headcount' => $this->headcount($user, $today),
            'approvals' => $requests->pendingFor($user),
            'corrections' => $corrections,
            'contracts' => (clone $contracts)->orderBy('end_date')->limit(5)->get(),
            'contractCount' => $contracts->count(),
            'overtime' => [$this->overview->overtimeHours($user, $today), $this->overview->overtimeHours($user, $today->subMonthNoOverflow())],
            'payroll' => $user->can('hris.payroll.view') ? PayrollPeriod::withSum('items', 'net_amount')->withCount('items')->has('items')->orderByDesc('ends_on')->first() : null,
            'agenda' => $this->overview->agenda($user),
            'gaps' => $user->can('hris.employee.manage') ? $this->dataGaps() : [],
            'myDay' => $user->employee ? $this->board->day($user->employee, $today) : null,
        ]);
    }

    /** @return array{active:int, joined:int, contract:int} */
    private function headcount(User $user, CarbonImmutable $today): array
    {
        $active = fn (): Builder => Employee::visibleTo($user)->where('employment_status', 'active');

        return [
            'active' => $active()->count(), 'joined' => $active()->whereDate('join_date', '>=', $today->subDays(30)->toDateString())->count(),
            'contract' => $active()->where('employment_type', 'contract')->count(),
        ];
    }

    /** @return Collection<int, object{name:string, id:?int, attended:int, scheduled:int}> */
    private function unitsToday(Collection $rows): Collection
    {
        return $rows->groupBy(fn (object $row) => $row->employee->unit?->name ?? 'Tanpa unit')
            ->map(fn (Collection $group, string $name) => (object) [
                'name' => $name, 'id' => $group->first()->employee->organizational_unit_id,
                'attended' => $group->filter(fn (object $row) => $row->day->status->attended())->count(),
                'scheduled' => $group->count(),
            ])->sortBy('name')->values();
    }

    private function endingContracts(User $user): Builder
    {
        return Employee::visibleTo($user)->where('employment_status', 'active')->whereNotNull('end_date')->whereDate('end_date', '<=', today()->addDays(45)->toDateString());
    }

    /** @return array<string, array{label:string,count:int}> */
    private function dataGaps(): array
    {
        $gaps = [];
        foreach (HrisEmployeeController::GAPS as $key => $label) {
            $query = Employee::where('employment_status', 'active');
            HrisEmployeeController::applyGap($query, $key);
            $count = $query->count();
            if ($count > 0) {
                $gaps[$key] = ['label' => $label, 'count' => $count];
            }
        }

        return $gaps;
    }
}
