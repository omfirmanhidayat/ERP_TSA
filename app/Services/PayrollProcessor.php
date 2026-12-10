<?php

namespace App\Services;

use App\Enums\AttendanceStatus;
use App\Models\Employee;
use App\Models\EmployeePayrollComponent;
use App\Models\PayrollItem;
use App\Models\PayrollPeriod;
use App\Models\PayrollRule;
use App\Models\TaxOpeningBalance;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/** Takes a payroll period through draft, calculated, approved and paid. */
class PayrollProcessor
{
    public function __construct(
        private readonly PayrollCalculator $calculator,
        private readonly PayrollPaidDaysCounter $days,
        private readonly AttendanceBoard $board,
        private readonly Notices $notices,
        private readonly PayrollWorkOrderBonuses $workOrderBonuses,
    ) {}

    /** Calculate or recalculate everyone in the period. Returns the number of payslips. */
    public function calculate(PayrollPeriod $period, ?User $by = null): int
    {
        if (! $period->isOpen()) {
            throw ValidationException::withMessages(['payroll' => 'Periode ini sudah disetujui. Buka kembali sebelum menghitung ulang.']);
        }
        $rules = ['bpjs' => PayrollRule::inForce('bpjs', $period->ends_on), 'pph21' => PayrollRule::inForce('pph21', $period->ends_on)];
        if (in_array(null, $rules, true)) {
            throw ValidationException::withMessages(['payroll' => 'Tarif BPJS dan PPh 21 untuk periode ini belum diisi.']);
        }

        $employees = $this->employees($period);
        $components = EmployeePayrollComponent::inForce($employees->pluck('id'), $period->ends_on);
        $count = DB::transaction(function () use ($period, $by, $rules, $employees, $components) {
            $period = PayrollPeriod::whereKey($period)->lockForUpdate()->firstOrFail();
            if (! $period->isOpen()) {
                throw ValidationException::withMessages(['payroll' => 'Periode gaji sudah dikunci.']);
            }
            $payments = $this->workOrderBonuses->payments($period);
            $employees = $employees->filter(fn (Employee $employee) => $payments->has($employee->id)
                || $components->get($employee->id)?->contains(fn ($row) => $row->component->component_type === 'earning'));
            $withoutPayroll = $payments->except($employees->modelKeys());
            if ($withoutPayroll->isNotEmpty()) {
                throw ValidationException::withMessages(['payroll' => 'Periksa masa kerja atau komponen gaji penerima Bonus WO untuk '.$withoutPayroll->pluck('full_name')->unique()->join(', ', ' dan ').'.']);
            }
            if ($employees->isEmpty()) {
                throw ValidationException::withMessages(['payroll' => 'Belum ada karyawan yang gajinya diatur pada periode ini.']);
            }
            $board = $this->board->build($employees, $period->starts_on, $period->ends_on);
            DB::table('cash_advance_repayments')->where('payroll_period_id', $period->id)->where('status', 'planned')->update(['payroll_period_id' => null]);
            $period->items()->whereNotIn('employee_id', $employees->pluck('id'))->delete();

            foreach ($employees as $employee) {
                $this->calculateOne($period, $employee, $components->get($employee->id, collect()), $board[$employee->id], $rules, $payments->get($employee->id));
            }
            $period->update(['status' => 'calculated', 'processed_by' => $by?->id, 'processed_at' => now()]);

            return $employees->count();
        });
        $period->refresh();

        return $count;
    }

    public function approve(PayrollPeriod $period, User $by): void
    {
        DB::transaction(function () use ($period, $by) {
            $locked = PayrollPeriod::whereKey($period)->lockForUpdate()->firstOrFail();
            $this->expect($locked, 'calculated', 'Hitung gaji dulu sebelum menyetujui.');
            $blocked = $locked->items()->with('employee')->get()->filter(fn (PayrollItem $item) => $item->calculation_snapshot['missing_months'] ?? []);
            if ($blocked->isNotEmpty()) {
                throw ValidationException::withMessages(['payroll' => 'Pajak setahun belum bisa dipastikan untuk '.$blocked->pluck('employee.full_name')->join(', ', ' dan ').'. Lengkapi saldo awal pajaknya, lalu hitung ulang.']);
            }
            $this->move($locked, ['status' => 'approved', 'approved_by' => $by->id, 'approved_at' => now()]);
        });
        $period->refresh();
    }

