<?php

namespace App\Services;

use App\Models\Employee;
use App\Models\EmployeePayrollComponent;
use App\Models\WorkShift;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * How much an employee may borrow, and what the administration fee leaves them with.
 *
 * The cap is a share of the basic salary, either whole or in proportion to the paid days the
 * employee has had so far this month. Advances that are approved or waiting and not yet taken
 * from a payslip are subtracted from it.
 */
class CashAdvancePolicy
{
    public const BASES = [
        'prorated' => ['Prorata hari kerja', 'Gaji pokok dibagi hari kerja sebulan, dikali hari yang sudah dijalani bulan ini.'],
        'basic_salary' => ['Gaji pokok', 'Gaji pokok sebulan penuh, tanpa melihat hari yang sudah dijalani.'],
    ];

    /** Components that count as the basic salary: monthly for staff, per day for daily workers. */
    public const BASIC_CODES = ['BASIC_SALARY', 'DAILY_WAGE'];

    public const DEFAULT_TERMS = <<<'TEXT'
        1. Kasbon paling besar sesuai plafon yang tampil saat pengajuan.
        2. Biaya administrasi dipotong langsung dari nominal kasbon. Yang ditransfer adalah nominal dikurangi biaya administrasi.
        3. Seluruh nominal kasbon dipotong dari gaji bulan berjalan, kecuali perusahaan mengizinkan angsuran.
        4. Jika potongan melebihi separuh gaji, sisanya dipotong pada gaji berikutnya (PP 36/2021 Pasal 65).
        5. Jika hubungan kerja berakhir, sisa kasbon dipotong dari pembayaran terakhir atau wajib dilunasi sebelum hari terakhir bekerja.
        6. Kasbon yang sudah disetujui tidak bisa dibatalkan oleh karyawan.
        7. Dengan menandatangani, karyawan menyatakan data yang diisi benar dan menyetujui potongan gaji di atas.
        TEXT;

    public function __construct(private readonly PayrollPaidDaysCounter $days) {}

    /** The one row of settings, created with the defaults the first time it is asked for. */
    public function settings(): object
    {
        $row = DB::table('cash_advance_settings')->orderBy('id')->first();
        if ($row) {
            return $row;
        }
        DB::table('cash_advance_settings')->insert(['terms' => self::DEFAULT_TERMS, 'created_at' => now(), 'updated_at' => now()]);

        return DB::table('cash_advance_settings')->orderBy('id')->first();
    }

    /**
     * Everything the form shows before the employee types an amount.
     *
     * @return array{basis:string, basis_label:string, basic_salary:float, per_day:bool, paid_days:int, full_days:int, base:float, percent:float,
     *     outstanding:float, available:float, minimum:float, fee_percent:float, allow_installments:bool, max_installments:int, terms:string, month:string}
     */
    public function quote(Employee $employee, ?CarbonImmutable $today = null): array
    {
        $today ??= CarbonImmutable::today();
        $settings = $this->settings();
        [$salary, $perDay] = $this->basicSalary($employee, $today);
        $scheduled = $this->scheduledDates($employee, $today->startOfMonth(), $today->endOfMonth()->startOfDay());
        $full = min((int) config('payroll.full_pay_days'), count($scheduled));
        $paid = $this->days->count($employee, $today->startOfMonth(), $today, array_values(array_filter($scheduled, fn (string $date) => $date <= $today->toDateString())))['paid_days'];

        $monthly = $perDay ? $salary * $full : $salary;
        $base = match ($settings->limit_basis) {
            'basic_salary' => $monthly,
            default => $perDay ? $salary * $paid : ($full > 0 ? $salary * min(1, $paid / $full) : 0),
        };
        $outstanding = $this->outstanding($employee);
        $available = max(0, floor(($base * $settings->limit_percent / 100 - $outstanding) / 1000) * 1000);

        return [
            'basis' => $settings->limit_basis, 'basis_label' => self::BASES[$settings->limit_basis][0] ?? $settings->limit_basis,
            'basic_salary' => $salary, 'per_day' => $perDay, 'paid_days' => $paid, 'full_days' => $full, 'base' => round($base),
            'percent' => (float) $settings->limit_percent, 'outstanding' => $outstanding, 'available' => $available,
            'minimum' => (float) $settings->minimum_amount, 'fee_percent' => (float) $settings->admin_fee_percent,
            'allow_installments' => (bool) $settings->allow_installments, 'max_installments' => $settings->allow_installments ? max(1, (int) $settings->max_installments) : 1,
            'terms' => (string) $settings->terms, 'month' => $today->translatedFormat('F Y'),
        ];
    }

    /**
     * The fee taken off when the advance is paid out.
     *
     * @return array{0:float, 1:float} fee and the amount transferred
     */
    public function fee(float $amount, float $percent): array
    {
        $fee = round($amount * $percent / 100);

        return [$fee, $amount - $fee];
    }

    /** Advances approved or waiting that no payslip has taken yet. */
    public function outstanding(Employee $employee): float
    {
        $pending = (float) DB::table('cash_advance_requests')->where('employee_id', $employee->id)->where('status', 'pending')->sum('amount');
        $planned = (float) DB::table('cash_advance_repayments')->join('cash_advance_requests', 'cash_advance_requests.id', '=', 'cash_advance_repayments.cash_advance_request_id')
            ->where('employee_id', $employee->id)->where('cash_advance_requests.status', 'approved')->where('cash_advance_repayments.status', 'planned')
            ->sum('cash_advance_repayments.amount');

        return $pending + $planned;
    }

    /**
     * The basic salary in force today, and whether it is paid per day.
     *
     * @return array{0:float, 1:bool}
     */
    private function basicSalary(Employee $employee, CarbonImmutable $today): array
    {
        $row = (EmployeePayrollComponent::inForce([$employee->id], $today)[$employee->id] ?? collect())
            ->first(fn (EmployeePayrollComponent $row) => in_array($row->component->code, self::BASIC_CODES, true));

        return [(float) ($row?->amount ?? 0), $row?->component->calculation_type === 'daily'];
    }

    /** @return list<string> the shift's working days in the period, public holidays on them included because they are paid */
    private function scheduledDates(Employee $employee, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $shift = $employee->shift ?? WorkShift::fallback();
        $dates = [];
        for ($date = $from; $date->lte($to); $date = $date->addDay()) {
            if ($shift?->worksOn($date)) {
                $dates[] = $date->toDateString();
            }
        }

        return $dates;
    }
}
