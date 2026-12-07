<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\AttendanceCorrection;
use App\Models\User;
use App\Services\AttendanceCorrections;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AttendanceCorrectionLimitTest extends TestCase
{
    use RefreshDatabase;

    private User $hr;

    private User $staff;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed(DemoSeeder::class);
        $this->hr = User::where('username', 'hr.demo')->firstOrFail();
        $this->staff = User::where('username', 'karyawan.demo')->firstOrFail();
        $this->staff->employee->update(['join_date' => today()->subYear()->toDateString()]);
        AttendanceCorrection::where('employee_id', $this->staff->employee->id)->delete();
    }

    public function test_hr_chooses_how_many_days_after_the_date_a_correction_may_be_asked(): void
    {
        $this->actingAs($this->hr)->get(route('hris.attendance.corrections'))->assertOk()->assertSee('Batas pengajuan koreksi')->assertSee('sampai H+31');

        $this->put(route('hris.attendance.corrections.settings'), ['correction_days' => 3])
            ->assertSessionHasNoErrors()->assertSessionHas('status', fn (string $status) => str_contains($status, 'H+3'));
        $this->assertSame(3, app(AttendanceCorrections::class)->days());
        $this->assertTrue(ActivityLog::where('description', 'Mengubah batas hari koreksi absensi')->exists());

        $this->put(route('hris.attendance.corrections.settings'), ['correction_days' => 7, 'correction_days_custom' => 10])->assertSessionHasNoErrors();
        $this->assertSame(10, app(AttendanceCorrections::class)->days());

        $this->put(route('hris.attendance.corrections.settings'), ['correction_days_custom' => 91])->assertSessionHasErrors(['correction_days' => 'Batas koreksi paling lama H+90.']);
        $this->put(route('hris.attendance.corrections.settings'), ['correction_days' => 0])->assertSessionHasErrors('correction_days');
        $this->assertSame(10, app(AttendanceCorrections::class)->days());

        $this->actingAs($this->staff)->put(route('hris.attendance.corrections.settings'), ['correction_days' => 1])->assertForbidden();
    }

    public function test_a_date_past_the_limit_cannot_be_corrected_on_the_web(): void
    {
        app(AttendanceCorrections::class)->saveDays(3);
        $correction = fn (int $daysAgo) => ['work_date' => today()->subDays($daysAgo)->toDateString(), 'check_in_time' => '08:00', 'check_out_time' => '17:00', 'reason' => 'Ponsel mati saat absen.'];

        $this->actingAs($this->staff)->get(route('hris.me'))->assertOk()->assertSee('Koreksi absen paling lambat H+3')
            ->assertSee('min="'.today()->subDays(3)->toDateString().'"', false);

        $this->post(route('hris.me.corrections.store'), $correction(4))
            ->assertSessionHasErrors(['work_date' => 'Tanggal ini sudah lewat batas koreksi. Koreksi absen paling lambat H+3, yaitu 3 hari setelah tanggal absen.']);
        $this->post(route('hris.me.corrections.store'), $correction(3))->assertSessionHasNoErrors();
        $this->assertSame(1, AttendanceCorrection::where('employee_id', $this->staff->employee->id)->count());
    }

    public function test_the_android_app_gets_the_limit_and_is_refused_past_it(): void
    {
        app(AttendanceCorrections::class)->saveDays(2);
        $token = $this->postJson('/api/mobile/login', ['username' => 'karyawan.demo', 'password' => DemoSeeder::PASSWORD, 'device_name' => 'Galaxy Uji'])->assertOk()->json('access_token');
        $headers = ['Authorization' => 'Bearer '.$token];

        $month = $this->getJson('/api/mobile/attendance', $headers)->assertOk()
            ->assertJsonPath('correctable_from', today()->subDays(2)->toDateString())
            ->assertJsonPath('correction_rule', 'Koreksi absen paling lambat H+2, yaitu 2 hari setelah tanggal absen.');
        foreach ($month->json('data') as $day) {
            if ($day['date'] < today()->subDays(2)->toDateString()) {
                $this->assertFalse($day['can_correct'], $day['date'].' should be past the limit');
            }
        }
        $this->getJson('/api/mobile/corrections', $headers)->assertOk()->assertJsonPath('correctable_from', today()->subDays(2)->toDateString());

        $this->postJson('/api/mobile/corrections', ['work_date' => today()->subDays(3)->toDateString(), 'check_in_time' => '08:00', 'check_out_time' => '17:00', 'reason' => 'Lupa absen pulang.'], $headers)
            ->assertUnprocessable()->assertJsonValidationErrors('work_date');
        $this->postJson('/api/mobile/corrections', ['work_date' => today()->subDays(2)->toDateString(), 'check_in_time' => '08:00', 'check_out_time' => '17:00', 'reason' => 'Lupa absen pulang.'], $headers)
            ->assertCreated();
    }
}
