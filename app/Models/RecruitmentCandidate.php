<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An applicant accepted in the recruitment web app, waiting for HR to add them as an employee.
 */
class RecruitmentCandidate extends Model
{
    public const STATUSES = ['new' => 'Menunggu didata', 'hired' => 'Sudah jadi karyawan', 'dismissed' => 'Tidak dilanjutkan'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'birth_date' => 'date',
            'details' => 'array',
            'received_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Employee, $this> */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    /**
     * Values to start the new-employee form with.
     *
     * @return array<string, mixed>
     */
    public function employeeDefaults(): array
    {
        $phone = preg_replace('/\D+/', '', (string) $this->phone) ?: null;
        if ($phone !== null && str_starts_with($phone, '62')) {
            $phone = '0'.substr($phone, 2);
        }
        $gender = mb_strtolower((string) $this->gender);

        return array_filter([
            'full_name' => $this->full_name,
            'identity_number' => preg_replace('/\D+/', '', (string) $this->identity_number) ?: null,
            'birth_date' => $this->birth_date,
            'gender' => str_starts_with($gender, 'laki') ? 'male' : (str_starts_with($gender, 'perempuan') || str_starts_with($gender, 'wanita') ? 'female' : null),
            'phone' => $phone,
            'email' => $this->email ? mb_strtolower($this->email) : null,
            'address' => $this->address,
        ], fn (mixed $value): bool => $value !== null && $value !== '');
    }
}
