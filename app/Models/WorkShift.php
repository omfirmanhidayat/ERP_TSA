<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class WorkShift extends Model
{
    /** ISO weekday number => short label. */
    public const DAYS = [1 => 'Sen', 2 => 'Sel', 3 => 'Rab', 4 => 'Kam', 5 => 'Jum', 6 => 'Sab', 7 => 'Min'];

    /** ISO weekday number => full name. */
    public const DAY_NAMES = [1 => 'Senin', 2 => 'Selasa', 3 => 'Rabu', 4 => 'Kamis', 5 => 'Jumat', 6 => 'Sabtu', 7 => 'Minggu'];

    protected $fillable = ['code', 'name', 'start_time', 'end_time', 'late_tolerance_minutes', 'check_in_opens_minutes', 'check_in_closes_minutes', 'work_days', 'is_default', 'is_active'];

    protected function casts(): array
    {
        return ['work_days' => 'array', 'is_default' => 'boolean', 'is_active' => 'boolean', 'check_in_opens_minutes' => 'integer', 'check_in_closes_minutes' => 'integer'];
    }

    public function employees(): HasMany
    {
        return $this->hasMany(Employee::class);
    }

    /** The shift used for employees without one of their own. */
    public static function fallback(): ?self
    {
        return self::where('is_active', true)->orderByDesc('is_default')->orderBy('id')->first();
    }

    public function worksOn(CarbonInterface $date): bool
    {
        return in_array($date->dayOfWeekIso, array_map('intval', $this->work_days), true);
    }

    public function startsAt(CarbonInterface $date): CarbonImmutable
    {
        return CarbonImmutable::parse($date->toDateString().' '.$this->start_time);
    }

    public function endsAt(CarbonInterface $date): CarbonImmutable
    {
        return CarbonImmutable::parse($date->toDateString().' '.$this->end_time);
    }

    /**
     * When check-in may be done on a working day: from the opening (minutes before the start) until the closing (minutes
     * after the start). Null on days off, where check-in stays open for overtime, and when neither limit is set.
     *
     * @return array{opens: ?CarbonImmutable, closes: ?CarbonImmutable}|null
     */
    public function checkInWindow(CarbonInterface $date): ?array
    {
        if (! $this->worksOn($date) || ($this->check_in_opens_minutes === null && $this->check_in_closes_minutes === null)) {
            return null;
        }
        $start = $this->startsAt($date);

        return [
            'opens' => $this->check_in_opens_minutes !== null ? $start->subMinutes($this->check_in_opens_minutes) : null,
            'closes' => $this->check_in_closes_minutes !== null ? $start->addMinutes($this->check_in_closes_minutes) : null,
        ];
    }

    /** The opening time when check-in begins before the shift start, e.g. "08.00", or null. */
    public function checkInOpensTime(): ?string
    {
        if ($this->check_in_opens_minutes === null) {
            return null;
        }

        return CarbonImmutable::parse('2000-01-01 '.$this->start_time)
            ->subMinutes($this->check_in_opens_minutes)
            ->format('H.i');
    }

    /** The closing cutoff time after the shift start, e.g. "13.00", or null without limits. */
    public function checkInClosesTime(): ?string
    {
        if ($this->check_in_closes_minutes === null) {
            return null;
        }

        return CarbonImmutable::parse('2000-01-01 '.$this->start_time)
            ->addMinutes($this->check_in_closes_minutes)
            ->format('H.i');
    }

    /** Readable duration after shift start until check-in closes, e.g. "4 jam" or "2,5 jam". */
    public function checkInClosesHoursLabel(): ?string
    {
        if ($this->check_in_closes_minutes === null) {
            return null;
        }
        $hours = $this->check_in_closes_minutes / 60;
        $formatted = fmod($hours, 1.0) === 0.0
            ? (string) (int) $hours
            : str_replace('.', ',', rtrim(rtrim(number_format($hours, 2, '.', ''), '0'), '.'));

        return $formatted.' jam';
    }

    /** The check-in window in words, e.g. "07.00–12.00", or null without limits. */
    public function checkInHours(): ?string
    {
        if ($this->check_in_opens_minutes === null && $this->check_in_closes_minutes === null) {
            return null;
        }
        $start = CarbonImmutable::parse('2000-01-01 '.$this->start_time);
        $opens = $this->check_in_opens_minutes !== null ? $start->subMinutes($this->check_in_opens_minutes)->format('H.i') : 'kapan saja';
        $closes = $this->check_in_closes_minutes !== null ? $start->addMinutes($this->check_in_closes_minutes)->format('H.i') : 'selesai';

        return $opens.'–'.$closes;
    }

    public function hours(): string
    {
        return substr($this->start_time, 0, 5).'–'.substr($this->end_time, 0, 5);
    }

    /** Readable day range, e.g. "Sen–Sab" or "Sen, Rab, Jum". */
    public function dayRange(): string
    {
        $days = array_map('intval', $this->work_days);
        sort($days);
        if ($this->dayOff() !== null && $this->dayOff() !== 7) {
            return 'Libur '.self::DAY_NAMES[$this->dayOff()];
        }
        if (count($days) > 2 && end($days) - $days[0] === count($days) - 1) {
            return self::DAYS[$days[0]].'–'.self::DAYS[end($days)];
        }

        return implode(', ', array_map(fn (int $day) => self::DAYS[$day], $days));
    }

    /** The one day off when the shift works six days a week, otherwise null. */
    public function dayOff(): ?int
    {
        $off = array_values(array_diff(array_keys(self::DAYS), array_map('intval', $this->work_days)));

        return count($off) === 1 ? $off[0] : null;
    }
}
