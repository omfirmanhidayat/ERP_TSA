<?php

namespace Tests\Feature;

use App\Services\IncomeTax;
use App\Services\PayrollCalculator;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PayrollCalculatorTest extends TestCase
{
    /** @return array<string, array{string, int, float}> */
    public static function terBoundaries(): array
    {
        return [
            'A, batas tanpa pajak' => ['TK/0', 5_400_000, 0.0],
            'A, satu rupiah di atasnya' => ['K/0', 5_400_001, 0.25],
            'A, tengah' => ['TK/1', 10_000_000, 2.0],
            'A, tertinggi' => ['TK/0', 1_400_000_001, 34.0],
            'B, batas tanpa pajak' => ['K/1', 6_200_000, 0.0],
            'B, tengah' => ['TK/3', 10_000_000, 1.5],
            'C, batas tanpa pajak' => ['K/3', 6_600_000, 0.0],
            'C, tengah' => ['K/3', 10_000_000, 1.5],
        ];
    }

    #[DataProvider('terBoundaries')]
    public function test_monthly_rate_follows_the_official_table(string $status, int $gross, float $rate): void
    {
        $this->assertSame($rate, app(IncomeTax::class)->terRate($status, $gross));
    }

    public function test_article_17_is_progressive(): void
    {
        $tax = app(IncomeTax::class);
        $this->assertSame([3_000_000, 31_500_000, 94_000_000], [$tax->article17(60_000_000), $tax->article17(250_000_000), $tax->article17(500_000_000)]);
        $this->assertSame(0, $tax->article17(0));
    }

    public function test_full_month_with_bpjs_and_monthly_tax(): void
    {
        $result = $this->calculate();

        $this->assertSame(10_000_000, $result['gross_amount']);
        $this->assertSame(['BPJS_HEALTH_EMPLOYEE' => 100_000, 'JHT_EMPLOYEE' => 200_000, 'JP_EMPLOYEE' => 100_000, 'PPH21' => 262_975], $this->amounts($result, 'deduction'));
        $this->assertSame(['BPJS_HEALTH_EMPLOYER' => 400_000, 'JHT_EMPLOYER' => 370_000, 'JP_EMPLOYER' => 200_000, 'JKK_EMPLOYER' => 89_000, 'JKM_EMPLOYER' => 30_000], $this->amounts($result, 'employer'));
        $this->assertSame(10_519_000, $result['taxable_gross'], 'Iuran kesehatan, JKK, dan JKM dari perusahaan ikut kena pajak; JHT dan JP tidak');
        $this->assertSame(10_000_000 - 400_000 - $result['income_tax'], $result['net_amount']);
    }

    public function test_contributions_respect_caps_floor_and_full_wage(): void
    {
        $high = $this->amounts($this->calculate(['components' => [$this->wage(30_000_000)]]), 'deduction');
        $this->assertSame([120_000, 600_000, 110_863], [$high['BPJS_HEALTH_EMPLOYEE'], $high['JHT_EMPLOYEE'], $high['JP_EMPLOYEE']]);

        $low = $this->amounts($this->calculate(['components' => [$this->wage(4_000_000)]]), 'deduction');
        $this->assertSame([57_299, 80_000], [$low['BPJS_HEALTH_EMPLOYEE'], $low['JHT_EMPLOYEE']]);

        $half = $this->calculate(['paid_days' => 10]);
        $this->assertSame(4_000_000, $half['gross_amount']);
        $this->assertSame(200_000, $this->amounts($half, 'deduction')['JHT_EMPLOYEE'], 'Iuran tetap dari upah sebulan penuh');

        $this->assertArrayNotHasKey('JP_EMPLOYEE', $this->amounts($this->calculate(['age' => 59]), 'deduction'));
        $this->assertSame(['PPH21'], array_keys($this->amounts($this->calculate(['employment_type' => 'intern']), 'deduction')));
    }

    public function test_december_settles_the_tax_of_the_year(): void
    {
        $result = $this->calculate(['final_month' => true, 'year_to_date' => ['gross' => 115_709_000, 'pension' => 3_300_000, 'withheld' => 2_700_000, 'months' => 11]]);
        $tax = $result['snapshot']['tax'];

        $this->assertSame(126_228_000.0, $tax['gross']);
        $this->assertSame([6_000_000.0, 3_600_000.0, 62_628_000.0], [$tax['job_expense'], $tax['pension'], $tax['taxable']]);
        $this->assertSame(3_394_200, $tax['tax']);
        $this->assertSame(694_200, $result['income_tax']);

        $refund = $this->calculate(['final_month' => true, 'year_to_date' => ['gross' => 115_709_000, 'pension' => 3_300_000, 'withheld' => 4_000_000, 'months' => 11]]);
        $this->assertSame(-605_800, $refund['income_tax']);
        $this->assertSame(10_000_000 - 400_000 + 605_800, $refund['net_amount']);

        $daily = $this->calculate(['final_month' => true, 'employment_type' => 'daily']);
        $this->assertSame('ter', $daily['snapshot']['tax']['method']);
    }

    public function test_overtime_and_daily_allowance(): void
    {
        $result = $this->calculate([
            'components' => [$this->wage(8_650_000), ['code' => 'MEAL', 'label' => 'Makan', 'type' => 'earning', 'calculation' => 'daily', 'amount' => 40_000, 'taxable' => true, 'fixed_wage' => false]],
            'attended_days' => 20, 'overtime' => [['hours' => 3, 'day_type' => 'weekday'], ['hours' => 8, 'day_type' => 'rest_day_6_day']],
        ]);
        $earnings = $this->amounts($result, 'earning');

        $this->assertSame(800_000, $earnings['MEAL']);
        $this->assertSame((int) round(50_000 * (5.5 + 17)), $earnings['OVERTIME']);

        $this->expectException(InvalidArgumentException::class);
        $this->calculate(['overtime' => [['hours' => 5, 'day_type' => 'weekday']]]);
    }

    public function test_cash_advance_is_taken_up_to_half_the_wage_and_the_rest_waits(): void
    {
        $advance = fn (int $amount) => ['cash_advances' => [['repayment_ids' => [7, 8], 'label' => 'Kasbon KSB-1', 'amount' => $amount]]];

        $whole = $this->calculate($advance(4_000_000));
        $this->assertSame([7, 8], $whole['repayment_ids']);
        $this->assertSame([['repayment_ids' => [7, 8], 'amount' => 4_000_000, 'taken' => 4_000_000]], $whole['advances']);

        $partial = $this->calculate($advance(4_500_000));
        $this->assertSame([], $partial['repayment_ids']);
        $taken = $partial['advances'][0]['taken'];
        $this->assertGreaterThan(0, $taken);
        $this->assertLessThan(4_500_000, $taken);
        $this->assertLessThanOrEqual($partial['gross_amount'] * 0.5, $partial['employee_deductions']);
        $this->assertSame(4_500_000 - $taken, $partial['snapshot']['partial_advances'][0]['left']);
    }

    public function test_bpjs_and_income_tax_can_be_left_out(): void
    {
        $withoutBpjs = $this->calculate(['bpjs_applies' => false]);
        $this->assertSame(['PPH21'], array_keys($this->amounts($withoutBpjs, 'deduction')));
        $this->assertSame([], $this->amounts($withoutBpjs, 'employer'));
        $this->assertSame([10_000_000, 0, 0], [$withoutBpjs['taxable_gross'], $withoutBpjs['employer_contributions'], $withoutBpjs['pension_contribution']]);

        $withoutTax = $this->calculate(['income_tax_applies' => false]);
        $this->assertArrayNotHasKey('PPH21', $this->amounts($withoutTax, 'deduction'));
        $this->assertSame([0, 0], [$withoutTax['income_tax'], $withoutTax['employer_income_tax']]);
        $this->assertSame(10_000_000 - 400_000, $withoutTax['net_amount']);

        $neither = $this->calculate(['bpjs_applies' => false, 'income_tax_applies' => false]);
        $this->assertSame(10_000_000, $neither['net_amount']);
    }

    public function test_income_tax_can_be_borne_by_the_company_in_full_or_in_half(): void
    {
        $employee = $this->calculate();
        $this->assertSame([262_975, 0], [$employee['income_tax'], $employee['employer_income_tax']]);

        $company = $this->calculate(['tax_bearer' => 'company']);
        $this->assertArrayNotHasKey('PPH21', $this->amounts($company, 'deduction'));
        $this->assertSame(262_975, $this->amounts($company, 'employer')['PPH21_EMPLOYER']);
        $this->assertSame([0, 262_975], [$company['income_tax'], $company['employer_income_tax']]);
        $this->assertSame(10_000_000 - 400_000, $company['net_amount']);
        $this->assertSame($employee['employer_contributions'], $company['employer_contributions'], 'Iuran BPJS perusahaan tidak bercampur dengan pajak');

        $shared = $this->calculate(['tax_bearer' => 'shared']);
        $this->assertSame([131_488, 131_487], [$shared['income_tax'], $shared['employer_income_tax']]);
        $this->assertSame(10_000_000 - 400_000 - 131_488, $shared['net_amount']);
        $this->assertSame(262_975, $shared['snapshot']['tax']['total']);

        $refund = $this->calculate(['tax_bearer' => 'shared', 'final_month' => true, 'year_to_date' => ['gross' => 115_709_000, 'pension' => 3_300_000, 'withheld' => 4_000_000, 'months' => 11]]);
        $this->assertSame(-605_800, $refund['income_tax'] + $refund['employer_income_tax'], 'Lebih potong dibagi dengan cara yang sama');
    }

    /**
     * @param  array<string, mixed>  $changes
     * @return array<string, mixed>
     */
    private function calculate(array $changes = []): array
    {
        return app(PayrollCalculator::class)->calculate([...[
            'components' => [$this->wage(10_000_000)], 'paid_days' => 25, 'attended_days' => 25, 'full_days' => 25,
            'bpjs' => ['jkk_employer' => 0.89, 'health_floor' => 5_729_876] + config('payroll.bpjs'), 'pph21' => config('payroll.pph21'),
            'employment_type' => 'permanent', 'tax_status' => 'TK/0', 'age' => 30,
        ], ...$changes]);
    }

    /** @return array<string, mixed> */
    private function wage(int $amount): array
    {
        return ['code' => 'BASIC', 'label' => 'Gaji pokok', 'type' => 'earning', 'calculation' => 'fixed', 'amount' => $amount, 'taxable' => true, 'fixed_wage' => true];
    }

    /**
     * @param  array<string, mixed>  $result
     * @return array<string, int>
     */
    private function amounts(array $result, string $type): array
    {
        return collect($result['lines'])->where('component_type', $type)->pluck('amount', 'code')->all();
    }
}
