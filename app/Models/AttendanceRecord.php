<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AttendanceRecord extends Model
{
    protected $fillable = [
        'employee_id', 'work_site_id', 'work_date', 'check_in_at', 'check_in_latitude', 'check_in_longitude',
        'check_in_accuracy_meters', 'check_in_photo_path', 'check_out_at', 'check_out_latitude', 'check_out_longitude',
        'check_out_accuracy_meters', 'check_out_photo_path', 'status', 'late_minutes', 'source', 'notes', 'edited_by',
    ];

    protected function casts(): array
    {
        return [
            'work_date' => 'date:Y-m-d',
            'check_in_at' => 'immutable_datetime',
            'check_out_at' => 'immutable_datetime',
            'check_in_latitude' => 'float', 'check_in_longitude' => 'float',
            'check_out_latitude' => 'float', 'check_out_longitude' => 'float',
        ];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class)->withTrashed();
    }

    public function site(): BelongsTo
    {
        return $this->belongsTo(WorkSite::class, 'work_site_id');
    }

    public function editor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'edited_by');
    }

    public function workedMinutes(): ?int
    {
        if (! $this->check_in_at || ! $this->check_out_at) {
            return null;
        }

        return (int) $this->check_in_at->diffInMinutes($this->check_out_at);
    }

    public function sourceLabel(): string
    {
        return match ($this->source) {
            'android', 'mobile' => 'Aplikasi Android',
            'web' => 'Web',
            'correction' => 'Koreksi disetujui',
            'manual' => 'Diinput HR',
            default => $this->source,
        };
    }
}
