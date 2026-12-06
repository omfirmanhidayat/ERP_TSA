<?php

namespace App\Enums;

enum AttendanceStatus: string
{
    case Present = 'present';
    case Late = 'late';
    case Leave = 'leave';
    case Permit = 'permit';
    case Absent = 'absent';
    case Waiting = 'waiting';
    case DayOff = 'off';
    case Holiday = 'holiday';

    public function label(): string
    {
        return match ($this) {
            self::Present => 'Hadir',
            self::Late => 'Terlambat',
            self::Leave => 'Cuti',
            self::Permit => 'Izin',
            self::Absent => 'Tanpa keterangan',
            self::Waiting => 'Belum absen',
            self::DayOff => 'Libur',
            self::Holiday => 'Libur nasional',
        };
    }

    /** One-letter code for the monthly recap grid. */
    public function code(): string
    {
        return match ($this) {
            self::Present => 'H',
            self::Late => 'T',
            self::Leave => 'C',
            self::Permit => 'I',
            self::Absent => 'A',
            self::Waiting => '?',
            self::DayOff => '',
            self::Holiday => 'L',
        };
    }

    public function attended(): bool
    {
        return $this === self::Present || $this === self::Late;
    }

    /**
     * Statuses that make up a working day, in display order.
     *
     * @return list<self>
     */
    public static function workingDay(): array
    {
        return [self::Present, self::Late, self::Leave, self::Permit, self::Waiting, self::Absent];
    }
}
