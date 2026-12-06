<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\User;
use App\Services\EmployeeRequests;
use App\Services\PaidPermits;
use App\Services\PayrollPaidDaysCounter;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class ApprovalFlowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-05 09:00:00');
        $this->seed(DemoSeeder::class);
        DB::table('cash_advance_settings')->update(['limit_basis' => 'basic_salary']);
        $this->actingAs(User::firstWhere('username', 'hr.demo'));
    }

    public function test_direct_goes_to_the_manager_only(): void
    {
        $this->flow('cash_advance', 'direct');
        $this->assertSame('pending', $this->askAdvance('TSA-0012'));

        $this->assertSame(['TSA-0008'], $this->waitingFor('cash_advance'));
        $this->decide('cash_advance', 'TSA-0002')->assertForbidden();
        $this->decide('cash_advance', 'TSA-0008')->assertSessionHasNoErrors();
        $this->assertSame('approved', $this->outcome('cash_advance'));
        $this->assertSame(1, DB::table('cash_advance_repayments')->where('cash_advance_request_id', $this->latest('cash_advance')->request_id)->count());
    }

    public function test_layers_are_asked_in_order_and_one_rejection_ends_it(): void
    {
        $director = 'user:'.$this->person('TSA-0001')->user_id;
        $this->flow('cash_advance', 'sequential', ['steps' => ['manager', 'role:HR Admin', $director]]);
        $this->askAdvance('TSA-0012');

        foreach (['TSA-0008', 'TSA-0002'] as $number) {
            $this->assertSame([$number], $this->waitingFor('cash_advance'));
            $this->decide('cash_advance', $number)->assertSessionHasNoErrors();
        }
        $this->decide('cash_advance', 'TSA-0002')->assertForbidden();
        $this->decide('cash_advance', 'TSA-0001', 'rejected')->assertSessionHasNoErrors();
        $this->assertSame('rejected', $this->outcome('cash_advance'));
        $this->assertSame(0, DB::table('cash_advance_repayments')->where('cash_advance_request_id', $this->latest('cash_advance')->request_id)->count());
    }

    public function test_whoever_approved_already_is_not_asked_again(): void
    {
        $manager = 'user:'.$this->person('TSA-0008')->user_id;
        $this->flow('cash_advance', 'sequential', ['steps' => ['manager', $manager]]);
        $this->askAdvance('TSA-0012');
        $this->decide('cash_advance', 'TSA-0008')->assertSessionHasNoErrors();
        $this->assertSame('approved', $this->outcome('cash_advance'));
    }

    public function test_nobody_decides_on_their_own_request(): void
    {
        $this->flow('cash_advance', 'sequential', ['steps' => ['role:HR Admin']], fallback: 'TSA-0001');
        $this->askAdvance('TSA-0002');
        $this->assertSame(['TSA-0001'], $this->waitingFor('cash_advance'));

        $this->flow('cash_advance', 'direct', fallback: 'TSA-0002');
        $this->askAdvance('TSA-0001');
        $this->assertSame(['TSA-0002'], $this->waitingFor('cash_advance'));
    }

    public function test_changing_the_flow_finishes_requests_whose_layers_are_now_covered(): void
    {
        $this->flow('cash_advance', 'sequential', ['steps' => ['manager', 'role:HR Admin']]);
        $this->askAdvance('TSA-0012');
        $this->decide('cash_advance', 'TSA-0008')->assertSessionHasNoErrors();
        $this->assertSame(['TSA-0002'], $this->waitingFor('cash_advance'));

        $this->actingAs(User::firstWhere('username', 'hr.demo'))->post('/hris/approval-workflows', [
            'request_type' => 'cash_advance', 'approval_mode' => 'direct', 'fallback_approver_id' => $this->person('TSA-0002')->user_id,
        ])->assertSessionHas('status', fn (string $message) => str_contains($message, '1 pengajuan yang menunggu langsung selesai disetujui'));

        $this->assertSame('approved', $this->outcome('cash_advance'));
        $this->assertSame([], $this->waitingFor('cash_advance'));
        $this->assertSame(1, DB::table('cash_advance_repayments')->where('cash_advance_request_id', $this->latest('cash_advance')->request_id)->count());
        $trail = app(EmployeeRequests::class)->progress('cash_advance', $this->latest('cash_advance')->request_id, $this->person('TSA-0012'))['trail'];
        $this->assertSame([['Atasan langsung', 'approved', 'Rudi Hartono']], array_map(fn (array $layer) => [$layer['label'], $layer['state'], $layer['who']], $trail));
    }

    public function test_changing_the_flow_moves_waiting_requests_to_the_new_approvers(): void
    {
        $this->flow('cash_advance', 'direct');
        $this->askAdvance('TSA-0012');
        $this->assertSame(['TSA-0008'], $this->waitingFor('cash_advance'));

        $this->flow('cash_advance', 'sequential', ['steps' => ['role:Finance', 'manager']]);
        $this->assertSame(['TSA-0004'], $this->waitingFor('cash_advance'));
        $this->assertSame('pending', $this->outcome('cash_advance'));
        $this->decide('cash_advance', 'TSA-0008')->assertForbidden();
        $this->decide('cash_advance', 'TSA-0004')->assertSessionHasNoErrors();
        $this->assertSame(['TSA-0008'], $this->waitingFor('cash_advance'));
        $this->decide('cash_advance', 'TSA-0008')->assertSessionHasNoErrors();
        $this->assertSame('approved', $this->outcome('cash_advance'));
    }

    public function test_leaders_with_direct_approval_close_every_layer_at_once(): void
    {
        $this->person('TSA-0001')->user->syncRoles(['CEO']);
        $this->flow('cash_advance', 'sequential', ['steps' => ['manager', 'role:HR Admin']]);
        $this->askAdvance('TSA-0012');

        $this->assertSame(['TSA-0001', 'TSA-0008'], $this->waitingFor('cash_advance'));
        $inbox = fn (string $number) => app(EmployeeRequests::class)->pendingFor($this->person($number)->user)->firstWhere('id', $this->latest('cash_advance')->id);
        $this->assertTrue($inbox('TSA-0001')->direct);
        $this->assertSame('Rudi Hartono', $inbox('TSA-0001')->waiting_for);
        $this->assertFalse($inbox('TSA-0008')->direct);
        $this->actingAs($this->person('TSA-0001')->user)->get('/hris/approvals')->assertOk()->assertSee('Setujui langsung');

        $this->decide('cash_advance', 'TSA-0010')->assertForbidden();
        $this->decide('cash_advance', 'TSA-0001')->assertSessionHasNoErrors();
        $this->assertSame('approved', $this->outcome('cash_advance'));
        $trail = app(EmployeeRequests::class)->progress('cash_advance', $this->latest('cash_advance')->request_id, $this->person('TSA-0012'))['trail'];
        $this->assertSame(['approved', 'skipped'], array_column($trail, 'state'));
        $this->assertSame(['Bambang Suryanto', 'Disetujui langsung oleh CEO.'], [$trail[0]['who'], $trail[0]['note']]);

        $this->askAdvance('TSA-0001');
        $this->assertNotContains('TSA-0001', $this->waitingFor('cash_advance'));
    }

    public function test_direct_approval_is_a_permission_the_access_page_can_give(): void
    {
        $this->assertTrue(User::firstWhere('username', 'admin.demo')->can('approval.override'));
        $this->assertFalse($this->person('TSA-0002')->user->can('approval.override'));
        $this->flow('leave', 'sequential', ['steps' => ['manager', 'manager_2']]);
        $this->askLeave('2026-12-21', '2026-12-22');
        $this->assertSame('pending', $this->outcome('leave'));
        $this->actingAs(User::firstWhere('username', 'admin.demo'))->post("/hris/approvals/{$this->latest('leave')->id}/decision", ['action' => 'rejected', 'comments' => 'Proyek sedang padat'])->assertSessionHasNoErrors();
        $this->assertSame('rejected', $this->outcome('leave'));
    }

    public function test_automatic_approves_up_to_the_limit_and_otherwise_asks_the_manager(): void
    {
        $this->flow('cash_advance', 'automatic', ['auto_limit' => 1_000_000]);
        $this->assertSame('approved', $this->askAdvance('TSA-0012', 1_000_000));
        $this->assertSame('approved', $this->outcome('cash_advance'));
        $this->assertNull(DB::table('approval_actions')->where('approval_request_id', $this->latest('cash_advance')->id)->value('approver_id'));

        $this->assertSame('pending', $this->askAdvance('TSA-0010', 1_000_001));
        $this->assertSame(['TSA-0008'], $this->waitingFor('cash_advance'));
    }

    public function test_automatic_leave_also_looks_at_how_early_it_was_asked(): void
    {
        $this->flow('leave', 'automatic', ['auto_limit' => 2, 'auto_notice_days' => 7]);
        $this->assertSame('pending', $this->askLeave('2026-12-08', '2026-12-08'));
        $this->assertSame('approved', $this->askLeave('2026-12-14', '2026-12-15'));
        $this->assertSame('pending', $this->askLeave('2026-12-16', '2026-12-18'));
    }

    public function test_settings_refuse_incomplete_flows(): void
    {
        $url = '/hris/approval-workflows';
        $base = ['request_type' => 'leave', 'fallback_approver_id' => $this->person('TSA-0002')->user_id];
        $this->post($url, [...$base, 'approval_mode' => 'sequential', 'steps' => ['', '', '']])->assertSessionHasErrors('steps');
        $this->post($url, [...$base, 'approval_mode' => 'sequential', 'steps' => ['manager', '', 'manager']])->assertSessionHasErrors('steps.0');
        $this->post($url, [...$base, 'approval_mode' => 'sequential', 'steps' => ['role:Tidak Ada']])->assertSessionHasErrors('steps.0');
        $this->post($url, [...$base, 'approval_mode' => 'automatic'])->assertSessionHasErrors('auto_limit');
        $this->post($url, ['request_type' => 'leave', 'approval_mode' => 'direct'])->assertSessionHasErrors('fallback_approver_id');

        $this->flow('leave', 'sequential', ['steps' => ['manager', '', 'role:HR Admin']]);
        $this->assertSame([1 => 'manager', 2 => 'role:HR Admin'], DB::table('approval_workflow_steps')
            ->where('approval_workflow_id', DB::table('approval_workflows')->where('request_type', 'leave')->value('id'))->orderBy('step_order')->pluck('actor', 'step_order')->all());
        $this->get($url)->assertOk()->assertSee('Atasan dari atasan');
    }

    public function test_hr_sets_which_permits_are_paid_and_for_how_long(): void
    {
        $permit = ['kind' => 'permit', 'name' => 'Ibadah Haji', 'pay' => 'limited', 'max_paid_days' => 40, 'paid_period' => 'year', 'is_active' => 1];
        $this->post('/hris/request-types/permit', $permit)->assertSessionHasNoErrors();
        $type = DB::table('permit_types')->where('name', 'Ibadah Haji')->first();
        $this->assertEquals([1, 40, 'year', 0], [$type->is_paid, $type->max_paid_days, $type->paid_period, $type->requires_attachment]);
        $this->assertSame('Dibayar paling banyak 40 hari setahun', app(PaidPermits::class)->rule($type));

        $this->put("/hris/request-types/permit/{$type->id}", [...$permit, 'pay' => 'unpaid'])->assertSessionHasNoErrors();
        $type = DB::table('permit_types')->find($type->id);
        $this->assertEquals([0, null], [$type->is_paid, $type->max_paid_days]);

        $this->post('/hris/request-types/permit', [...$permit, 'name' => 'Lain', 'max_paid_days' => ''])->assertSessionHasErrors('max_paid_days');
        $this->post('/hris/request-types/permit', $permit)->assertSessionHasErrors('name');
        $this->actingAs(User::firstWhere('username', 'atasan.demo'))->get('/hris/request-types')->assertForbidden();
    }

    public function test_payroll_pays_permit_days_up_to_the_limit(): void
    {
        $employee = $this->person('TSA-0024');
        $paidDays = fn (): int => count(app(PaidPermits::class)->dates($employee, '2026-12-01', '2026-12-31'));
        $marriage = DB::table('permit_types')->where('code', 'MARRIAGE')->value('id');

        $this->permit($employee, $marriage, '2026-12-07', '2026-12-10');
        $this->assertSame(3, $paidDays(), 'Menikah dibayar 3 hari, hari keempat tidak');
        $this->permit($employee, $marriage, '2026-12-14', '2026-12-14');
        $this->assertSame(4, $paidDays(), 'Batas per pengajuan dihitung ulang');

        DB::table('permit_types')->where('id', $marriage)->update(['paid_period' => 'month']);
        $this->assertSame(3, $paidDays(), 'Batas sebulan dihitung bersama');
        DB::table('permit_types')->where('id', $marriage)->update(['is_paid' => false]);
        $this->assertSame(0, $paidDays());
    }

    public function test_yearly_limit_counts_days_from_earlier_months(): void
    {
        $employee = $this->person('TSA-0024');
        $type = DB::table('permit_types')->where('code', 'MARRIAGE')->value('id');
        DB::table('permit_types')->where('id', $type)->update(['paid_period' => 'year']);
        DB::table('attendance_records')->where('employee_id', $employee->id)->whereDate('work_date', '>=', '2026-11-02')->whereDate('work_date', '<=', '2026-11-03')->delete();
        $this->permit($employee, $type, '2026-11-02', '2026-11-03');
        $this->permit($employee, $type, '2026-12-07', '2026-12-09');

        $this->assertSame(['2026-12-07'], array_keys(app(PaidPermits::class)->dates($employee, '2026-12-01', '2026-12-31')));
        $this->assertNotNull(app(PayrollPaidDaysCounter::class));
    }

    public function test_sick_permit_needs_a_doctors_note(): void
    {
        $sick = DB::table('permit_types')->where('code', 'SICK')->value('id');
        $this->expectException(ValidationException::class);
        $this->submit('permit', 'TSA-0012', ['permit_type_id' => $sick, 'starts_at' => '2026-12-07 08:00', 'ends_at' => '2026-12-07 16:00', 'reason' => 'Demam']);
    }

    /** @param array<string, mixed> $more */
    private function flow(string $type, string $mode, array $more = [], string $fallback = 'TSA-0002'): void
    {
        $this->actingAs(User::firstWhere('username', 'hr.demo'))->post('/hris/approval-workflows', [
            'request_type' => $type, 'approval_mode' => $mode, 'fallback_approver_id' => $this->person($fallback)->user_id, ...$more,
        ])->assertSessionHasNoErrors();
    }

    private function person(string $number): Employee
    {
        return Employee::firstWhere('employee_number', $number);
    }

    /** @param array<string, mixed> $data */
    private function submit(string $type, string $number, array $data): string
    {
        $request = Request::create('/', 'POST', $data);
        $request->setUserResolver(fn () => $this->person($number)->user);

        return app(EmployeeRequests::class)->submit($request, $type, $this->person($number));
    }

    private function askAdvance(string $number, int $amount = 500_000): string
    {
        return $this->submit('cash_advance', $number, ['amount' => $amount, 'reason' => 'Servis motor', 'terms_accepted' => '1', 'signature_data' => CashAdvanceTest::SIGNATURE]);
    }

    private function askLeave(string $from, string $to): string
    {
        return $this->submit('leave', 'TSA-0024', ['leave_type_id' => DB::table('leave_types')->where('code', 'ANNUAL')->value('id'), 'start_date' => $from, 'end_date' => $to, 'reason' => 'Acara keluarga']);
    }

    private function permit(Employee $employee, int $type, string $from, string $to): void
    {
        DB::table('permit_requests')->insert(['employee_id' => $employee->id, 'permit_type_id' => $type, 'starts_at' => CarbonImmutable::parse("{$from} 08:00"), 'ends_at' => CarbonImmutable::parse("{$to} 16:00"),
            'reason' => 'Uji', 'status' => 'approved', 'created_at' => now(), 'updated_at' => now()]);
    }

    private function latest(string $type): object
    {
        return DB::table('approval_requests')->where('request_type', $type)->orderByDesc('id')->first();
    }

    private function outcome(string $type): string
    {
        $approval = $this->latest($type);
        $this->assertSame($approval->status, DB::table(EmployeeRequests::TABLES[$type])->where('id', $approval->request_id)->value('status'));

        return $approval->status;
    }

    /** @return list<string> employee numbers that see the newest request in their inbox */
    private function waitingFor(string $type): array
    {
        $id = $this->latest($type)->id;

        return Employee::whereNotNull('user_id')->with('user')->orderBy('employee_number')->get()
            ->filter(fn (Employee $employee) => app(EmployeeRequests::class)->pendingFor($employee->user)->contains('id', $id))->pluck('employee_number')->values()->all();
    }

    private function decide(string $type, string $number, string $action = 'approved'): TestResponse
    {
        return $this->actingAs($this->person($number)->user)->post("/hris/approvals/{$this->latest($type)->id}/decision", ['action' => $action, 'comments' => $action === 'rejected' ? 'Anggaran habis' : null]);
    }
}
