<?php

namespace App\Services;

use App\Models\Employee;
use App\Models\Holiday;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/** Counts every paid scheduled day once, across attendance, public holidays, paid leave and paid permits. */
class PayrollPaidDaysCounter
{
    public function __construct(private readonly PaidPermits $permits) {}

    /**
     * @param  list<string>  $scheduledDates  Y-m-d dates of the employee's shift, public holidays included
     * @return array{paid_days:int, attendance_days:int, holiday_days:int, leave_days:int, permit_days:int, unpaid_days:int}
     */
    public function count(Employee $employee, CarbonInterface $from, CarbonInterface $to, array $scheduledDates): array
    {
        $first = max($from->toDateString(), $employee->join_date->toDateString());
        $last = $employee->employment_status === 'resigned' && $employee->end_date
            ? min($to->toDateString(), $employee->end_date->toDateString())
            : $to->toDateString();
        $scheduled = array_flip(array_filter($scheduledDates, fn (string $date) => $date >= $first && $date <= $last));

        $attended = DB::table('attendance_records')->where('employee_id', $employee->id)->whereNotNull('check_in_at')
            ->whereDate('work_date', '>=', $first)->whereDate('work_date', '<=', $last)->pluck('work_date')
            ->mapWithKeys(fn (string $date) => [substr($date, 0, 10) => true])->all();
        $holidays = Holiday::whereDate('holiday_date', '>=', $first)->whereDate('holiday_date', '<=', $last)->get()
            ->mapWithKeys(fn (Holiday $holiday) => [$holiday->holiday_date->toDateString() => true])->all();
        $leave = $this->paidLeave($employee, $first, $last);
        $permit = $this->permits->dates($employee, $first, $last);

        $attended = array_intersect_key($attended, $scheduled);
        $holidays = array_diff_key(array_intersect_key($holidays, $scheduled), $attended);
        $leave = array_diff_key(array_intersect_key($leave, $scheduled), $attended, $holidays);
        $permit = array_diff_key(array_intersect_key($permit, $scheduled), $attended, $holidays, $leave);
        $paid = count($attended) + count($holidays) + count($leave) + count($permit);

        return [
            'paid_days' => $paid, 'attendance_days' => count($attended), 'holiday_days' => count($holidays),
            'leave_days' => count($leave), 'permit_days' => count($permit), 'unpaid_days' => count($scheduled) - $paid,
        ];
    }

    /** @return array<string, true> dates covered by approved leave of a paid type */
    private function paidLeave(Employee $employee, string $first, string $last): array
    {
        $rows = DB::table('leave_requests as requests')->join('leave_types as types', 'types.id', '=', 'requests.leave_type_id')
            ->where('requests.employee_id', $employee->id)->where('requests.status', 'approved')->where('types.is_paid', true)
            ->whereDate('requests.start_date', '<=', $last)->whereDate('requests.end_date', '>=', $first)
            ->get(['requests.start_date as starts', 'requests.end_date as ends']);

        $dates = [];
        foreach ($rows as $row) {
            $until = min($last, substr($row->ends, 0, 10));
            for ($date = CarbonImmutable::parse(max($first, substr($row->starts, 0, 10))); $date->toDateString() <= $until; $date = $date->addDay()) {
                $dates[$date->toDateString()] = true;
            }
        }

        return $dates;
    }
}
