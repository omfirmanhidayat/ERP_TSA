<?php

namespace App\Services;

use App\Models\AttendanceRecord;
use App\Models\Employee;
use App\Models\Holiday;
use App\Models\User;
use App\Models\WorkShift;
use App\Models\WorkSite;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/** The single place that writes check-ins and check-outs, for the web and the Android app. */
class AttendanceRecorder
{
    /** Validation rules shared by check-in and check-out. */
    public const POSITION_RULES = [
        'latitude' => ['required', 'numeric', 'between:-90,90'],
        'longitude' => ['required', 'numeric', 'between:-180,180'],
        'accuracy_meters' => ['nullable', 'integer', 'min:0', 'max:1000'],
        'photo' => ['required', 'image', 'max:5120'],
    ];

    public function __construct(private readonly ImageCompressor $images) {}

    /** @param array{work_site_id:int,latitude:float,longitude:float,accuracy_meters?:int|null} $position */
    public function checkIn(Employee $employee, array $position, UploadedFile $photo, string $source): AttendanceRecord
    {
        $site = $employee->currentSites()->where('work_sites.id', $position['work_site_id'])->first();
        abort_unless($site, 403, 'Lokasi kerja belum ditugaskan kepada Anda.');
        $this->assertInsideGeofence($site, $position);

        $now = CarbonImmutable::now();
        $state = $this->checkInState($employee, $now);
        if (! $state['open']) {
            throw ValidationException::withMessages(['attendance' => $state['message']]);
        }
        $path = $this->images->store($photo, "attendance/{$employee->employee_number}");

        try {
            return AttendanceRecord::create([
                'employee_id' => $employee->id, 'work_site_id' => $site->id, 'work_date' => $now->toDateString(),
                'check_in_at' => $now, 'check_in_latitude' => $position['latitude'], 'check_in_longitude' => $position['longitude'],
                'check_in_accuracy_meters' => $position['accuracy_meters'] ?? null, 'check_in_photo_path' => $path,
                'source' => $source, ...$this->punctuality($employee, $now),
            ]);
        } catch (UniqueConstraintViolationException) {
            Storage::disk('local')->delete($path);
            throw ValidationException::withMessages(['attendance' => 'Absensi hari ini sudah tercatat.']);
        }
    }

    /** @param array{latitude:float,longitude:float,accuracy_meters?:int|null} $position */
    public function checkOut(Employee $employee, array $position, UploadedFile $photo): AttendanceRecord
    {
        $record = $employee->attendance()->with('site')->whereDate('work_date', today()->toDateString())->first();
        if (! $record?->check_in_at) {
            throw ValidationException::withMessages(['attendance' => 'Check-in belum tercatat.']);
        }
        if ($record->check_out_at) {
            throw ValidationException::withMessages(['attendance' => 'Check-out hari ini sudah tercatat.']);
        }
        if ($record->site) {
            $this->assertInsideGeofence($record->site, $position);
        }

        $record->update([
            'check_out_at' => CarbonImmutable::now(),
            'check_out_latitude' => $position['latitude'], 'check_out_longitude' => $position['longitude'],
            'check_out_accuracy_meters' => $position['accuracy_meters'] ?? null,
            'check_out_photo_path' => $this->images->store($photo, "attendance/{$employee->employee_number}"),
        ]);

        return $record;
    }

    /** Set the times by hand, from HR or an approved correction. Earlier GPS and photo evidence is kept. */
    public function setTimes(Employee $employee, CarbonImmutable $date, string $in, ?string $out, User $editor, string $source, ?string $notes): AttendanceRecord
    {
        $checkIn = CarbonImmutable::parse($date->toDateString().' '.$in);
        $record = $employee->attendance()->whereDate('work_date', $date->toDateString())->first()
            ?? new AttendanceRecord([
                'employee_id' => $employee->id, 'work_date' => $date->toDateString(),
                'work_site_id' => $employee->currentSites()->first()?->id,
            ]);
        $record->fill([
            'check_in_at' => $checkIn,
            'check_out_at' => $out ? CarbonImmutable::parse($date->toDateString().' '.$out) : null,
            'source' => $source, 'notes' => $notes, 'edited_by' => $editor->id,
            ...$this->punctuality($employee, $checkIn),
        ])->save();

        return $record;
    }

    /**
     * Late only counts on a scheduled day and beyond the tolerance; the minutes run from the shift start.
     *
     * @return array{status:string,late_minutes:int}
     */
    /**
     * Whether check-in is open now under the employee's shift. A holiday or a day off of the shift has no window.
     *
     * @return array{open: bool, message: ?string, hours: ?string}
     */
    public function checkInState(Employee $employee, ?CarbonImmutable $now = null): array
    {
        $now ??= CarbonImmutable::now();
        $shift = $employee->shift ?? WorkShift::fallback();
        $window = $shift?->checkInWindow($now);
        if (! $window || Holiday::whereDate('holiday_date', $now->toDateString())->exists()) {
            return ['open' => true, 'message' => null, 'hours' => null];
        }
        $hours = $shift->checkInHours();
        if ($window['opens'] && $now->lt($window['opens'])) {
            return ['open' => false, 'message' => 'Absen masuk baru dibuka pukul '.$window['opens']->format('H.i').'.', 'hours' => $hours];
        }
        if ($window['closes'] && $now->gt($window['closes'])) {
            return ['open' => false, 'message' => 'Absen masuk sudah ditutup pukul '.$window['closes']->format('H.i').'. Ajukan koreksi absen bila Anda sudah bekerja.', 'hours' => $hours];
        }

        return ['open' => true, 'message' => null, 'hours' => $hours];
    }

    public function punctuality(Employee $employee, CarbonImmutable $checkIn): array
    {
        $shift = $employee->shift ?? WorkShift::fallback();
        $minutes = $shift?->worksOn($checkIn) ? (int) floor($shift->startsAt($checkIn)->diffInMinutes($checkIn, false)) : 0;

        if ($minutes > 0 && $minutes > $shift->late_tolerance_minutes
            && ! Holiday::whereDate('holiday_date', $checkIn->toDateString())->exists()) {
            return ['status' => 'late', 'late_minutes' => $minutes];
        }

        return ['status' => 'present', 'late_minutes' => 0];
    }

    /** @param array{latitude:float,longitude:float} $position */
    private function assertInsideGeofence(WorkSite $site, array $position): void
    {
        $distance = $site->distanceTo((float) $position['latitude'], (float) $position['longitude']);
        if ($distance > $site->geofence_radius_meters) {
            $shown = number_format($distance, 0, ',', '.');
            throw ValidationException::withMessages([
                'location' => "Anda berada {$shown} m dari {$site->name}. Absen hanya bisa dalam radius {$site->geofence_radius_meters} m.",
            ]);
        }
    }
}
