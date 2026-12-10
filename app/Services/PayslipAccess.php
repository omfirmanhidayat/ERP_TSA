<?php

namespace App\Services;

use App\Models\Employee;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

class PayslipAccess
{
    public const MINUTES = 10;

    public function verify(Employee $employee, string $date): void
    {
        $key = 'payslip-unlock:'.$employee->id;
        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw ValidationException::withMessages(['birth_date' => 'Terlalu banyak percobaan. Coba lagi dalam '.ceil(RateLimiter::availableIn($key) / 60).' menit.']);
        }
        if (! $employee->birth_date) {
            throw ValidationException::withMessages(['birth_date' => 'Tanggal lahir Anda belum tercatat. Minta HR melengkapinya agar slip gaji bisa dibuka.']);
        }
        if ($employee->birth_date->toDateString() !== $date) {
            RateLimiter::hit($key, self::MINUTES * 60);
            throw ValidationException::withMessages(['birth_date' => 'Tanggal lahir tidak cocok.']);
        }

        RateLimiter::clear($key);
    }

    public function subject(Employee $employee): string
    {
        return hash_hmac('sha256', $employee->id.':'.$employee->user_id.':'.$employee->birth_date?->toDateString(), config('app.key'));
    }
}
