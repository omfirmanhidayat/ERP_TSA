<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\Employee;
use App\Models\Position;
use App\Models\User;
use App\Models\WorkShift;
use App\Models\WorkSite;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class HrisSettingsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed(DemoSeeder::class);
    }

    public function test_only_the_super_admin_deletes_settings_and_only_unused_ones(): void
    {
        $coo = Position::where('code', 'COO')->firstOrFail();
        $spare = Position::create(['code' => 'SPV', 'name' => 'Supervisor', 'rank' => 4, 'parent_id' => $coo->id, 'is_active' => true]);
        $below = Position::create(['code' => 'HELPER', 'name' => 'Helper', 'rank' => 6, 'parent_id' => $spare->id, 'is_active' => true]);
        $shift = WorkShift::create(['code' => 'L-KAMIS', 'name' => 'Libur Kamis', 'start_time' => '09:00', 'end_time' => '17:00', 'late_tolerance_minutes' => 30, 'work_days' => [1, 2, 3, 5, 6, 7]]);
        $site = WorkSite::create(['code' => 'DPK', 'name' => 'Depok', 'latitude' => -6.4, 'longitude' => 106.8, 'geofence_radius_meters' => 200, 'is_active' => true]);
        $leaveType = DB::table('leave_types')->insertGetId(['code' => 'UJI', 'name' => 'Cuti uji', 'is_paid' => true, 'requires_attachment' => false, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);

        $this->actingAs(User::where('username', 'hr.demo')->firstOrFail());
        $this->get(route('hris.positions.index'))->assertOk()->assertDontSee('aria-label="Hapus Supervisor"', false);
        $this->delete(route('hris.positions.destroy', $spare))->assertForbidden();
        $this->delete(route('hris.work-shifts.destroy', $shift))->assertForbidden();

        $this->actingAs(User::where('username', 'admin.demo')->firstOrFail());
        $this->get(route('hris.positions.index'))->assertOk()->assertSee('aria-label="Hapus Supervisor"', false);
        $this->delete(route('hris.positions.destroy', $spare))->assertSessionHasNoErrors();
        $this->assertModelMissing($spare);
        $this->assertSame($coo->id, $below->fresh()->parent_id);
        $this->assertSame('Menghapus jabatan', ActivityLog::latest('id')->value('description'));
        $this->delete(route('hris.positions.destroy', Position::where('code', 'TEK-FTTH')->firstOrFail()))->assertSessionHasErrors('delete');

        $this->delete(route('hris.work-shifts.destroy', $shift))->assertSessionHasNoErrors();
        $this->assertModelMissing($shift);
        $this->delete(route('hris.work-shifts.destroy', WorkShift::where('is_default', true)->firstOrFail()))->assertSessionHasErrors('delete');
        $used = WorkShift::whereHas('employees')->where('is_default', false)->firstOrFail();
        $this->delete(route('hris.work-shifts.destroy', $used))->assertSessionHasErrors('delete');

        $this->delete(route('hris.work-sites.destroy', $site))->assertSessionHasNoErrors();
        $this->assertModelMissing($site);
        $visited = WorkSite::whereKey(DB::table('attendance_records')->whereNotNull('work_site_id')->value('work_site_id'))->firstOrFail();
        $this->delete(route('hris.work-sites.destroy', $visited))->assertSessionHasErrors('delete');

        $this->delete(route('hris.request-types.destroy', ['leave', $leaveType]))->assertSessionHasNoErrors();
        $this->assertFalse(DB::table('leave_types')->where('id', $leaveType)->exists());
        $usedType = DB::table('leave_requests')->value('leave_type_id');
        $this->delete(route('hris.request-types.destroy', ['leave', $usedType]))->assertSessionHasErrors('delete');
        $this->get(route('hris.request-types.index'))->assertOk();
    }

    public function test_hr_sets_sites_and_shift_from_the_employee_page(): void
    {
        $this->actingAs(User::where('username', 'hr.demo')->firstOrFail());
        $employee = Employee::where('employee_number', 'TSA-0012')->firstOrFail();
        $sites = WorkSite::whereIn('code', ['PKY', 'BGR'])->pluck('id')->all();
        $shift = WorkShift::create(['code' => 'L-RABU', 'name' => 'Libur Rabu', 'start_time' => '09:00', 'end_time' => '17:00', 'late_tolerance_minutes' => 30, 'work_days' => [1, 2, 4, 5, 6, 7]]);

        $this->get(route('hris.employees.show', $employee))->assertOk()->assertSee('Lokasi kerja')->assertSee('Jam kerja');
        $this->get(route('hris.employees.show', ['employee' => $employee, 'tab' => 'sites']))->assertOk()->assertSee('Simpan lokasi kerja');
        $this->get(route('hris.employees.show', ['employee' => $employee, 'tab' => 'shift']))->assertOk()->assertSee('Libur Rabu')->assertSee('toleransi 30 menit');

        $this->put(route('hris.employees.sites', $employee), ['work_site_ids' => $sites])->assertRedirect(route('hris.employees.show', ['employee' => $employee, 'tab' => 'sites']));
        $this->assertEqualsCanonicalizing($sites, $employee->currentSites()->pluck('work_sites.id')->all());
        $this->assertSame('Mengubah lokasi kerja karyawan', ActivityLog::latest('id')->value('description'));

        $this->put(route('hris.employees.shift', $employee), ['work_shift_id' => $shift->id])->assertSessionHasNoErrors();
        $this->assertSame($shift->id, $employee->fresh()->work_shift_id);
        $this->put(route('hris.employees.shift', $employee), ['work_shift_id' => ''])->assertSessionHasNoErrors();
        $this->assertNull($employee->fresh()->work_shift_id);

        $this->actingAs(User::where('username', 'karyawan.demo')->firstOrFail());
        $this->put(route('hris.employees.shift', $employee), ['work_shift_id' => $shift->id])->assertForbidden();
    }

    public function test_a_shift_can_be_set_with_one_day_off(): void
    {
        $shift = new WorkShift(['work_days' => [1, 2, 4, 5, 6, 7]]);
        $this->assertSame([3, 'Libur Rabu'], [$shift->dayOff(), $shift->dayRange()]);
        $this->assertSame([7, 'Sen–Sab'], [(new WorkShift(['work_days' => [1, 2, 3, 4, 5, 6]]))->dayOff(), (new WorkShift(['work_days' => [1, 2, 3, 4, 5, 6]]))->dayRange()]);
        $this->assertNull((new WorkShift(['work_days' => [1, 2, 3, 4, 5]]))->dayOff());

        $this->actingAs(User::where('username', 'hr.demo')->firstOrFail());
        $this->get(route('hris.work-shifts.index'))
            ->assertOk()
            ->assertSee('Libur 1 hari')
            ->assertSee('Libur Jumat')
            ->assertSee('Toleransi terlambat')
            ->assertSee('Absen masuk dibuka')
            ->assertSee('Batas absen masuk');
        $this->post(route('hris.work-shifts.store'), ['code' => 'LIBUR-JUMAT', 'name' => 'Libur Jumat', 'start_time' => '09:00', 'end_time' => '17:00', 'late_tolerance_minutes' => 30, 'work_days' => [1, 2, 3, 4, 6, 7], 'day_off' => 5])
            ->assertSessionHasNoErrors();
        $this->assertSame(5, WorkShift::where('code', 'LIBUR-JUMAT')->firstOrFail()->dayOff());

        $this->post(route('hris.work-shifts.store'), ['code' => 'JENDELA', 'name' => 'Jendela', 'start_time' => '08:00', 'end_time' => '16:00', 'late_tolerance_minutes' => 15, 'check_in_opens_minutes' => 60, 'check_in_closes_hours' => 2.5, 'work_days' => [1, 2, 3, 4, 5]])
            ->assertSessionHasNoErrors();
        $windowShift = WorkShift::where('code', 'JENDELA')->firstOrFail();
        $this->assertSame('07.00–10.30', $windowShift->checkInHours());
        $this->assertSame('07.00', $windowShift->checkInOpensTime());
        $this->assertSame('10.30', $windowShift->checkInClosesTime());
        $this->assertSame('2,5 jam', $windowShift->checkInClosesHoursLabel());
        $this->get(route('hris.work-shifts.index'))->assertOk()->assertSee('07.00')->assertSee('60 mnt sebelum')->assertSee('10.30')->assertSee('2,5 jam setelah');
        $this->post(route('hris.work-shifts.store'), ['code' => 'SEMPIT', 'name' => 'Sempit', 'start_time' => '08:00', 'end_time' => '16:00', 'late_tolerance_minutes' => 60, 'check_in_closes_hours' => 0.5, 'work_days' => [1]])
            ->assertSessionHasErrors('check_in_closes_hours');
    }

    public function test_resigned_employees_read_resign(): void
    {
        $this->actingAs(User::where('username', 'hr.demo')->firstOrFail());
        $employee = Employee::where('employee_number', 'TSA-0033')->firstOrFail();
        $employee->update(['employment_status' => 'resigned', 'end_date' => today()]);

        $this->assertSame('Resign', Employee::STATUSES['resigned']);
        $this->get(route('hris.employees.show', $employee))->assertOk()->assertSee('<b class="ml-1 text-danger">Resign</b>', false);
    }
}
