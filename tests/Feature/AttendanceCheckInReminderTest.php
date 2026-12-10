<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\User;
use App\Models\WorkShift;
use Carbon\CarbonImmutable;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AttendanceCheckInReminderTest extends TestCase
{
    use RefreshDatabase;

    public function test_reminders_follow_each_shift_and_skip_checked_in_or_excused_employees_without_repeats(): void
    {
        $this->withoutVite();
        $this->seed(RoleSeeder::class);
        $this->travelTo(CarbonImmutable::parse('2026-12-09 09:00'));
        $leader = User::factory()->create()->assignRole('Atasan');
        $manager = $this->person('Atasan Uji', ['user_id' => $leader->id]);
        $shift = $this->shift('PAGI', 60, [3]);
        $lateShift = $this->shift('SIANG', 120, [3]);
        $employee = $this->person('Karyawan Belum Absen', ['manager_id' => $manager->id, 'work_shift_id' => $shift->id]);
        $later = $this->person('Karyawan Shift Berikutnya', ['manager_id' => $manager->id, 'work_shift_id' => $lateShift->id]);
        $present = $this->person('Karyawan Hadir', ['manager_id' => $manager->id, 'work_shift_id' => $shift->id]);
        $leave = $this->person('Karyawan Cuti', ['manager_id' => $manager->id, 'work_shift_id' => $shift->id]);
        $permit = $this->person('Karyawan Izin', ['manager_id' => $manager->id, 'work_shift_id' => $shift->id]);
        $this->person('Karyawan Libur', ['manager_id' => $manager->id, 'work_shift_id' => $this->shift('LIBUR', 60, [1])->id]);
        $this->person('Karyawan Tanpa Batas', ['manager_id' => $manager->id, 'work_shift_id' => $this->shift('BEBAS', null, [3])->id]);
        $this->person('Karyawan Tanpa Atasan', ['work_shift_id' => $shift->id]);
        DB::table('attendance_records')->insert(['employee_id' => $present->id, 'work_date' => today(), 'check_in_at' => '2026-12-09 08:00:00']);
        $leaveType = DB::table('leave_types')->insertGetId(['code' => 'CUTI-UJI', 'name' => 'Cuti Uji']);
        DB::table('leave_requests')->insert([
            'employee_id' => $leave->id, 'leave_type_id' => $leaveType, 'start_date' => today(), 'end_date' => today(),
            'requested_days' => 1, 'status' => 'approved', 'reason' => 'Uji cuti',
        ]);
        $permitType = DB::table('permit_types')->insertGetId(['code' => 'IZIN-UJI', 'name' => 'Izin Uji']);
        DB::table('permit_requests')->insert([
            'employee_id' => $permit->id, 'permit_type_id' => $permitType, 'starts_at' => today(),
            'status' => 'approved', 'reason' => 'Uji izin',
        ]);

        $this->artisan('hris:notify-missing-checkins')->assertSuccessful();
        $this->assertDatabaseCount('attendance_check_in_reminders', 0);
        $this->travel(1)->minute();
        $this->artisan('hris:notify-missing-checkins')->assertSuccessful();
        $this->artisan('hris:notify-missing-checkins')->assertSuccessful();
        $this->assertDatabaseCount('attendance_check_in_reminders', 1);
        $this->assertDatabaseHas('attendance_check_in_reminders', ['employee_id' => $employee->id]);
        $notice = $leader->notifications()->sole()->data;
        $this->assertSame('team', $notice['target']);
        $this->assertStringContainsString($employee->full_name, $notice['body']);
        $this->actingAs($leader)->get(route('hris.attendance.index'))->assertOk()->assertSee('1 anggota tim melewati batas absen masuk.');

        $this->travel(1)->hour();
        $this->artisan('hris:notify-missing-checkins')->assertSuccessful();
        $this->assertDatabaseCount('attendance_check_in_reminders', 2);
        $this->assertDatabaseHas('attendance_check_in_reminders', ['employee_id' => $later->id]);
        $this->assertSame(2, $leader->notifications()->count());
    }

    private function person(string $name, array $data = []): Employee
    {
        return Employee::create($data + [
            'employee_number' => fake()->unique()->bothify('UJI-####'), 'full_name' => $name,
            'employment_type' => 'permanent', 'employment_status' => 'active', 'join_date' => today()->subMonth(),
        ]);
    }

    private function shift(string $code, ?int $close, array $days): WorkShift
    {
        return WorkShift::create([
            'code' => $code, 'name' => $code, 'start_time' => '08:00', 'end_time' => '17:00',
            'check_in_closes_minutes' => $close, 'work_days' => $days, 'is_active' => true,
        ]);
    }
}
