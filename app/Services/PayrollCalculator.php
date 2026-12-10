<?php

namespace App\Services;

use App\Models\PayrollRule;
use InvalidArgumentException;

/**
 * Works out one employee's pay for one month from plain values: earnings, overtime,
 * BPJS, PPh 21 and other deductions. Reads nothing from the database.
 */
class PayrollCalculator
{
    public function __construct(private readonly IncomeTax $incomeTax) {}

    /**
     * @param array{
     *   components: list<array{code:string, label:string, type:string, calculation:string, amount:float, taxable:bool, fixed_wage:bool, component_id?:int}>,
     *   wo_bonus?: ?array{base_salary:?int, amount:int, detail:array},
     *   paid_days: int, attended_days: int, full_days: int,
     *   overtime?: list<array{date?:string, hours:float, day_type:string}>,
     *   cash_advances?: list<array{repayment_ids:list<int>, label:string, amount:float}>,
     *   bpjs: array<string, float|int>, pph21: array<string, float|int>,
     *   employment_type: string, tax_status: string, age?: ?int,
     *   has_health?: bool, has_employment?: bool, bpjs_applies?: bool, income_tax_applies?: bool, tax_bearer?: string,
     *   final_month?: bool, year_to_date?: array{gross:float, pension:float, withheld:float, months:int}
     * } $input
     * @return array{gross_amount:int, taxable_gross:int, pension_contribution:int, employee_deductions:int, employer_contributions:int, income_tax:int, employer_income_tax:int, net_amount:int, lines:list<array<string, mixed>>, snapshot:array<string, mixed>, repayment_ids:list<int>, advances:list<array{repayment_ids:list<int>, amount:int, taken:int}>}
     */
    public function calculate(array $input): array
    {
        $fullDays = $input['full_days'];
        if ($fullDays < 1) {
            throw new InvalidArgumentException('Tidak ada hari kerja pada periode ini. Periksa jam kerja karyawan.');
        }
        $paidDays = max(0, min($input['paid_days'], $fullDays));
        $attendedDays = max(0, min($input['attended_days'], $fullDays));

        $lines = [];
        $gross = $taxable = 0;
        $fixedWage = $totalWage = 0.0;
        $otherDeductions = [];
        $wo = $input['wo_bonus'] ?? null;
        $tierBase = $wo['base_salary'] ?? null;
        $components = $input['components'];
        if ($tierBase !== null && ! in_array('BASIC_SALARY', array_column($components, 'code'), true)) {
            array_unshift($components, ['code' => 'BASIC_SALARY', 'label' => 'Gaji Pokok', 'type' => 'earning',
                'amount' => $tierBase, 'calculation' => 'fixed', 'taxable' => true, 'fixed_wage' => true]);
        }
        foreach ($components as $component) {
            $usesTier = $tierBase !== null && $component['code'] === 'BASIC_SALARY';
            $daily = $component['calculation'] === 'daily';
            $monthly = $usesTier ? $tierBase : $component['amount'] * ($daily ? $fullDays : 1);
            $days = $usesTier ? $fullDays : ($daily && ! $component['fixed_wage'] ? $attendedDays : $paidDays);
            $amount = (int) round($monthly * $days / $fullDays);
            $line = $this->line($component['code'], $component['label'], $component['type'], $amount, [
                'rate' => $usesTier ? $tierBase : $component['amount'], 'per' => $daily && ! $usesTier ? 'day' : 'month', 'days' => $days, 'full_days' => $fullDays,
            ] + ($usesTier ? [
                'wo_tier' => $wo['detail']['tier'], 'wo_team' => $wo['detail']['team'] ?? null, 'wo_project' => $wo['detail']['project'] ?? null,
            ] : []), $component['component_id'] ?? null);
            if ($component['type'] === 'deduction') {
                $otherDeductions[] = $line;

                continue;
            }
            $lines[] = $line;
            $gross += $amount;
            $taxable += $component['taxable'] ? $amount : 0;
            $fixedWage += $component['fixed_wage'] ? $monthly : 0;
            $totalWage += $monthly;
        }

        $overtime = $this->overtime($input['overtime'] ?? [], max($fixedWage, $totalWage * 0.75));
        if ($overtime) {
            $lines[] = $overtime;
            $gross += $overtime['amount'];
            $taxable += $overtime['amount'];
        }

        if (($wo['amount'] ?? 0) > 0 || ($tierBase !== null && ($wo['detail']['bonus_mode'] ?? 'tier') !== 'none')) {
            $lines[] = $this->line('WO_BONUS', 'Bonus WO', 'earning', $wo['amount'], $wo['detail']);
            $gross += $wo['amount'];
            $taxable += $wo['amount'];
        }

        $contributions = ($paidDays > 0 || $tierBase > 0) && ($input['bpjs_applies'] ?? true) ? $this->bpjs($fixedWage, $input) : [];
        $employee = array_values(array_filter($contributions, fn (array $line) => $line['component_type'] === 'deduction'));
        $employer = array_values(array_filter($contributions, fn (array $line) => $line['component_type'] === 'employer'));
        $taxable += array_sum(array_map(fn (array $line) => in_array($line['code'], ['BPJS_HEALTH_EMPLOYER', 'JKK_EMPLOYER', 'JKM_EMPLOYER'], true) ? $line['amount'] : 0, $employer));
        $pension = array_sum(array_map(fn (array $line) => in_array($line['code'], ['JHT_EMPLOYEE', 'JP_EMPLOYEE'], true) ? $line['amount'] : 0, $employee));

        $tax = ($input['income_tax_applies'] ?? true)
            ? $this->incomeTaxLine($input, $taxable, $pension)
            : $this->line('PPH21', 'PPh 21', 'deduction', 0, ['method' => 'none']);
        [$employeeTax, $companyTax] = $this->splitTax($tax, $input['tax_bearer'] ?? 'employee');
        $deductions = [...$employee, ...($employeeTax['amount'] !== 0 ? [$employeeTax] : []), ...$otherDeductions];
        $companyCosts = [...$employer, ...($companyTax['amount'] !== 0 ? [$companyTax] : [])];
        $deducted = array_sum(array_column($deductions, 'amount'));

        $limit = $gross * config('payroll.max_deduction_share');
        $repaymentIds = [];
        $postponed = [];
        $partial = [];
        $advances = [];
        foreach ($input['cash_advances'] ?? [] as $advance) {
            $amount = (int) round($advance['amount']);
            $taken = $deducted + $amount <= $limit ? $amount : (int) max(0, floor(($limit - $deducted) / 1000) * 1000);
            if ($taken <= 0) {
                $postponed[] = $advance['label'];

                continue;
            }
            $deductions[] = $this->line('CASH_ADVANCE', $advance['label'].($taken < $amount ? ' (sebagian)' : ''), 'deduction', $taken, ['total' => $amount]);
            $deducted += $taken;
            $advances[] = ['repayment_ids' => $advance['repayment_ids'], 'amount' => $amount, 'taken' => $taken];
            if ($taken < $amount) {
                $partial[] = ['label' => $advance['label'], 'taken' => $taken, 'left' => $amount - $taken];
            } else {
                array_push($repaymentIds, ...$advance['repayment_ids']);
            }
        }

        return [
            'gross_amount' => $gross,
            'taxable_gross' => $taxable,
            'pension_contribution' => $pension,
            'employee_deductions' => $deducted,
            'employer_contributions' => array_sum(array_column($employer, 'amount')),
            'income_tax' => $employeeTax['amount'],
            'employer_income_tax' => $companyTax['amount'],
            'net_amount' => $gross - $deducted,
            'lines' => [...$lines, ...$deductions, ...$companyCosts],
            'snapshot' => [
                'paid_days' => $paidDays, 'attended_days' => $attendedDays, 'full_days' => $fullDays,
                'fixed_wage' => $fixedWage, 'tax_status' => $input['tax_status'], 'tax' => $tax['calculation_detail'] + ['total' => $tax['amount']],
                'tax_bearer' => $input['tax_bearer'] ?? 'employee', 'bpjs_applies' => $input['bpjs_applies'] ?? true, 'income_tax_applies' => $input['income_tax_applies'] ?? true,
                'postponed_advances' => $postponed, 'partial_advances' => $partial,
            ],
            'repayment_ids' => $repaymentIds,
            'advances' => $advances,
        ];
    }

