<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class HrisTeamRequestAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_team_permissions_filter_requests_attachments_and_cash_advance_prints(): void
    {
        $this->withoutVite();
        Storage::fake('local');
        Storage::disk('local')->put('proof.txt', 'Keterangan uji');
        $this->seed(RoleSeeder::class);
        $leader = User::factory()->create()->assignRole('Atasan');
        $manager = $this->person('Atasan Utama', ['user_id' => $leader->id]);
        $direct = $this->person('Bawahan Langsung', ['manager_id' => $manager->id]);
        $deep = $this->person('Bawahan Lapis Dua', ['manager_id' => $direct->id]);
        $outside = $this->person('Karyawan Luar Tim');
        $leaveType = DB::table('leave_types')->insertGetId(['code' => 'UJI', 'name' => 'Cuti Uji']);
        $rows = [];
        foreach ([$manager, $deep, $outside] as $employee) {
            $rows[$employee->id] = DB::table('leave_requests')->insertGetId([
                'employee_id' => $employee->id, 'leave_type_id' => $leaveType, 'start_date' => today(), 'end_date' => today(),
                'requested_days' => 1, 'reason' => 'Uji pembatasan akses', 'attachment_path' => 'proof.txt',
            ]);
        }
        $advanceIds = [];
        foreach ([$direct, $outside] as $employee) {
            $advanceIds[$employee->id] = DB::table('cash_advance_requests')->insertGetId([
                'employee_id' => $employee->id, 'request_number' => 'UJI-'.$employee->id, 'amount' => 100000,
                'reason' => 'Kasbon uji', 'status' => 'approved', 'created_at' => now(),
            ]);
        }

        $this->actingAs($leader);
        $this->get(route('hris.feature', 'leave'))->assertOk()->assertViewHas('records',
            fn ($records) => $records->pluck('employee_id')->sort()->values()->all() === [$manager->id, $deep->id]);
        $this->get(route('hris.feature', ['leave', 'q' => $outside->full_name]))->assertOk()->assertViewHas('records',
            fn ($records) => $records->isEmpty());
        $this->get(route('hris.requests.attachment', ['leave', $rows[$deep->id]]))->assertOk();
        $this->get(route('hris.requests.attachment', ['leave', $rows[$outside->id]]))->assertForbidden();
        $this->get(route('hris.cash-advances.index'))->assertForbidden();

        $leader->givePermissionTo('hris.cash_advance.view_team');
        $this->get(route('hris.cash-advances.index'))->assertOk()->assertViewHas('rows',
            fn ($records) => $records->pluck('employee_id')->all() === [$direct->id])->assertDontSee('Catat kasbon');
        $this->get(route('hris.cash-advances.print', $advanceIds[$direct->id]))->assertOk();
        $this->get(route('hris.cash-advances.print', $advanceIds[$outside->id]))->assertForbidden();
        $this->get(route('hris.cash-advances.quote', $direct))->assertForbidden();

        $leader->givePermissionTo('hris.leave.view');
        $this->get(route('hris.feature', 'leave'))->assertOk()->assertViewHas('records',
            fn ($records) => $records->count() === 3);
        $this->get(route('hris.requests.attachment', ['leave', $rows[$outside->id]]))->assertOk();
    }

    public function test_a_manager_records_only_for_self_and_team_even_with_all_employee_read_access(): void
    {
        $this->withoutVite();
        $this->seed(RoleSeeder::class);
        $leader = User::factory()->create()->assignRole('Atasan')
            ->givePermissionTo(['hris.leave.view', 'hris.permit.view', 'hris.overtime.view', 'hris.attendance.manage']);
        $manager = $this->person('Atasan Utama', ['user_id' => $leader->id]);
        $member = $this->person('Anggota Tim', ['manager_id' => $manager->id]);
        $outside = $this->person('Karyawan Luar Tim');
        DB::table('approval_workflows')->insert([
            'request_type' => 'overtime', 'name' => 'Lembur Uji', 'approval_mode' => 'automatic', 'auto_limit' => 4, 'is_active' => true,
        ]);

        $this->actingAs($leader);
        foreach (['leave', 'permit', 'overtime'] as $type) {
            $this->get(route('hris.feature', $type))->assertOk()->assertViewHas('employees',
                fn ($employees) => $employees->modelKeys() === [$member->id, $manager->id]);
            $this->post(route('hris.feature.store', $type), ['employee_id' => $outside->id])->assertForbidden();
        }
        foreach ([$manager, $member] as $employee) {
            $this->post(route('hris.feature.store', 'overtime'), [
                'employee_id' => $employee->id, 'work_date' => today()->toDateString(), 'hours' => 1, 'reason' => 'Pekerjaan uji lembur',
            ])->assertSessionHasNoErrors();
            $this->assertDatabaseHas('overtime_records', ['employee_id' => $employee->id, 'hours' => 1]);
        }
    }

    private function person(string $name, array $data = []): Employee
    {
        return Employee::create($data + [
            'employee_number' => fake()->unique()->bothify('UJI-####'), 'full_name' => $name,
            'employment_type' => 'permanent', 'employment_status' => 'active', 'join_date' => today()->subMonth(),
        ]);
    }
}