    /** Back to calculated, as long as no later month in the same year builds on it. */
    public function reopen(PayrollPeriod $period): void
    {
        DB::transaction(function () use ($period) {
            $locked = PayrollPeriod::whereKey($period)->lockForUpdate()->firstOrFail();
            $this->expect($locked, 'approved', 'Hanya periode yang disetujui dan belum dibayar yang bisa dibuka kembali.');
            $later = PayrollPeriod::whereIn('status', ['approved', 'paid'])->whereYear('ends_on', $locked->ends_on->year)->whereDate('ends_on', '>', $locked->ends_on->toDateString())->exists();
            if ($later) {
                throw ValidationException::withMessages(['payroll' => 'Periode setelahnya sudah disetujui dan memakai angka dari periode ini.']);
            }
            $this->move($locked, ['status' => 'calculated', 'approved_by' => null, 'approved_at' => null]);
        });
        $period->refresh();
    }

    /** Records that the transfers were made elsewhere, and closes the cash advance instalments. */
    public function markPaid(PayrollPeriod $period, CarbonImmutable $paidOn, User $by): void
    {
        DB::transaction(function () use ($period, $paidOn, $by) {
            $locked = PayrollPeriod::whereKey($period)->lockForUpdate()->firstOrFail();
            $this->expect($locked, 'approved', 'Periode harus disetujui dulu.');
            $this->move($locked, ['status' => 'paid', 'payment_date' => $paidOn, 'paid_by' => $by->id, 'paid_at' => now()]);
            DB::table('cash_advance_repayments')->where('payroll_period_id', $locked->id)->where('status', 'planned')
                ->update(['status' => 'paid', 'deducted_at' => $paidOn->toDateString(), 'updated_at' => now()]);
        });
        $period->refresh();
        $this->notices->payslipsPaid($period);
    }

