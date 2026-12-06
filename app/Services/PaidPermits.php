<?php

namespace App\Services;

use App\Models\Employee;
use App\Models\Holiday;
use App\Models\WorkShift;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** Which permit days are paid, given each type's limit per request, month or year. */
class PaidPermits
{
    public const PERIODS = ['request' => 'setiap pengajuan', 'month' => 'sebulan', 'year' => 'setahun'];

    /**
     * Paid permit dates between two dates. Only scheduled days without attendance use up the limit,
     * the earliest first.
     *
     * @param  int|null  $including  a request that counts as approved although it is not yet
     * @return array<string, int> Y-m-d => request id
     */
    public function dates(Employee $employee, string $first, string $last, ?int $including = null): array
    {
        $rows = DB::table('permit_requests as requests')->join('permit_types as types', 'types.id', '=', 'requests.permit_type_id')
            ->where('requests.employee_id', $employee->id)->where('types.is_paid', true)
            ->where(fn ($query) => $query->where('requests.status', 'approved')->when($including, fn ($query) => $query->orWhere('requests.id', $including)))
            ->whereDate('requests.starts_at', '<=', $last)->whereRaw('DATE(COALESCE(requests.ends_at, requests.starts_at)) >= ?', [substr($first, 0, 4).'-01-01'])
            ->orderBy('requests.starts_at')->orderBy('requests.id')
            ->get(['requests.id', 'requests.permit_type_id', 'requests.starts_at', 'requests.ends_at', 'types.max_paid_days', 'types.paid_period']);
        if ($rows->isEmpty()) {
            return [];
        }

        $from = min(array_map(fn (object $row) => substr($row->starts_at, 0, 10), $rows->all()));
        $isWorkday = $this->calendar($employee, $from, $last);
        $used = $paid = $seen = [];
        foreach ($rows as $row) {
            $until = min($last, substr($row->ends_at ?? $row->starts_at, 0, 10));
            for ($date = CarbonImmutable::parse(substr($row->starts_at, 0, 10)); $date->toDateString() <= $until; $date = $date->addDay()) {
                $key = $date->toDateString();
                if (isset($seen[$key]) || ! $isWorkday($date)) {
                    continue;
                }
                $bucket = $row->permit_type_id.'|'.match ($row->paid_period) {
                    'month' => substr($key, 0, 7), 'year' => substr($key, 0, 4), default => "request {$row->id}",
                };
                $used[$bucket] ??= 0;
                if ($row->max_paid_days !== null && $used[$bucket] >= $row->max_paid_days) {
                    continue;
                }
                $used[$bucket]++;
                $seen[$key] = true;
                if ($key >= $first) {
                    $paid[$key] = (int) $row->id;
                }
            }
        }

        return $paid;
    }

    /** "Dibayar 2 hari, 1 hari tidak dibayar" for one request, as if it were approved. */
    public function outcome(Employee $employee, object $permit, int $workingDays): string
    {
        $from = substr($permit->starts_at, 0, 10);
        $to = substr($permit->ends_at ?? $permit->starts_at, 0, 10);
        $paid = count(array_filter($this->dates($employee, $from, $to, $permit->id), fn (int $id) => $id === (int) $permit->id));
        $unpaid = max(0, $workingDays - $paid);

        return match (true) {
            $paid === 0 && ! DB::table('permit_types')->where('id', $permit->permit_type_id)->value('is_paid') => 'Tidak dibayar',
            $unpaid === 0 => 'Dibayar',
            $paid === 0 => 'Tidak dibayar, jatahnya sudah habis',
            default => "Dibayar {$paid} hari, {$unpaid} hari tidak dibayar",
        };
    }

    /** The rule of a permit type in one sentence. */
    public function rule(object $type): string
    {
        return match (true) {
            ! $type->is_paid => 'Tidak dibayar',
            $type->max_paid_days === null => 'Dibayar, tanpa batas hari',
            default => "Dibayar paling banyak {$type->max_paid_days} hari ".self::PERIODS[$type->paid_period],
        };
    }

    /** @return callable(CarbonImmutable): bool scheduled, not a public holiday, and not attended */
    private function calendar(Employee $employee, string $from, string $to): callable
    {
        $shift = $employee->shift ?? WorkShift::fallback();
        $holidays = Holiday::whereDate('holiday_date', '>=', $from)->whereDate('holiday_date', '<=', $to)->get()
            ->mapWithKeys(fn (Holiday $holiday) => [$holiday->holiday_date->toDateString() => true]);
        $attended = DB::table('attendance_records')->where('employee_id', $employee->id)->whereNotNull('check_in_at')
            ->whereDate('work_date', '>=', $from)->whereDate('work_date', '<=', $to)->pluck('work_date')->mapWithKeys(fn (string $date) => [substr($date, 0, 10) => true]);

        return fn (CarbonImmutable $date): bool => (bool) $shift?->worksOn($date) && ! $holidays->has($date->toDateString()) && ! $attended->has($date->toDateString());
    }
}
