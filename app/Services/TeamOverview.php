<?php

namespace App\Services;

use App\Enums\AttendanceStatus;
use App\Models\Employee;
use App\Models\Holiday;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Figures about the people a user may see, for the web dashboard and the home page of the app. */
class TeamOverview
{
    public function __construct(private readonly AttendanceBoard $board) {}

    /**
     * Today's scheduled people and the head counts of the last working days.
     *
     * @return object{rows:Collection<int, object{employee:Employee, day:AttendanceDay}>, totals:array<string, int>, scheduled:int, trend:list<object{date:CarbonImmutable, counts:array<string, int>, total:int}>}
     */
    public function attendance(User $user, int $days): object
    {
        $today = CarbonImmutable::today();
        $from = $today->subDays($days * 2);
        $employees = Employee::visibleTo($user, 'hris.attendance.view')->employedDuring($from, $today)->with('unit')->orderBy('full_name')->get();
        $board = $this->board->build($employees, $from, $today);
        $rows = $employees->map(fn (Employee $employee) => (object) ['employee' => $employee, 'day' => $board[$employee->id][$today->toDateString()]])
            ->filter(fn (object $row) => in_array($row->day->status, AttendanceStatus::workingDay(), true))->values();

        return (object) [
            'rows' => $rows, 'totals' => $this->board->totals($rows->pluck('day')), 'scheduled' => $rows->count(), 'trend' => $this->trend($board, $days),
        ];
    }

    /**
     * What is coming up: public holidays, time off that starts, and birthdays.
     *
     * @return Collection<int, object{date:CarbonImmutable, title:string, text:string, kind:string}>
     */
    public function agenda(User $user, int $days = 14, int $limit = 7): Collection
    {
        $today = CarbonImmutable::today();
        $range = [$today->toDateString(), $today->addDays($days)->toDateString()];
        $people = Employee::visibleTo($user, 'hris.attendance.view')->where('employment_status', 'active')->get(['id', 'full_name', 'birth_date'])->keyBy('id');

        $holidays = Holiday::whereDate('holiday_date', '>=', $range[0])->whereDate('holiday_date', '<=', $range[1])->get()
            ->map(fn (Holiday $holiday) => (object) ['date' => $holiday->holiday_date, 'title' => $holiday->name, 'text' => 'Libur nasional', 'kind' => 'holiday']);
        $away = collect(['leave' => 'start_date', 'permit' => 'starts_at'])->flatMap(fn (string $starts, string $kind) => DB::table("{$kind}_requests as requests")
            ->join("{$kind}_types as types", 'types.id', '=', "requests.{$kind}_type_id")->where('requests.status', 'approved')->whereIn('requests.employee_id', $people->keys())
            ->whereDate("requests.{$starts}", '>=', $range[0])->whereDate("requests.{$starts}", '<=', $range[1])
            ->get(['requests.employee_id', "requests.{$starts} as starts", 'types.name'])
            ->map(fn (object $row) => (object) ['date' => CarbonImmutable::parse($row->starts)->startOfDay(), 'title' => $people[$row->employee_id]->full_name, 'text' => $row->name, 'kind' => 'away']));
        $birthdays = $people->filter(fn (Employee $person) => $person->birth_date !== null)->map(function (Employee $person) use ($today): object {
            $date = CarbonImmutable::create($today->year, $person->birth_date->month, min($person->birth_date->day, $person->birth_date->month === 2 ? 28 : 31));

            return (object) ['date' => $date->lt($today) ? $date->addYear() : $date, 'title' => $person->full_name, 'text' => 'Ulang tahun', 'kind' => 'birthday'];
        })->filter(fn (object $item) => $item->date->toDateString() <= $range[1]);

        return $holidays->toBase()->concat($away)->concat($birthdays)->sortBy(fn (object $item) => $item->date->toDateString())->take($limit)->values();
    }

    /** Approved overtime hours in the month of a date. */
    public function overtimeHours(User $user, CarbonImmutable $month): float
    {
        return (float) DB::table('overtime_records')->where('status', 'approved')
            ->whereIn('employee_id', Employee::visibleTo($user, 'hris.attendance.view')->select('employees.id'))
            ->whereDate('work_date', '>=', $month->startOfMonth()->toDateString())->whereDate('work_date', '<=', $month->endOfMonth()->toDateString())->sum('hours');
    }

    /**
     * Head counts per working day, oldest first. Today is left out because it is still running.
     *
     * @param  array<int, array<string, AttendanceDay>>  $board
     * @return list<object{date:CarbonImmutable, counts:array<string, int>, total:int}>
     */
    private function trend(array $board, int $limit): array
    {
        $perDate = [];
        foreach ($board as $days) {
            foreach ($days as $key => $day) {
                if ($day->date->isToday() || ! in_array($day->status, AttendanceStatus::workingDay(), true)) {
                    continue;
                }
                $group = match ($day->status) {
                    AttendanceStatus::Present => 'present',
                    AttendanceStatus::Late => 'late',
                    AttendanceStatus::Leave, AttendanceStatus::Permit => 'excused',
                    default => 'absent',
                };
                $perDate[$key] ??= ['present' => 0, 'late' => 0, 'excused' => 0, 'absent' => 0];
                $perDate[$key][$group]++;
            }
        }
        ksort($perDate);
        $perDate = array_slice($perDate, -$limit, null, true);

        return array_map(fn (string $key, array $counts) => (object) [
            'date' => CarbonImmutable::parse($key), 'counts' => $counts, 'total' => array_sum($counts),
        ], array_keys($perDate), $perDate);
    }
}