    /**
     * Everything HR should look at before calculating. "blocks" stops the calculation,
     * the rest only deserves a look.
     *
     * @return list<array{text:string, blocks:bool, link:?string, names:list<string>}>
     */
    public function readiness(PayrollPeriod $period): array
    {
        $range = [$period->starts_on->toDateString(), $period->ends_on->toDateString()];
        $issues = [];
        foreach (PayrollRule::TYPES as $type => $label) {
            if (! PayrollRule::inForce($type, $period->ends_on)) {
                $issues[] = $this->issue("Tarif {$label} untuk periode ini belum diisi.", route('hris.payroll-rules.create', $type), blocks: true);
            }
        }

        $employees = $this->employees($period);
        $components = EmployeePayrollComponent::inForce($employees->pluck('id'), $period->ends_on);
        $woPayments = $this->workOrderBonuses->payments($period);
        $unset = $employees->reject(fn (Employee $employee) => $woPayments->has($employee->id)
            || $components->get($employee->id)?->contains(fn ($row) => $row->component->component_type === 'earning'));
        if ($unset->isNotEmpty()) {
            $issues[] = $this->issue($unset->count().' karyawan belum diatur gajinya, jadi tidak ikut dihitung.', route('hris.payroll-components.index', ['unset' => 1]), $unset);
        }
        $rules = array_filter(['bpjs' => PayrollRule::inForce('bpjs', $period->ends_on), 'pph21' => PayrollRule::inForce('pph21', $period->ends_on)]);
        $covered = [];
        foreach ($rules as $type => $rule) {
            $label = PayrollRule::TYPES[$type];
            $covered[$type] = $employees->filter(fn (Employee $employee) => $rule->covers($employee, $period->ends_on));
            $scope = $rule->settings()['scope'];
            if ($scope === 'none') {
                $issues[] = $this->issue("{$label} tidak dipakai dulu, jadi tidak dihitung untuk siapa pun.", route('hris.payroll-rules.index'));
            } elseif ($scope === 'probation' && $covered[$type]->count() < $employees->count()) {
                $waiting = $employees->diff($covered[$type]);
                $issues[] = $this->issue($waiting->count()." karyawan belum lulus probation, jadi {$label} mereka belum dihitung.", route('hris.payroll-components.index'), $waiting);
            }
        }
        foreach ([
            'marital_tax_status' => ['pph21', 'belum punya status pajak, dihitung sebagai TK/0'],
            'bpjs_health_number' => ['bpjs', 'belum punya nomor BPJS Kesehatan, iurannya tidak dihitung'],
            'bpjs_employment_number' => ['bpjs', 'belum punya nomor BPJS Ketenagakerjaan, iurannya tidak dihitung'],
        ] as $column => [$type, $text]) {
            $missing = ($covered[$type] ?? collect())->filter(fn (Employee $employee) => blank($employee->{$column}) && ! ($column === 'bpjs_health_number' && $employee->employment_type === 'intern'));
            if ($missing->isNotEmpty()) {
                $issues[] = $this->issue($missing->count().' karyawan '.$text.'.', null, $missing);
            }
        }

        $corrections = DB::table('attendance_corrections')->where('status', 'pending')->whereIn('employee_id', $employees->pluck('id'))
            ->whereDate('work_date', '>=', $range[0])->whereDate('work_date', '<=', $range[1])->count();
        if ($corrections) {
            $issues[] = $this->issue("{$corrections} koreksi absensi belum diputuskan.", route('hris.attendance.corrections'));
        }
        foreach ([
            'leave' => ['leave_requests', 'start_date', 'end_date', 'cuti'],
            'permit' => ['permit_requests', 'starts_at', 'starts_at', 'izin'],
            'overtime' => ['overtime_records', 'work_date', 'work_date', 'lembur'],
        ] as $slug => [$table, $from, $to, $label]) {
            $pending = DB::table($table)->where('status', 'pending')->whereDate($from, '<=', $range[1])->whereDate($to, '>=', $range[0])->count();
            if ($pending) {
                $issues[] = $this->issue("{$pending} pengajuan {$label} pada periode ini belum diputuskan.", route('hris.feature', $slug));
            }
        }
        $absent = collect($this->board->build($employees, $period->starts_on, $period->ends_on))
            ->map(fn (array $days) => count(array_filter($days, fn ($day) => $day->status === AttendanceStatus::Absent)))->filter();
        if ($absent->isNotEmpty()) {
            $attendanceNote = $woPayments->whereNotNull('base_salary')->isNotEmpty() ? ' Hari itu mengurangi komponen berbasis kehadiran.' : ' Hari itu tidak dibayar.';
            $issues[] = $this->issue($absent->sum().' hari tanpa keterangan dari '.$absent->count().' karyawan.'.$attendanceNote, route('hris.attendance.recap', ['month' => $period->starts_on->format('Y-m')]));
        }
        if ($period->ends_on->isFuture()) {
            $issues[] = $this->issue('Periode belum selesai. Hari yang belum lewat dihitung belum dibayar, jadi hitung ulang setelah '.$period->ends_on->translatedFormat('j F').'.', null);
        }

        return $issues;
    }

    /** @return Collection<int, Employee> */
    public function employees(PayrollPeriod $period): Collection
    {
        return Employee::employedDuring($period->starts_on, $period->ends_on)->with(['shift', 'unit'])->orderBy('employee_number')->get();
    }