    /**
     * PP 35/2021: one hour is 1/173 of the fixed monthly wage, or of 75% of the total wage if that is more.
     *
     * @param  list<array{hours:float, day_type:string}>  $entries
     * @return ?array<string, mixed>
     */
    private function overtime(array $entries, float $monthlyWage): ?array
    {
        $hours = $multiplier = 0.0;
        foreach ($entries as $entry) {
            $hours += $entry['hours'];
            $multiplier += $this->overtimeMultiplier($entry['hours'], $entry['day_type']);
        }
        if ($hours <= 0) {
            return null;
        }

        return $this->line('OVERTIME', 'Upah lembur', 'earning', (int) round($monthlyWage / 173 * $multiplier), [
            'hours' => $hours, 'multiplier' => round($multiplier, 2), 'hourly_wage' => round($monthlyWage / 173),
        ]);
    }

    private function overtimeMultiplier(float $hours, string $dayType): float
    {
        [$limit, $bands] = match ($dayType) {
            'weekday' => [4, [[1, 1.5], [4, 2]]],
            'rest_day_6_day', 'public_holiday_6_day' => [11, [[7, 2], [8, 3], [11, 4]]],
            'rest_day_5_day' => [12, [[8, 2], [9, 3], [12, 4]]],
            'shortest_workday_public_holiday' => [9, [[5, 2], [6, 3], [9, 4]]],
            default => throw new InvalidArgumentException('Jenis hari lembur tidak dikenal.'),
        };
        if ($hours > $limit) {
            throw new InvalidArgumentException("Lembur {$hours} jam melewati batas {$limit} jam untuk jenis hari ini.");
        }
        $total = $floor = 0.0;
        foreach ($bands as [$until, $times]) {
            $total += max(0, min($hours, $until) - $floor) * $times;
            $floor = $until;
        }

        return $total;
    }

