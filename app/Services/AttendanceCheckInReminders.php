<?php

namespace App\Services;

use App\Models\Employee;
use App\Notifications\AppNotice;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class AttendanceCheckInReminders
{
    public function __construct(private readonly AttendanceBoard $board) {}

    public function sendDue(CarbonImmutable $now): int
    {
        $date = $now->startOfDay();
        $key = $date->toDateString();
        $count = 0;

        Employee::where('employment_status', 'active')->whereDate('join_date', '<=', $key)
            ->whereHas('manager', fn ($query) => $query->where('employment_status', 'active')->whereNotNull('user_id'))
            ->whereNotExists(fn ($query) => $query->from('attendance_check_in_reminders')->whereColumn('employee_id', 'employees.id')->where('work_date', $key))
            ->with('manager.user')->chunkById(250, function (Collection $employees) use ($date, $key, $now, &$count) {
                $board = $this->board->build($employees, $date, $date);
                foreach ($employees->groupBy('manager_id') as $team) {
                    $recipient = $team->first()->manager?->user;
                    if (! $recipient?->canAny(['hris.team.view', 'hris.attendance.view'])) {
                        continue;
                    }

                    $due = $team->filter(fn (Employee $employee) => $board[$employee->id][$key]->missedCheckIn($now) && $employee->id !== $recipient->employee?->id);
                    if ($due->isEmpty()) {
                        continue;
                    }

                    $count += DB::transaction(function () use ($recipient, $due, $key, $now) {
                        $new = $due->filter(fn (Employee $employee) => DB::table('attendance_check_in_reminders')->insertOrIgnore([
                            'employee_id' => $employee->id, 'work_date' => $key, 'sent_at' => $now,
                        ]) === 1);
                        if ($new->isNotEmpty()) {
                            $names = $new->take(3)->pluck('full_name')->join(', ');
                            $suffix = $new->count() > 3 ? ' dan '.($new->count() - 3).' lainnya' : '';
                            $recipient->notify(new AppNotice(
                                'Tim belum absen masuk',
                                $names.$suffix.' belum absen setelah batas jam masuk.',
                                'team',
                                route('hris.attendance.index', ['date' => $key]),
                            ));
                        }

                        return $new->count();
                    });
                }
            });

        return $count;
    }
}
