<?php

namespace App\Services;

use InvalidArgumentException;

/**
 * PPh 21 under PP 58/2023 and PMK 168/2023: the monthly effective rate (TER) on gross income,
 * and the yearly calculation with Article 17 rates used in the last tax month.
 */
class IncomeTax
{
    /** Monthly effective rate in percent for a tax status and a month's gross income. */
    public function terRate(string $taxStatus, float $gross): float
    {
        return $this->lookup(config('payroll.ter.'.$this->category($taxStatus)), $gross);
    }

    public function category(string $taxStatus): string
    {
        return config('payroll.ter_categories')[$taxStatus]
            ?? throw new InvalidArgumentException("Status pajak {$taxStatus} tidak dikenal.");
    }

    public function monthly(string $taxStatus, float $gross): int
    {
        return (int) round($gross * $this->terRate($taxStatus, $gross) / 100);
    }

    /** Progressive tax on taxable income. */
    public function article17(float $taxableIncome): int
    {
        $tax = 0.0;
        $floor = 0.0;
        foreach (config('payroll.article_17') as [$limit, $rate]) {
            $tax += max(0, min($taxableIncome, $limit ?? INF) - $floor) * $rate / 100;
            if ($limit === null || $taxableIncome <= $limit) {
                break;
            }
            $floor = $limit;
        }

        return (int) round($tax);
    }

    /** @param array<string, float|int> $rule PTKP amounts of the rule in force */
    public function ptkp(string $taxStatus, array $rule): float
    {
        $this->category($taxStatus);
        [$marital, $dependents] = explode('/', $taxStatus);

        return $rule['ptkp_self'] + ($marital === 'K' ? $rule['ptkp_married'] : 0) + (int) $dependents * $rule['ptkp_dependent'];
    }

    /**
     * Tax over the months worked in the year. Income is not annualised for residents who
     * join or leave during the year.
     *
     * @param  array<string, float|int>  $rule
     * @return array{gross:float, job_expense:float, pension:float, net:float, ptkp:float, taxable:float, tax:int, months:int}
     */
    public function yearly(string $taxStatus, float $gross, float $pension, int $months, array $rule): array
    {
        $jobExpense = round(min($gross * $rule['job_expense_rate'] / 100, $rule['job_expense_cap'] * $months));
        $net = $gross - $jobExpense - $pension;
        $ptkp = $this->ptkp($taxStatus, $rule);
        $taxable = floor(max(0, $net - $ptkp) / 1000) * 1000;

        return ['gross' => $gross, 'job_expense' => $jobExpense, 'pension' => $pension, 'net' => $net, 'ptkp' => $ptkp,
            'taxable' => $taxable, 'tax' => $this->article17($taxable), 'months' => $months];
    }

    /** @param list<array{0:?int, 1:float|int}> $table */
    private function lookup(array $table, float $amount): float
    {
        foreach ($table as [$limit, $rate]) {
            if ($limit === null || $amount <= $limit) {
                return (float) $rate;
            }
        }

        return 0.0;
    }
}
