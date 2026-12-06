<?php

namespace App\Services;

use App\Enums\AttendanceStatus;
use App\Models\AttendanceRecord;
use App\Models\Employee;
use App\Models\Holiday;
use App\Models\WorkShift;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Works out every employee's status per day from check-ins, approved leave and
 * permits, shifts and holidays. Absences are derived here, never stored.
 */
class AttendanceBoard
{
    /**
     * @param  Collection<int, Employee>  $employees
     * @return array<int, array<string, AttendanceDay>> employee id => Y-m-d => day
     */
    public function build(Collection $employees, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $ids = $employees->pluck('id');
        $range = [$from->toDateString(), $to->toDateString()];
        $shifts = WorkShift::all()->keyBy('id');
        $fallbackShift = WorkShift::fallback();

        $records = AttendanceRecord::with('site')->whereIn('employee_id', $ids)
            ->whereDate('work_date', '>=', $range[0])->whereDate('work_date', '<=', $range[1])->get()
            ->groupBy('employee_id')
            ->map(fn (Collection $rows) => $rows->keyBy(fn (AttendanceRecord $row) => $row->work_date->toDateString()));
        $holidays = Holiday::whereDate('holiday_date', '>=', $range[0])->whereDate('holiday_date', '<=', $range[1])->get()
            ->mapWithKeys(fn (Holiday $holiday) => [$holiday->holiday_date->toDateString() => $holiday->name]);
        $leaves = $this->approvedLeaves($ids, $range);
        $permits = $this->approvedPermits($ids, $range);

        $now = CarbonImmutable::now();
        $today = $now->toDateString();
        $board = [];

        foreach ($employees as $employee) {
            $shift = $shifts->get($employee->work_shift_id) ?? $fallbackShift;
            $joined = $employee->join_date->toDateString();
            $left = $employee->employment_status === 'resigned' ? $employee->end_date?->toDateString() : null;

            for ($date = $from->startOfDay(); $date->lte($to); $date = $date->addDay()) {
                $key = $date->toDateString();
                $record = $records->get($employee->id)?->get($key);
                $note = null;

                if ($record?->check_in_at) {
                    $status = AttendanceStatus::tryFrom($record->status) ?? AttendanceStatus::Present;
                } elseif ($key < $joined || ($left && $key > $left)) {
                    $status = null;
                } elseif ($holidays->has($key)) {
                    $status = AttendanceStatus::Holiday;
                    $note = $holidays[$key];
                } elseif (! $shift?->worksOn($date)) {
                    $status = AttendanceStatus::DayOff;
                } elseif (isset($leaves[$employee->id][$key])) {
                    $status = AttendanceStatus::Leave;
                    $note = $leaves[$employee->id][$key];
                } elseif (isset($permits[$employee->id][$key])) {
                    $status = AttendanceStatus::Permit;
                    $note = $permits[$employee->id][$key];
                } elseif ($key > $today) {
                    $status = null;
                } elseif ($key === $today && $now->lt($shift->endsAt($date))) {
                    $status = AttendanceStatus::Waiting;
                } else {
                    $status = AttendanceStatus::Absent;
                }

                $board[$employee->id][$key] = new AttendanceDay($date, $status, $shift, $record, $note);
            }
        }

        return $board;
    }

    public function day(Employee $employee, CarbonImmutable $date): AttendanceDay
    {
        return $this->build(collect([$employee]), $date, $date)[$employee->id][$date->toDateString()];
    }

    /**
     * @param  iterable<AttendanceDay>  $days
     * @return array<string, int> status value => number of days, plus late_minutes and worked_minutes
     */
    public function totals(iterable $days): array
    {
        $totals = array_fill_keys(array_column(AttendanceStatus::cases(), 'value'), 0) + ['late_minutes' => 0, 'worked_minutes' => 0];
        foreach ($days as $day) {
            if ($day->status) {
                $totals[$day->status->value]++;
            }
            $totals['late_minutes'] += $day->record?->late_minutes ?? 0;
            $totals['worked_minutes'] += $day->record?->workedMinutes() ?? 0;
        }

        return $totals;
    }

    /**
     * @param  Collection<int, int>  $ids
     * @param  array{0:string,1:string}  $range
     * @return array<int, array<string, string>>
     */
    private function approvedLeaves(Collection $ids, array $range): array
    {
        $rows = DB::table('leave_requests')->join('leave_types', 'leave_types.id', '=', 'leave_requests.leave_type_id')
            ->whereIn('employee_id', $ids)->where('leave_requests.status', 'approved')
            ->whereDate('start_date', '<=', $range[1])->whereDate('end_date', '>=', $range[0])
            ->get(['employee_id', 'start_date as starts', 'end_date as ends', 'leave_types.name']);

        return $this->spread($rows, $range);
    }

    /**
     * @param  Collection<int, int>  $ids
     * @param  array{0:string,1:string}  $range
     * @return array<int, array<string, string>>
     */
    private function approvedPermits(Collection $ids, array $range): array
    {
        $rows = DB::table('permit_requests')->join('permit_types', 'permit_types.id', '=', 'permit_requests.permit_type_id')
            ->whereIn('employee_id', $ids)->where('permit_requests.status', 'approved')
            ->whereDate('starts_at', '<=', $range[1])
            ->whereRaw('DATE(COALESCE(ends_at, starts_at)) >= ?', [$range[0]])
            ->get(['employee_id', 'starts_at as starts', 'ends_at as ends', 'permit_types.name']);

        return $this->spread($rows, $range);
    }

    /**
     * @param  array{0:string,1:string}  $range
     * @return array<int, array<string, string>> employee id => Y-m-d => type name
     */
    private function spread(Collection $rows, array $range): array
    {
        $dates = [];
        foreach ($rows as $row) {
            $date = CarbonImmutable::parse(max(substr($row->starts, 0, 10), $range[0]));
            $last = min(substr($row->ends ?? $row->starts, 0, 10), $range[1]);
            for (; $date->toDateString() <= $last; $date = $date->addDay()) {
                $dates[$row->employee_id][$date->toDateString()] = $row->name;
            }
        }

        return $dates;
    }
}
