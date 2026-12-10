<?php

namespace App\Services;

use App\Models\Employee;
use App\Models\PayrollPeriod;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PayrollWorkOrderBonuses
{
    public const DEFAULT_VENDOR_RATE = 100_000;

    public const MAX_TIERS = 100;

    public const DEFAULT_TIERS = [
        ['min' => 0, 'base' => 1_000_000, 'fee' => 40_000],
        ['min' => 70, 'base' => 1_000_000, 'fee' => 45_000],
        ['min' => 90, 'base' => 3_000_000, 'fee' => 7_500],
    ];

    public static function calculate(int $woCount, int $vendorRate, int $headcount, array $tiers): array
    {
        $tierIndex = 0;
        foreach ($tiers as $index => $tier) {
            if ($woCount >= $tier['min']) {
                $tierIndex = $index;
            }
        }
        $rule = $tiers[$tierIndex];
        $revenue = $woCount * $vendorRate;
        $base = $rule['base'] * $headcount;
        $fee = $woCount * $rule['fee'];
        $cost = $base + $fee;
        $margin = $revenue - $cost;
        $recipientCount = max(1, $headcount);

        return [
            'tier' => $tierIndex + 1, 'wo_count' => $woCount, 'vendor_rate' => $vendorRate, 'headcount' => $headcount, 'rule' => $rule,
            'revenue' => $revenue, 'base_team' => $base, 'fee_team' => $fee, 'cost_team' => $cost, 'margin' => $margin,
            'margin_percent' => $revenue > 0 ? $margin / $revenue * 100 : 0,
            'fee_each' => intdiv($fee, $recipientCount), 'remainder' => $fee % $recipientCount,
        ];
    }

    public function teams(PayrollPeriod $period): Collection
    {
        $teams = $this->teamRows($period)->orderBy('name')->get();
        $members = DB::table('payroll_work_order_team_members as m')->join('employees', 'employees.id', '=', 'm.employee_id')
            ->whereIn('m.payroll_work_order_team_id', $teams->pluck('id'))
            ->orderBy('m.employee_id')->get(['m.payroll_work_order_team_id', 'm.employee_id', 'employees.full_name'])->groupBy('payroll_work_order_team_id');

        return $teams->each(function (object $team) use ($members) {
            $team->members = $members->get($team->id, collect());
            $team->tiers = json_decode($team->tiers, true, flags: JSON_THROW_ON_ERROR);
            $team->numbers = self::calculate($team->wo_count, $team->vendor_rate, $team->members->count(), $team->tiers);
        });
    }

    public function teamRows(PayrollPeriod $period): Builder
    {
        return DB::table('payroll_work_order_teams')->where('payroll_period_id', $period->id);
    }

    public function legacyRows(PayrollPeriod $period): Builder
    {
        return DB::table('payroll_work_order_bonuses')->where('payroll_period_id', $period->id);
    }

    public function entryRows(PayrollPeriod $period): Builder
    {
        return DB::table('payroll_work_order_entries')->where('payroll_period_id', $period->id);
    }

    public function entries(PayrollPeriod $period): Collection
    {
        return $this->entryRows($period)->join('employees', 'employees.id', '=', 'payroll_work_order_entries.employee_id')
            ->orderBy('employees.full_name')
            ->get(['payroll_work_order_entries.*', 'employees.full_name', 'employees.employee_number'])
            ->each(function (object $entry) {
                $entry->tiers = json_decode($entry->tiers, true, flags: JSON_THROW_ON_ERROR);
                $entry->numbers = self::calculateEmployee((array) $entry);
            });
    }

    public function projectRows(PayrollPeriod $period): Builder
    {
        return DB::table('payroll_project_wo_entries')->where('payroll_period_id', $period->id);
    }

    public function projectEntries(PayrollPeriod $period, ?int $projectId = null): Collection
    {
        return $this->projectRows($period)
            ->join('projects', 'projects.id', '=', 'payroll_project_wo_entries.project_id')
            ->join('employees', 'employees.id', '=', 'payroll_project_wo_entries.employee_id')
            ->when($projectId !== null, fn (Builder $query) => $query->where('payroll_project_wo_entries.project_id', $projectId))
            ->orderBy('projects.code')
            ->get(['payroll_project_wo_entries.*', 'employees.full_name', 'projects.name as project_name'])
            ->each(function (object $entry) {
                $entry->rules = json_decode($entry->rules, true, flags: JSON_THROW_ON_ERROR);
                $entry->numbers = self::calculateEmployee($entry->rules + ['wo_count' => $entry->wo_count]);
            });
    }

    public function legacyRecipientIds(PayrollPeriod $period, array $employeeIds): Collection
    {
        $teamMembers = DB::table('payroll_work_order_team_members as m')->join('payroll_work_order_teams as t', 't.id', '=', 'm.payroll_work_order_team_id')
            ->where('t.payroll_period_id', $period->id)->whereIn('m.employee_id', $employeeIds)->pluck('m.employee_id');

        return $teamMembers->merge($this->legacyRows($period)->whereIn('employee_id', $employeeIds)->pluck('employee_id'));
    }

    public static function calculateEmployee(array $entry): array
    {
        $tierIndex = null;
        foreach ($entry['tiers'] as $index => $tier) {
            if ($entry['wo_count'] >= $tier['min']) {
                $tierIndex = $index;
            }
        }
        $rule = $entry['tiers'][$tierIndex] ?? [];
        $base = $entry['use_tier_base'] ? $rule['base'] : null;
        $fee = match ($entry['bonus_mode']) {
            'tier' => $rule['fee'],
            'flat' => $entry['flat_fee'],
            default => null,
        };
        $bonus = $entry['wo_count'] * ($fee ?? 0);
        $revenue = $entry['vendor_rate'] === null ? null : $entry['wo_count'] * $entry['vendor_rate'];
        $margin = $revenue !== null && $base !== null ? $revenue - $base - $bonus : null;

        return [
            'wo_count' => $entry['wo_count'], 'tier' => $tierIndex === null ? null : $tierIndex + 1,
            'base_salary' => $base, 'fee_per_wo' => $fee, 'amount' => $bonus,
            'revenue' => $revenue, 'margin' => $margin,
        ];
    }

    public function employeeForPeriod(PayrollPeriod $period, int $employeeId): Employee
    {
        return Employee::employedDuring($period->starts_on, $period->ends_on)->find($employeeId)
            ?? throw ValidationException::withMessages(['employee_id' => 'Pilih karyawan yang bekerja pada periode gaji ini.']);
    }

    public function save(PayrollPeriod $period, array $data, int $actor, ?int $id = null): void
    {
        try {
            DB::transaction(function () use ($period, $data, $actor, $id) {
                $locked = $period->lockForBonusEdit();
                $employee = $this->employeeForPeriod($locked, $data['employee_id']);
                if ($this->legacyRecipientIds($locked, [$employee->id])->isNotEmpty() || $this->projectRows($locked)->where('employee_id', $employee->id)->exists()) {
                    throw ValidationException::withMessages(['employee_id' => 'Karyawan ini masih memiliki catatan Bonus WO lain pada periode ini.']);
                }
                $values = array_replace($data, [
                    'tiers' => json_encode($data['tiers'], JSON_THROW_ON_ERROR),
                    'recorded_by' => $actor, 'updated_at' => now(),
                ]);
                $rows = $this->entryRows($locked);
                if ($id === null) {
                    $rows->insert($values + ['payroll_period_id' => $locked->id, 'created_at' => now()]);
                } else {
                    $entry = $rows->where('id', $id);
                    abort_unless((clone $entry)->exists(), 404);
                    $entry->update($values);
                }

                $locked->invalidateCalculation();
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['employee_id' => 'Karyawan ini sudah dicatat. Ubah catatan yang ada untuk periode gaji ini.']);
        }
    }

    public function payments(PayrollPeriod $period): Collection
    {
        $payments = $this->legacyRows($period)->join('employees', 'employees.id', '=', 'payroll_work_order_bonuses.employee_id')
            ->orderBy('payroll_work_order_bonuses.id')->get(['employee_id', 'reference', 'amount', 'employees.full_name'])
            ->groupBy('employee_id')->map(fn (Collection $rows) => (object) [
                'full_name' => $rows->first()->full_name,
                'amount' => (int) $rows->sum('amount'),
                'base_salary' => null,
                'detail' => ['work_orders' => $rows->map(fn (object $row) => ['reference' => $row->reference, 'amount' => (int) $row->amount])->all()],
            ]);

        foreach ($this->teams($period) as $team) {
            $numbers = $team->numbers;
            foreach ($team->members->values() as $index => $member) {
                $payments->put($member->employee_id, (object) [
                    'full_name' => $member->full_name,
                    'amount' => $numbers['fee_each'] + (int) ($index < $numbers['remainder']),
                    'base_salary' => $numbers['rule']['base'],
                    'detail' => [
                        'team' => $team->name, 'tier' => $numbers['tier'], 'wo_count' => $team->wo_count,
                        'headcount' => $numbers['headcount'], 'fee_per_wo' => $numbers['rule']['fee'], 'fee_team' => $numbers['fee_team'],
                    ],
                ]);
            }
        }

        foreach ($this->entries($period) as $entry) {
            $numbers = $entry->numbers;
            $payments->put($entry->employee_id, (object) [
                'full_name' => $entry->full_name,
                'amount' => $numbers['amount'],
                'base_salary' => $numbers['base_salary'],
                'detail' => [
                    'tier' => $numbers['tier'], 'wo_count' => $entry->wo_count,
                    'fee_per_wo' => $numbers['fee_per_wo'], 'bonus_mode' => $entry->bonus_mode,
                ],
            ]);
        }

        foreach ($this->projectEntries($period)->groupBy('employee_id') as $employeeId => $rows) {
            $base = $rows->first(fn (object $row) => $row->numbers['base_salary'] !== null);
            $first = $rows->first();
            $payments->put($employeeId, (object) [
                'full_name' => $first->full_name,
                'amount' => (int) $rows->sum('numbers.amount'),
                'base_salary' => $base?->numbers['base_salary'],
                'detail' => [
                    'tier' => ($base ?? $first)->numbers['tier'],
                    'project' => $base?->project_name,
                    'bonus_mode' => $rows->every(fn (object $row) => $row->rules['bonus_mode'] === 'none') ? 'none' : 'project',
                    'projects' => $rows->map(fn (object $row) => [
                        'project_id' => $row->project_id, 'project' => $row->project_name, 'wo_count' => $row->wo_count,
                        'tier' => $row->numbers['tier'], 'fee_per_wo' => $row->numbers['fee_per_wo'], 'amount' => $row->numbers['amount'],
                    ])->all(),
                ],
            ]);
        }

        return $payments->filter(fn (object $payment) => $payment->base_salary !== null || $payment->amount > 0);
    }

    /**
     * @return array{
     *     recipients:int,
     *     total_wo:int,
     *     total_bonus:int,
     *     tier_base_count:int,
     *     project_entries:Collection<int, object>,
     *     project_bonus:int,
     *     individual_count:int,
     *     individual_wo:int,
     *     individual_bonus:int,
     *     legacy_count:int,
     *     has_payroll_items:bool
     * }
     */
    public function summary(PayrollPeriod $period): array
    {
        $projectEntries = $this->projectEntries($period);
        $individualEntries = $this->entries($period);
        $teams = $this->teams($period);
        $legacyCount = $this->legacyRows($period)->count();
        $payments = $this->payments($period);

        return [
            'recipients' => $payments->count(),
            'total_wo' => (int) $projectEntries->sum('wo_count') + (int) $individualEntries->sum('wo_count') + (int) $teams->sum('wo_count'),
            'total_bonus' => (int) $payments->sum('amount'),
            'tier_base_count' => $payments->filter(fn (object $payment) => $payment->base_salary !== null)->count(),
            'project_entries' => $projectEntries,
            'project_bonus' => (int) $projectEntries->sum('numbers.amount'),
            'individual_count' => $individualEntries->count(),
            'individual_wo' => (int) $individualEntries->sum('wo_count'),
            'individual_bonus' => (int) $individualEntries->sum('numbers.amount'),
            'legacy_count' => $teams->count() + $legacyCount,
            'has_payroll_items' => $period->items()->exists(),
        ];
    }

    /**
     * @param  array{bonus_mode?:string, flat_fee?:?int, use_tier_base?:bool, tiers?:list<array{min:int, base:?int, fee:?int}>}  $rules
     */
    public static function describeRules(array $rules): string
    {
        $money = fn (int $amount): string => 'Rp '.number_format($amount, 0, ',', '.');
        $tiers = $rules['tiers'] ?? [];
        $bonusText = match ($rules['bonus_mode'] ?? 'tier') {
            'flat' => 'Tarif tetap '.$money((int) ($rules['flat_fee'] ?? 0)).'/WO',
            'none' => 'Tanpa bonus WO',
            default => count($tiers).' tier bonus',
        };
        $baseText = ! empty($rules['use_tier_base']) ? 'Gaji pokok tier' : 'Gaji pokok reguler';

        return $bonusText.' · '.$baseText;
    }
}