    /**
     * @param  Collection<int, EmployeePayrollComponent>  $components
     * @param  array<string, AttendanceDay>  $days
     * @param  array{bpjs:PayrollRule, pph21:PayrollRule}  $rules
     */
    private function calculateOne(PayrollPeriod $period, Employee $employee, Collection $components, array $days, array $rules, ?object $wo): void
    {
        $scheduled = array_filter($days, fn (AttendanceDay $day) => (bool) $day->shift?->worksOn($day->date));
        $worked = $this->days->count($employee, $period->starts_on, $period->ends_on, array_keys($scheduled));
        $fullDays = min(config('payroll.full_pay_days'), count($scheduled));

        $leaves = $employee->employment_status === 'resigned' && $employee->end_date?->betweenIncluded($period->starts_on, $period->ends_on);
        $isFinal = $period->ends_on->month === 12 || $leaves;
        $past = $this->yearToDate($employee, $period);
        $coverage = ['bpjs' => $rules['bpjs']->covers($employee, $period->ends_on), 'pph21' => $rules['pph21']->covers($employee, $period->ends_on)];
        $settings = ['bpjs' => $rules['bpjs']->settings(), 'pph21' => $rules['pph21']->settings()];
        $paysYearlyTax = $coverage['pph21'] && $isFinal && in_array($employee->employment_type, ['permanent', 'contract'], true);

        try {
            $result = $this->calculator->calculate([
                'components' => $components->map(fn (EmployeePayrollComponent $row) => [
                    'code' => $row->component->code, 'label' => $row->component->name, 'type' => $row->component->component_type,
                    'calculation' => $row->component->calculation_type, 'amount' => $row->amount, 'taxable' => $row->component->taxable,
                    'fixed_wage' => $row->component->bpjs_basis, 'component_id' => $row->payroll_component_id,
                ])->all(),
                'wo_bonus' => $wo ? (array) $wo : null,
                'paid_days' => $worked['paid_days'], 'attended_days' => $worked['attendance_days'], 'full_days' => $fullDays,
                'overtime' => DB::table('overtime_records')->where('employee_id', $employee->id)->where('status', 'approved')
                    ->whereDate('work_date', '>=', $period->starts_on->toDateString())->whereDate('work_date', '<=', $period->ends_on->toDateString())
                    ->get(['hours', 'day_type'])->map(fn (object $row) => ['hours' => (float) $row->hours, 'day_type' => $row->day_type])->all(),
                'cash_advances' => $this->dueInstalments($employee, $period),
                'bpjs' => $settings['bpjs'], 'pph21' => $settings['pph21'],
                'bpjs_applies' => $coverage['bpjs'], 'income_tax_applies' => $coverage['pph21'], 'tax_bearer' => $settings['pph21']['bearer'],
                'employment_type' => $employee->employment_type, 'tax_status' => $employee->marital_tax_status ?: 'TK/0',
                'age' => $employee->birth_date ? (int) $employee->birth_date->diffInYears($period->ends_on) : null,
                'has_health' => filled($employee->bpjs_health_number), 'has_employment' => filled($employee->bpjs_employment_number),
                'final_month' => $isFinal, 'year_to_date' => $past,
            ]);
        } catch (InvalidArgumentException $exception) {
            throw ValidationException::withMessages(['payroll' => $employee->full_name.': '.$exception->getMessage()]);
        }

        $notes = [];
        $waiting = array_keys(array_filter(['BPJS' => $settings['bpjs']['scope'] === 'probation' && ! $coverage['bpjs'], 'PPh 21' => $settings['pph21']['scope'] === 'probation' && ! $coverage['pph21']]));
        if ($waiting) {
            $notes[] = 'Belum lulus probation, jadi '.implode(' dan ', $waiting).' belum dihitung.';
        }
        if ($paysYearlyTax && $past['missing']) {
            $notes[] = 'Data pajak bulan '.$this->monthNames($past['missing']).' belum ada.';
        }
        $this->takeAdvances($period, $result['advances']);
        if ($result['snapshot']['postponed_advances']) {
            $notes[] = 'Kasbon ditunda karena potongan melewati 50% gaji.';
        }
        foreach ($result['snapshot']['partial_advances'] as $partial) {
            $notes[] = 'Kasbon baru terpotong Rp '.number_format($partial['taken'], 0, ',', '.').' karena potongan melewati 50% gaji. Sisa Rp '.number_format($partial['left'], 0, ',', '.').' dipotong gaji berikutnya.';
        }
        if ($worked['paid_days'] === 0) {
            $notes[] = 'Tidak ada hari yang dibayar.';
        }
        if ($leaves) {
            $notes[] = 'Bulan terakhir bekerja, pajak dihitung setahun.';
            $outstanding = $this->outstandingAdvance($employee, $period);
            if ($outstanding > 0) {
                $notes[] = 'Sisa kasbon Rp '.number_format($outstanding, 0, ',', '.').' belum terpotong.';
            }
        }

        $item = PayrollItem::updateOrCreate(['payroll_period_id' => $period->id, 'employee_id' => $employee->id], [
            ...array_diff_key($result, array_flip(['lines', 'snapshot', 'repayment_ids', 'advances'])),
            'status' => 'calculated',
            'calculation_snapshot' => $result['snapshot'] + [
                'days' => $worked, 'job_title' => $employee->job_title, 'unit' => $employee->unit?->name, 'employment_type' => $employee->employment_type,
                'bank' => trim($employee->bank_name.' '.$employee->bank_account_number),
                'rules' => ['bpjs' => $rules['bpjs']->effective_from->toDateString(), 'pph21' => $rules['pph21']->effective_from->toDateString()],
                'missing_months' => $paysYearlyTax ? $past['missing'] : [], 'notes' => $notes,
            ],
        ]);
        $item->lines()->delete();
        $item->lines()->createMany($result['lines']);
    }