    /**
     * Contributions on the full monthly fixed wage, not on prorated pay. Interns are only
     * covered for work accident and death.
     *
     * @param  array<string, mixed>  $input
     * @return list<array<string, mixed>>
     */
    private function bpjs(float $wage, array $input): array
    {
        $rates = $input['bpjs'];
        $intern = $input['employment_type'] === 'intern';
        $health = ! $intern && ($input['has_health'] ?? true);
        $employment = $input['has_employment'] ?? true;
        $pension = $employment && ! $intern && ($input['age'] ?? 0) < $rates['jp_max_age'];
        $healthWage = min(max($wage, (float) ($rates['health_floor'] ?? 0)), $rates['health_cap']);
        $pensionWage = min($wage, $rates['jp_cap']);

        $lines = [];
        foreach ([
            [$health, 'BPJS_HEALTH_EMPLOYEE', 'BPJS Kesehatan', 'deduction', $healthWage, $rates['health_employee']],
            [$employment && ! $intern, 'JHT_EMPLOYEE', 'Jaminan Hari Tua (JHT)', 'deduction', $wage, $rates['jht_employee']],
            [$pension, 'JP_EMPLOYEE', 'Jaminan Pensiun (JP)', 'deduction', $pensionWage, $rates['jp_employee']],
            [$health, 'BPJS_HEALTH_EMPLOYER', 'BPJS Kesehatan', 'employer', $healthWage, $rates['health_employer']],
            [$employment && ! $intern, 'JHT_EMPLOYER', 'Jaminan Hari Tua (JHT)', 'employer', $wage, $rates['jht_employer']],
            [$pension, 'JP_EMPLOYER', 'Jaminan Pensiun (JP)', 'employer', $pensionWage, $rates['jp_employer']],
            [$employment, 'JKK_EMPLOYER', 'Jaminan Kecelakaan Kerja (JKK)', 'employer', $wage, $rates['jkk_employer']],
            [$employment, 'JKM_EMPLOYER', 'Jaminan Kematian (JKM)', 'employer', $wage, $rates['jkm_employer']],
        ] as [$applies, $code, $label, $type, $basis, $rate]) {
            $amount = (int) round($basis * $rate / 100);
            if ($applies && $amount > 0) {
                $lines[] = $this->line($code, $label, $type, $amount, ['basis' => $basis, 'rate' => $rate]);
            }
        }

        return $lines;
    }

