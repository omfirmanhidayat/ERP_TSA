<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;

/** BPJS or PPh 21 rates from a date on, until the next version of the same type starts. */
class PayrollRule extends Model
{
    public const TYPES = ['bpjs' => 'BPJS', 'pph21' => 'PPh 21'];

    /** Who the version applies to. */
    public const SCOPES = ['all' => 'Semua karyawan', 'probation' => 'Hanya karyawan yang sudah lulus probation', 'none' => 'Tidak dipakai dulu'];

    /** Who pays the PPh 21: the employee's share is deducted, the company's share is not. */
    public const TAX_BEARERS = ['employee' => '100% dipotong dari gaji karyawan', 'company' => '100% ditanggung perusahaan', 'shared' => '50% perusahaan, 50% karyawan'];

    /** Share of the PPh 21 deducted from the employee. */
    public const EMPLOYEE_TAX_SHARE = ['employee' => 1.0, 'company' => 0.0, 'shared' => 0.5];

    protected $fillable = ['code', 'name', 'rule_type', 'parameters', 'effective_from', 'source_reference', 'is_active'];

    protected function casts(): array
    {
        return ['parameters' => 'array', 'effective_from' => 'immutable_date', 'is_active' => 'boolean'];
    }

    public static function inForce(string $type, CarbonInterface $on): ?self
    {
        return self::where('rule_type', $type)->where('is_active', true)->whereDate('effective_from', '<=', $on->toDateString())
            ->orderByDesc('effective_from')->first();
    }

    /**
     * The saved values, with the defaults for settings that older versions did not have yet.
     *
     * @return array<string, mixed>
     */
    public function settings(): array
    {
        return $this->parameters + config("payroll.{$this->rule_type}");
    }

    /** The version applies to this employee in a period ending on the given day. */
    public function covers(Employee $employee, CarbonInterface $on): bool
    {
        return match ($this->settings()['scope']) {
            'none' => false,
            'probation' => $employee->passedProbation($on),
            default => true,
        };
    }

    /** First day a newer version applies, or null while this one is the latest. */
    public function supersededOn(): ?CarbonImmutable
    {
        return self::where('rule_type', $this->rule_type)->where('is_active', true)
            ->whereDate('effective_from', '>', $this->effective_from->toDateString())->orderBy('effective_from')->first()?->effective_from;
    }

    /** Approved or paid payroll was calculated with this version, so it can no longer change. */
    public function isUsed(): bool
    {
        $next = $this->supersededOn();

        return PayrollPeriod::whereIn('status', ['approved', 'paid'])->whereDate('ends_on', '>=', $this->effective_from->toDateString())
            ->when($next, fn ($query) => $query->whereDate('ends_on', '<', $next->toDateString()))->exists();
    }
}
