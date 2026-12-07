<?php

namespace App\Services;

use App\Models\AttendanceCorrection;
use App\Models\Employee;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Asking for a corrected check-in or check-out, and deciding on it. Web and mobile share it. */
class AttendanceCorrections
{
    /** How many days back a correction may go when HR has not chosen: the date itself up to H+31. */
    public const DEFAULT_DAYS = 31;

    public const MAX_DAYS = 90;

    /** Quick choices on the settings form; any number from 1 to MAX_DAYS is accepted. */
    public const CHOICES = [1, 2, 3, 7, 14, 31];

    public const SETTING = 'attendance_correction_days';

    public function __construct(private readonly AttendanceRecorder $recorder, private readonly Notices $notices, private readonly Branding $brand) {}

    /** A correction may be asked until this many days after the attendance date (H+n), set by HR on the Koreksi page. */
    public function days(): int
    {
        $days = (int) $this->brand->get(self::SETTING);

        return $days >= 1 && $days <= self::MAX_DAYS ? $days : self::DEFAULT_DAYS;
    }

    public function saveDays(int $days): void
    {
        $this->brand->save([self::SETTING => (string) $days]);
    }

    /** First date an employee may still ask to correct. */
    public function earliest(Employee $employee): CarbonImmutable
    {
        return CarbonImmutable::today()->subDays($this->days())->max($employee->join_date);
    }

    /** The rule in words, for forms and refusals. */
    public function rule(): string
    {
        return 'Koreksi absen paling lambat H+'.$this->days().', yaitu '.$this->days().' hari setelah tanggal absen.';
    }

    public function submit(Request $request, Employee $employee): AttendanceCorrection
    {
        $data = $request->validate([
            'work_date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today', 'after_or_equal:'.$this->earliest($employee)->toDateString()],
            'check_in_time' => ['required', 'date_format:H:i'],
            'check_out_time' => [Rule::requiredIf($request->input('work_date') !== today()->toDateString()), 'nullable', 'date_format:H:i', 'after:check_in_time'],
            'reason' => ['required', 'string', 'min:5', 'max:1000'],
        ], [
            'work_date.after_or_equal' => 'Tanggal ini sudah lewat batas koreksi. '.$this->rule(),
            'check_out_time.after' => 'Jam pulang harus setelah jam masuk.',
        ]);
        if (AttendanceCorrection::where('employee_id', $employee->id)->whereDate('work_date', $data['work_date'])->where('status', 'pending')->exists()) {
            throw ValidationException::withMessages(['work_date' => 'Koreksi untuk tanggal ini masih menunggu persetujuan.']);
        }

        $correction = AttendanceCorrection::create($data + ['employee_id' => $employee->id, 'status' => 'pending']);
        $this->notices->correctionSubmitted($correction);

        return $correction;
    }

    public function decide(Request $request, AttendanceCorrection $correction, User $user): AttendanceCorrection
    {
        abort_unless(AttendanceCorrection::reviewableBy($user)->whereKey($correction->id)->exists(), 403);
        $data = $request->validate([
            'action' => ['required', Rule::in(['approved', 'rejected'])],
            'review_note' => ['nullable', 'required_if:action,rejected', 'string', 'max:500'],
        ], ['review_note.required_if' => 'Tulis alasan penolakan agar karyawan tahu.']);

        return DB::transaction(function () use ($correction, $data, $user): AttendanceCorrection {
            $locked = AttendanceCorrection::whereKey($correction->id)->lockForUpdate()->firstOrFail();
            abort_unless($locked->status === 'pending', 409, 'Koreksi ini sudah diproses.');
            $locked->update(['status' => $data['action'], 'review_note' => $data['review_note'] ?? null, 'reviewed_by' => $user->id, 'reviewed_at' => now()]);
            if ($data['action'] === 'approved') {
                $this->recorder->setTimes($locked->employee, $locked->work_date, $locked->check_in_time, $locked->check_out_time, $user, 'correction', $locked->reason);
            }
            $this->notices->correctionDecided($locked);

            return $locked;
        });
    }
}
