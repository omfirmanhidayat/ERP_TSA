<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\Employee;
use App\Models\EmployeePayrollComponent;
use App\Models\PayrollComponent;
use App\Models\PayrollItem;
use App\Models\PayrollPeriod;
use App\Models\PayrollRule;
use App\Models\TaxOpeningBalance;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PayrollTest extends TestCase
{
    use RefreshDatabase;

    private User $hr;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->travelTo('2026-12-05 10:00:00');
        $this->seed(DemoSeeder::class);
        $this->hr = User::where('username', 'hr.demo')->firstOrFail();
        $this->actingAs($this->hr);
    }

    public function test_demo_payroll_adds_up(): void
    {
        $paid = PayrollPeriod::where('period_code', '2026-11')->firstOrFail();
        $this->assertSame('paid', $paid->status);
        $this->assertSame(35, $paid->items()->count(), 'Termasuk karyawan yang keluar bulan itu');

        foreach ($paid->items()->with('lines')->get() as $item) {
            $this->assertEquals($item->gross_amount, $item->lines->where('component_type', 'earning')->sum('amount'));
            $this->assertEquals($item->employee_deductions, $item->lines->where('component_type', 'deduction')->sum('amount'));
            $this->assertEquals($item->net_amount, $item->gross_amount - $item->employee_deductions);
        }
        $this->assertSame('yearly', $this->item('TSA-0035', $paid)->calculation_snapshot['tax']['method'], 'Bulan terakhir bekerja');
        $this->assertSame('ter', $this->item('TSA-0012', $paid)->calculation_snapshot['tax']['method']);
    }

    public function test_period_moves_from_draft_to_paid(): void
    {
        $this->travelTo('2027-01-02 09:00:00');
        $period = PayrollPeriod::where('period_code', '2026-12')->firstOrFail();
        $this->attendDecember($this->employee('TSA-0012'), [25]);
        $url = fn (string $step) => route("hris.payroll.{$step}", $period);

        $this->get(route('hris.payroll.show', $period))->assertOk()->assertSee('Hitung gaji');
        $this->post($url('approve'))->assertSessionHasErrors('payroll');
        $this->post($url('calculate'))->assertSessionHasNoErrors();
        $this->get(route('hris.payroll.show', $period))->assertOk()
            ->assertSee('Andi Saputra')
            ->assertSeeInOrder(['Bonus WO', 'Gaji kotor', 'BPJS', 'PPh 21 dipotong', 'Kasbon', 'Potongan lain', 'Dibayarkan']);
        $this->post($url('approve'))->assertSessionHasNoErrors();
        $this->post($url('calculate'))->assertSessionHasErrors('payroll');
        $this->post($url('reopen'))->assertSessionHasNoErrors();
        $this->post($url('calculate'))->assertSessionHasNoErrors();
        $this->post($url('approve'))->assertSessionHasNoErrors();
        $this->post($url('paid'), ['payment_date' => '2027-01-02'])->assertSessionHasNoErrors();

        $this->assertSame('paid', $period->fresh()->status);
        $logged = ActivityLog::where('subject', 'Desember 2026')->orderBy('id')->pluck('route')->all();
        $this->assertSame(['hris.payroll.calculate', 'hris.payroll.approve', 'hris.payroll.reopen', 'hris.payroll.calculate', 'hris.payroll.approve', 'hris.payroll.paid'], $logged, 'Setiap langkah periode tercatat dengan nama bulannya');
        $advances = DB::table('cash_advance_requests')->where('employee_id', $this->employee('TSA-0012')->id)->where('status', 'approved')->orderBy('created_at')->pluck('id');
        $this->assertSame(['paid', 'paid'], $advances->map(fn (int $id) => DB::table('cash_advance_repayments')->where('cash_advance_request_id', $id)->value('status'))->all());
        $this->delete(route('hris.payroll.destroy', $period))->assertStatus(409);
        $this->assertSame('yearly', $this->item('TSA-0012', $period)->calculation_snapshot['tax']['method']);
        $this->get(route('hris.payroll.payslip', $this->item('TSA-0012', $period)))->assertOk()->assertSee('Pajak setahun');
        $this->assertSame(200, $this->get(route('hris.payroll.export', $period))->getStatusCode());
    }

    public function test_approval_waits_for_complete_tax_data_in_december(): void
    {
        $period = PayrollPeriod::where('period_code', '2026-12')->firstOrFail();
        $employee = $this->employee('TSA-0012');
        TaxOpeningBalance::where('employee_id', $employee->id)->delete();

        $this->post(route('hris.payroll.calculate', $period));
        $this->assertSame(range(1, 10), $this->item('TSA-0012', $period)->calculation_snapshot['missing_months']);
        $this->post(route('hris.payroll.approve', $period))->assertSessionHasErrors('payroll');

        $this->put(route('hris.salary.opening', $employee), ['year' => 2026, 'through_month' => 10, 'taxable_gross' => 70_000_000, 'pension_contribution' => 1_800_000, 'tax_withheld' => 500_000])->assertSessionHasNoErrors();
        $this->post(route('hris.payroll.calculate', $period));
        $this->post(route('hris.payroll.approve', $period))->assertSessionHasNoErrors();
    }

    public function test_holidays_are_paid_and_unexplained_absence_is_not(): void
    {
        $this->travelTo('2027-01-02 09:00:00');
        $employee = $this->employee('TSA-0004');
        $this->attendDecember($employee, [24, 25, 28, 29, 30]);
        $period = PayrollPeriod::where('period_code', '2026-12')->firstOrFail();
        $this->post(route('hris.payroll.calculate', $period));
        $days = $this->item('TSA-0004', $period)->calculation_snapshot['days'];

        $this->assertSame(['paid_days' => 23, 'attendance_days' => 22, 'holiday_days' => 1, 'leave_days' => 0, 'permit_days' => 0, 'unpaid_days' => 4], $days);
    }

    public function test_rates_are_saved_from_ordinary_fields_as_dated_versions(): void
    {
        $this->get(route('hris.payroll-rules.index'))->assertOk()->assertSee('TER A')->assertDontSee('JSON');
        $this->get(route('hris.payroll-rules.create', 'bpjs'))->assertOk()->assertSee('11086300')->assertSee('Kelompok risiko JKK');
        $fields = ['jkk_employer' => '1.27', 'jp_cap' => 11_600_000] + config('payroll.bpjs');

        $this->post(route('hris.payroll-rules.store', 'bpjs'), ['effective_from' => '2026-06-01'] + $fields)->assertSessionHasErrors('effective_from');
        $this->post(route('hris.payroll-rules.store', 'bpjs'), ['effective_from' => '2027-03-01', 'jkk_employer' => '5'] + $fields)->assertSessionHasErrors('jkk_employer');
        $this->post(route('hris.payroll-rules.store', 'bpjs'), ['effective_from' => '2027-03-01'] + $fields)->assertSessionHasNoErrors();

        $this->assertSame(11_086_300, PayrollRule::inForce('bpjs', CarbonImmutable::parse('2027-02-28'))->parameters['jp_cap']);
        $new = PayrollRule::inForce('bpjs', CarbonImmutable::parse('2027-03-31'));
        $this->assertSame([11_600_000, 1.27], [$new->parameters['jp_cap'], $new->parameters['jkk_employer']]);
    }

    public function test_calculation_needs_rates(): void
    {
        PayrollRule::where('rule_type', 'pph21')->delete();
        $period = PayrollPeriod::where('period_code', '2026-12')->firstOrFail();

        $this->get(route('hris.payroll.show', $period))->assertOk()->assertSee('Tarif PPh 21 untuk periode ini belum diisi.');
        $this->post(route('hris.payroll.calculate', $period))->assertSessionHasErrors('payroll');
        $this->get(route('hris.payroll-rules.index'))->assertOk()->assertSee('Isi PTKP');
    }

    public function test_a_raise_replaces_the_old_amount_from_its_date(): void
    {
        $employee = $this->employee('TSA-0012');
        $basic = PayrollComponent::where('code', 'BASIC_SALARY')->value('id');
        $assign = fn (string $from) => $this->post(route('hris.salary.assign', $employee), ['payroll_component_id' => $basic, 'amount' => 6_500_000, 'effective_from' => $from]);

        $assign('2026-11-01')->assertSessionHasErrors('effective_from');
        $assign('2026-12-01')->assertSessionHasNoErrors();
        $on = fn (string $date) => EmployeePayrollComponent::inForce([$employee->id], CarbonImmutable::parse($date))[$employee->id]->where('payroll_component_id', $basic)->sole()->amount;
        $this->assertSame([5_900_000.0, 6_500_000.0], [$on('2026-11-30'), $on('2026-12-31')]);
        $this->get(route('hris.employees.show', ['employee' => $employee, 'tab' => 'salary']))->assertOk()->assertSee('6.500.000')->assertSee('tidak berlaku lagi');
        $this->get(route('hris.payroll-components.index'))->assertOk()->assertSee('6.500.000');
        $this->get(route('hris.payroll-components.index', ['tab' => 'components']))->assertOk()->assertSee('Uang Makan dan Transport');
    }

    public function test_employees_only_open_their_own_paid_payslips(): void
    {
        $paid = PayrollPeriod::where('period_code', '2026-11')->firstOrFail();
        $draft = PayrollPeriod::where('period_code', '2026-12')->firstOrFail();
        $this->post(route('hris.payroll.calculate', $draft));

        $employee = $this->employee('TSA-0012');
        $this->actingAs($employee->user);
        $this->get(route('hris.me.payslips'))->assertOk()->assertSee('Slip gaji terkunci')->assertDontSee('November 2026');
        $this->get(route('hris.payroll.payslip', $this->item('TSA-0012', $paid)))->assertRedirect(route('hris.me.payslips'));
        $this->post(route('hris.me.payslips.unlock'), ['birth_date' => '1999-01-01'])->assertSessionHasErrors('birth_date');
        $this->post(route('hris.me.payslips.unlock'), ['birth_date' => $employee->birth_date->toDateString()])->assertSessionHasNoErrors();
        $this->get(route('hris.me.payslips'))->assertOk()->assertSee('November 2026')->assertDontSee('Desember 2026');
        $this->get(route('hris.payroll.payslip', $this->item('TSA-0012', $paid)))->assertOk()->assertSee('Kasbon KSB-');
        $this->get(route('hris.payroll.payslip', $this->item('TSA-0012', $draft)))->assertForbidden();
        $this->get(route('hris.payroll.payslip', $this->item('TSA-0001', $paid)))->assertForbidden();
        $this->get(route('hris.payroll.show', $paid))->assertForbidden();
        $this->travel(10)->minutes();
        $this->get(route('hris.me.payslips'))->assertOk()->assertSee('Slip gaji terkunci')->assertDontSee('November 2026');

        $this->actingAs(User::where('username', 'atasan.demo')->firstOrFail());
        $this->get(route('hris.payroll.payslip', $this->item('TSA-0012', $paid)))->assertForbidden();
    }

    public function test_bpjs_and_tax_can_wait_for_probation_and_the_tax_can_be_shared(): void
    {
        $period = PayrollPeriod::where('period_code', '2026-12')->firstOrFail();
        $passed = $this->employee('TSA-0012');
        $rule = fn (string $type, array $fields) => $this->post(route('hris.payroll-rules.store', $type), ['effective_from' => '2026-12-01', ...$fields] + config("payroll.{$type}"));

        $rule('bpjs', ['scope' => 'probation', 'jkk_employer' => '0.89'])->assertSessionHasNoErrors();
        $rule('pph21', ['scope' => 'probation', 'bearer' => 'nobody'])->assertSessionHasErrors('bearer');
        $rule('pph21', ['scope' => 'probation', 'bearer' => 'shared'])->assertSessionHasNoErrors();
        $this->get(route('hris.payroll-rules.index'))->assertOk()->assertSee('hanya karyawan yang sudah lulus probation')->assertSee('50% perusahaan, 50% karyawan');

        $probation = fn (string $date, string $action = 'set') => $this->post(route('hris.payroll-components.probation'), ['employee_ids' => [$passed->id], 'probation_ends_on' => $date, 'action' => $action]);
        $probation('2020-01-01')->assertSessionHasErrors('probation_ends_on');
        $probation('2024-06-04')->assertSessionHasNoErrors();
        $this->assertTrue($passed->fresh()->passedProbation($period->ends_on));
        $this->get(route('hris.payroll-components.index'))->assertOk()->assertSee('4 Jun 2024');
        $this->get(route('hris.payroll.show', $period))->assertOk()->assertSee('belum lulus probation, jadi BPJS mereka belum dihitung');

        $this->post(route('hris.payroll.calculate', $period))->assertSessionHasNoErrors();
        $covered = $this->item('TSA-0012', $period);
        $this->assertContains('JHT_EMPLOYEE', $covered->lines->pluck('code'));
        $this->assertSame('shared', $covered->calculation_snapshot['tax_bearer']);
        $this->assertEquals($covered->calculation_snapshot['tax']['total'], $covered->income_tax + $covered->employer_income_tax);
        $this->assertEqualsWithDelta($covered->income_tax, $covered->employer_income_tax, 1);
        $this->assertEquals($covered->gross_amount - $covered->employee_deductions, $covered->net_amount);

        $waiting = $this->item('TSA-0004', $period);
        $this->assertSame([], $waiting->lines->whereIn('component_type', ['employer'])->pluck('code')->all());
        $this->assertEquals([0, 0], [$waiting->income_tax, $waiting->employer_income_tax]);
        $this->assertContains('Belum lulus probation, jadi BPJS dan PPh 21 belum dihitung.', $waiting->notes());
        $this->assertSame([], $waiting->calculation_snapshot['missing_months']);

        $this->get(route('hris.payroll.payslip', $covered))->assertOk()->assertSee('Ditanggung perusahaan');
        $this->assertSame(200, $this->get(route('hris.payroll.export', $period))->getStatusCode());

        $probation('', 'clear')->assertSessionHasNoErrors();
        $this->assertNull($passed->fresh()->probation_ends_on);
    }

    /** @param list<int> $except days of the month without a check-in */
    private function attendDecember(Employee $employee, array $except): void
    {
        DB::table('attendance_records')->where('employee_id', $employee->id)->whereDate('work_date', '>=', '2026-12-01')->delete();
        for ($date = CarbonImmutable::parse('2026-12-01'); $date->month === 12; $date = $date->addDay()) {
            if (! $date->isSunday() && ! in_array($date->day, $except, true)) {
                DB::table('attendance_records')->insert([
                    'employee_id' => $employee->id, 'work_date' => $date->toDateString(), 'check_in_at' => $date->setTime(8, 0), 'status' => 'present',
                    'source' => 'web', 'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        }
    }

    private function employee(string $number): Employee
    {
        return Employee::where('employee_number', $number)->firstOrFail();
    }

    private function item(string $number, PayrollPeriod $period): PayrollItem
    {
        return PayrollItem::where('payroll_period_id', $period->id)->where('employee_id', $this->employee($number)->id)->firstOrFail();
    }
}
