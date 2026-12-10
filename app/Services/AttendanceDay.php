<?php

namespace App\Services;

use App\Enums\AttendanceStatus;
use App\Models\AttendanceRecord;
use App\Models\WorkShift;
use Carbon\CarbonImmutable;

/** What happened to one employee on one date. */
final readonly class AttendanceDay
{
    public function __construct(
        public CarbonImmutable $date,
        public ?AttendanceStatus $status,
        public ?WorkShift $shift,
        public ?AttendanceRecord $record = null,
        public ?string $note = null,
    ) {}

    public function missedCheckIn(CarbonImmutable $now): bool
    {
        if (! in_array($this->status, [AttendanceStatus::Waiting, AttendanceStatus::Absent], true)) {
            return false;
        }

        $closes = $this->shift?->checkInWindow($this->date)['closes'] ?? null;

        return $closes !== null && $now->greaterThan($closes);
    }

    /** Checked in on a past day but never checked out. */
    public function missingCheckOut(): bool
    {
        return $this->record?->check_in_at && ! $this->record->check_out_at
            && $this->date->lt(CarbonImmutable::today());
    }
}