    /**
     * Tie the advances taken in a payslip to the period. When only part fits under the deduction
     * limit, the rows become one taken now and one left for the next payslip.
     *
     * @param  list<array{repayment_ids:list<int>, amount:int, taken:int}>  $advances
     */
    private function takeAdvances(PayrollPeriod $period, array $advances): void
    {
        foreach ($advances as $advance) {
            if ($advance['taken'] >= $advance['amount']) {
                DB::table('cash_advance_repayments')->whereIn('id', $advance['repayment_ids'])->update(['payroll_period_id' => $period->id, 'updated_at' => now()]);

                continue;
            }
            $requestId = DB::table('cash_advance_repayments')->whereIn('id', $advance['repayment_ids'])->value('cash_advance_request_id');
            DB::table('cash_advance_repayments')->whereIn('id', $advance['repayment_ids'])->delete();
            foreach ([[$advance['taken'], $period->id], [$advance['amount'] - $advance['taken'], null]] as [$amount, $periodId]) {
                DB::table('cash_advance_repayments')->insert([
                    'cash_advance_request_id' => $requestId, 'payroll_period_id' => $periodId, 'amount' => $amount, 'status' => 'planned', 'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        }
    }

    /**
     * Income and tax of the earlier months in the same year: the opening balance plus approved payroll.
     *
     * @return array{gross:float, pension:float, withheld:float, months:int, missing:list<int>}
     */
    private function yearToDate(Employee $employee, PayrollPeriod $period): array
    {
        $year = $period->ends_on->year;
        $first = $employee->join_date->year === $year ? $employee->join_date->month : 1;
        $opening = TaxOpeningBalance::where('employee_id', $employee->id)->where('year', $year)->first();
        $items = PayrollItem::where('employee_id', $employee->id)
            ->whereHas('period', fn ($query) => $query->whereIn('status', ['approved', 'paid'])->whereYear('ends_on', $year)->whereDate('ends_on', '<', $period->ends_on->toDateString()))
            ->with('period')->get()->reject(fn (PayrollItem $item) => $opening && $item->period->ends_on->month <= $opening->through_month);

        $covered = [...($opening ? range($first, max($first, $opening->through_month)) : []), ...$items->map(fn (PayrollItem $item) => $item->period->ends_on->month)->all()];
        $expected = $period->ends_on->month > $first ? range($first, $period->ends_on->month - 1) : [];

        return [
            'gross' => ($opening?->taxable_gross ?? 0) + $items->sum('taxable_gross'),
            'pension' => ($opening?->pension_contribution ?? 0) + $items->sum('pension_contribution'),
            'withheld' => ($opening?->tax_withheld ?? 0) + $items->sum('income_tax') + $items->sum('employer_income_tax'),
            'months' => count($expected),
            'missing' => array_values(array_diff($expected, $covered)),
        ];
    }

    /**
     * What every cash advance owes this month: all of it when it is taken at once, otherwise the next instalment.
     *
     * @return list<array{repayment_ids:list<int>, label:string, amount:float}>
     */
    private function dueInstalments(Employee $employee, PayrollPeriod $period): array
    {
        $rows = DB::table('cash_advance_repayments')
            ->join('cash_advance_requests', 'cash_advance_requests.id', '=', 'cash_advance_repayments.cash_advance_request_id')
            ->where('employee_id', $employee->id)->where('cash_advance_requests.status', 'approved')
            ->where(fn ($query) => $query->whereNull('disbursed_at')->orWhereDate('disbursed_at', '<=', $period->ends_on->toDateString()))
            ->orderBy('cash_advance_repayments.id')
            ->get(['cash_advance_repayments.*', 'request_number', 'repayment_installments'])->groupBy('cash_advance_request_id');

        return $rows->map(function (Collection $instalments): ?array {
            $open = $instalments->filter(fn (object $row) => $row->status === 'planned' && $row->payroll_period_id === null);
            if ($open->isEmpty()) {
                return null;
            }
            if ((int) $open->first()->repayment_installments === 1) {
                return ['repayment_ids' => $open->pluck('id')->values()->all(), 'amount' => (float) $open->sum('amount'), 'label' => 'Kasbon '.$open->first()->request_number];
            }
            $index = $instalments->search(fn (object $row) => $row->id === $open->first()->id);

            return ['repayment_ids' => [$open->first()->id], 'amount' => (float) $open->first()->amount, 'label' => 'Angsuran kasbon '.($index + 1).' dari '.$instalments->count()];
        })->filter()->values()->all();
    }

    /** What is still owed after this payslip. */
    private function outstandingAdvance(Employee $employee, PayrollPeriod $period): float
    {
        return (float) DB::table('cash_advance_repayments')
            ->join('cash_advance_requests', 'cash_advance_requests.id', '=', 'cash_advance_repayments.cash_advance_request_id')
            ->where('employee_id', $employee->id)->where('cash_advance_requests.status', 'approved')->where('cash_advance_repayments.status', 'planned')
            ->where(fn ($query) => $query->whereNull('payroll_period_id')->orWhere('payroll_period_id', '!=', $period->id))->sum('cash_advance_repayments.amount');
    }

    /** @param list<int> $months */
    private function monthNames(array $months): string
    {
        $name = fn (int $month) => CarbonImmutable::create(2000, $month)->translatedFormat('M');

        return count($months) > 2 && end($months) - $months[0] === count($months) - 1
            ? $name($months[0]).'–'.$name(end($months))
            : implode(', ', array_map($name, $months));
    }

    private function expect(PayrollPeriod $period, string $status, string $message): void
    {
        if ($period->status !== $status) {
            throw ValidationException::withMessages(['payroll' => $message]);
        }
    }

    /** @param array<string, mixed> $values */
    private function move(PayrollPeriod $period, array $values): void
    {
        $period->update($values);
        $period->items()->update(['status' => $values['status']]);
    }

    /**
     * @param  ?Collection<int, Employee>  $employees
     * @return array{text:string, blocks:bool, link:?string, names:list<string>}
     */
    private function issue(string $text, ?string $link, ?Collection $employees = null, bool $blocks = false): array
    {
        return ['text' => $text, 'blocks' => $blocks, 'link' => $link, 'names' => $employees?->pluck('full_name')->all() ?? []];
    }
}
