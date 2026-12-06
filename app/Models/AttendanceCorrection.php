<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AttendanceCorrection extends Model
{
    public const STATUSES = ['pending' => 'Menunggu', 'approved' => 'Disetujui', 'rejected' => 'Ditolak'];

    protected $fillable = [
        'employee_id', 'work_date', 'check_in_time', 'check_out_time', 'reason',
        'status', 'reviewed_by', 'reviewed_at', 'review_note',
    ];

    protected function casts(): array
    {
        return ['work_date' => 'immutable_date', 'reviewed_at' => 'immutable_datetime'];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class)->withTrashed();
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    /** Corrections this user may decide on; never their own. */
    public function scopeReviewableBy(Builder $query, User $user): void
    {
        $query->where('employee_id', '!=', $user->employee?->id ?? 0);
        if (! $user->can('hris.attendance.manage')) {
            $query->whereIn('employee_id', $user->can('hris.team.view') ? ($user->employee?->teamIds() ?? []) : []);
        }
    }
}