    /**
     * Interns: Article 17 on gross. Casual workers: the monthly rate in every month. Permanent and contract
     * staff: the monthly rate, then the yearly calculation in December or in their last month.
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    private function incomeTaxLine(array $input, int $taxable, int $pension): array
    {
        if ($input['employment_type'] === 'intern') {
            return $this->line('PPH21', 'PPh 21', 'deduction', $this->incomeTax->article17($taxable), ['method' => 'article_17', 'gross' => $taxable]);
        }
        if (! ($input['final_month'] ?? false) || $input['employment_type'] === 'daily') {
            return $this->line('PPH21', 'PPh 21', 'deduction', $this->incomeTax->monthly($input['tax_status'], $taxable), [
                'method' => 'ter', 'gross' => $taxable, 'category' => $this->incomeTax->category($input['tax_status']),
                'rate' => $this->incomeTax->terRate($input['tax_status'], $taxable),
            ]);
        }

        $past = $input['year_to_date'] ?? ['gross' => 0, 'pension' => 0, 'withheld' => 0, 'months' => 0];
        $year = $this->incomeTax->yearly($input['tax_status'], $past['gross'] + $taxable, $past['pension'] + $pension, $past['months'] + 1, $input['pph21']);
        $due = $year['tax'] - (int) round($past['withheld']);

        return $this->line('PPH21', $due < 0 ? 'PPh 21 lebih potong, dikembalikan' : 'PPh 21', 'deduction', $due, ['method' => 'yearly', 'withheld' => $past['withheld']] + $year);
    }

    /**
     * The employee's share stays a deduction. The company's share is a cost of the company and is not deducted.
     *
     * @param  array<string, mixed>  $tax
     * @return array{0:array<string, mixed>, 1:array<string, mixed>}
     */
    private function splitTax(array $tax, string $bearer): array
    {
        $share = PayrollRule::EMPLOYEE_TAX_SHARE[$bearer] ?? throw new InvalidArgumentException('Penanggung PPh 21 tidak dikenal.');
        $employeeAmount = (int) round($tax['amount'] * $share);
        $detail = $tax['calculation_detail'] + ['bearer' => $bearer, 'total' => $tax['amount']];
        $companyLabel = $tax['amount'] < 0 ? 'PPh 21 lebih potong, bagian perusahaan' : 'PPh 21 ditanggung perusahaan'.($bearer === 'shared' ? ' (50%)' : '');

        return [
            ['amount' => $employeeAmount, 'calculation_detail' => $detail, 'label' => $tax['label'].($bearer === 'shared' ? ', bagian karyawan' : '')] + $tax,
            $this->line('PPH21_EMPLOYER', $companyLabel, 'employer', $tax['amount'] - $employeeAmount, $detail),
        ];
    }

    /**
     * @param  array<string, mixed>  $detail
     * @return array{code:string, label:string, component_type:string, amount:int, calculation_detail:array<string, mixed>, payroll_component_id:?int}
     */
    private function line(string $code, string $label, string $type, int $amount, array $detail = [], ?int $componentId = null): array
    {
        return ['code' => $code, 'label' => $label, 'component_type' => $type, 'amount' => $amount, 'calculation_detail' => $detail, 'payroll_component_id' => $componentId];
    }
}
