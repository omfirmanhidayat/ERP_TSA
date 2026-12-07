<?php

namespace Tests\Feature;

use App\Enums\AttendanceStatus;
use App\Models\AttendanceCorrection;
use App\Models\AttendanceRecord;
use App\Models\Employee;
use App\Models\Holiday;
use App\Models\User;
use App\Models\WorkShift;
use App\Models\WorkSite;
use App\Services\AttendanceBoard;
use App\Services\AttendanceRecorder;
use Carbon\CarbonImmutable;
use Database\Seeders\HrisReferenceSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AttendanceTest extends TestCase
{
    use RefreshDatabase;

    private WorkSite $site;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Storage::fake('local');
        $this->seed([RoleSeeder::class, HrisReferenceSeeder::class]);
        $this->site = WorkSite::create(['code' => 'A', 'name' => 'Gudang', 'latitude' => -6.2, 'longitude' => 106.8, 'geofence_radius_meters' => 100, 'is_active' => true]);
        $this->travelTo('2026-12-02 07:55:00');
    }

    public function test_check_in_and_out_inside_the_radius(): void
    {
        $employee = $this->employee('Karyawan');
        $this->actingAs($employee->user);

        $this->post('/hris/me/check-in', $this->position())->assertSessionHasNoErrors()->assertRedirect('/hris/me');
        $this->travelTo('2026-12-02 16:05:00');
        $this->post('/hris/me/check-out', $this->position())->assertSessionHasNoErrors();

        $record = $employee->attendance()->firstOrFail();
        $this->assertSame('present', $record->status);
        $this->assertSame(490, $record->workedMinutes());
        Storage::disk('local')->assertExists([$record->check_in_photo_path, $record->check_out_photo_path]);

        $this->post('/hris/me/check-in', $this->position())->assertSessionHasErrors('attendance');
        $this->assertSame(1, AttendanceRecord::count());
        $this->get(route('hris.attendance.photo', [$record, 'in']))->assertOk();
        $this->actingAs($this->employee('Karyawan')->user)->get(route('hris.attendance.photo', [$record, 'in']))->assertForbidden();
    }

    public function test_check_in_outside_the_radius_or_at_an_unassigned_site_is_rejected(): void
    {
        $employee = $this->employee('Karyawan');
        $other = WorkSite::create(['code' => 'B', 'name' => 'Lain', 'latitude' => -6.2, 'longitude' => 106.8, 'geofence_radius_meters' => 100, 'is_active' => true]);
        $this->actingAs($employee->user);

        $this->post('/hris/me/check-in', $this->position(['latitude' => -6.21]))->assertSessionHasErrors('location');
        $this->post('/hris/me/check-in', $this->position(['work_site_id' => $other->id]))->assertForbidden();
        $this->assertSame(0, AttendanceRecord::count());
    }

    public function test_check_in_is_only_open_inside_the_shift_window(): void
    {
        WorkShift::where('is_default', true)->update(['check_in_opens_minutes' => 30, 'check_in_closes_minutes' => 120]);
        $employee = $this->employee('Karyawan');
        $this->actingAs($employee->user);

        $this->travelTo('2026-12-02 07:00:00');
        $this->get('/hris/me')->assertOk()->assertSee('Absen masuk baru dibuka pukul 07.30.')->assertDontSee('data-clock', false);
        $this->post('/hris/me/check-in', $this->position())->assertSessionHasErrors('attendance');

        $this->travelTo('2026-12-02 10:01:00');
        $token = $this->postJson('/api/mobile/login', ['username' => $employee->user->username, 'password' => 'password', 'device_name' => 'Uji'])->json('access_token');
        $this->getJson('/api/mobile/attendance/today', ['Authorization' => "Bearer {$token}"])->assertJsonPath('check_in.open', false);
        $this->post('/hris/me/check-in', $this->position())->assertSessionHasErrors('attendance');
        $this->assertSame(0, AttendanceRecord::count());

        $this->travelTo('2026-12-02 09:30:00');
        $this->get('/hris/me')->assertSee('data-clock', false)->assertSee('07.30–10.00');
        $this->post('/hris/me/check-in', $this->position())->assertSessionHasNoErrors();
        $this->assertSame(1, AttendanceRecord::count());
    }

    public function test_lateness_counts_from_shift_start_once_tolerance_has_passed(): void
    {
        $employee = $this->employee('Karyawan');
        $recorder = app(AttendanceRecorder::class);

        $this->assertSame(['status' => 'present', 'late_minutes' => 0], $recorder->punctuality($employee, CarbonImmutable::parse('2026-12-02 08:10')));
        $this->assertSame(['status' => 'late', 'late_minutes' => 11], $recorder->punctuality($employee, CarbonImmutable::parse('2026-12-02 08:11')));
        $this->assertSame('present', $recorder->punctuality($employee, CarbonImmutable::parse('2026-12-06 10:00'))['status'], 'Minggu bukan hari kerja');
    }

    public function test_board_derives_the_status_of_days_without_a_record(): void
    {
        $employee = $this->employee('Karyawan', ['join_date' => '2026-11-24']);
        Holiday::create(['holiday_date' => '2026-11-27', 'name' => 'Libur bersama']);
        DB::table('leave_requests')->insert(['employee_id' => $employee->id, 'leave_type_id' => DB::table('leave_types')->value('id'), 'start_date' => '2026-11-30',
            'end_date' => '2026-11-30', 'requested_days' => 1, 'reason' => 'Acara keluarga', 'status' => 'approved', 'created_at' => now(), 'updated_at' => now()]);

        $days = app(AttendanceBoard::class)->build(collect([$employee]), CarbonImmutable::parse('2026-11-23'), CarbonImmutable::parse('2026-12-03'))[$employee->id];

        $this->assertNull($days['2026-11-23']->status, 'Belum bergabung');
        $this->assertSame(AttendanceStatus::Absent, $days['2026-11-24']->status);
        $this->assertSame(AttendanceStatus::Holiday, $days['2026-11-27']->status);
        $this->assertSame(AttendanceStatus::DayOff, $days['2026-11-29']->status);
        $this->assertSame(AttendanceStatus::Leave, $days['2026-11-30']->status);
        $this->assertSame(AttendanceStatus::Waiting, $days['2026-12-02']->status);
        $this->assertNull($days['2026-12-03']->status, 'Belum terjadi');
    }

    public function test_supervisor_approves_a_correction_and_the_record_follows(): void
    {
        $leader = $this->employee('Atasan');
        $member = $this->employee('Karyawan', ['manager_id' => $leader->id]);
        $request = ['work_date' => '2026-12-01', 'check_in_time' => '08:30', 'check_out_time' => '16:00', 'reason' => 'Lupa absen'];

        $this->actingAs($member->user)->post('/hris/me/corrections', $request)->assertSessionHasNoErrors();
        $this->post('/hris/me/corrections', $request)->assertSessionHasErrors('work_date');
        $correction = AttendanceCorrection::firstOrFail();

        $this->actingAs($leader->user)->post(route('hris.attendance.corrections.decide', $correction), ['action' => 'rejected'])->assertSessionHasErrors('review_note');
        $this->post(route('hris.attendance.corrections.decide', $correction), ['action' => 'approved'])->assertSessionHasNoErrors();

        $record = $member->attendance()->firstOrFail();
        $this->assertSame(['late', 30, '16:00'], [$record->status, $record->late_minutes, $record->check_out_at->format('H:i')]);
        $this->assertSame('approved', $correction->fresh()->status);
    }

    public function test_nobody_decides_their_own_or_another_teams_correction(): void
    {
        $hr = $this->employee('HR Admin');
        $leader = $this->employee('Atasan');
        $correction = AttendanceCorrection::create(['employee_id' => $hr->id, 'work_date' => '2026-12-01', 'check_in_time' => '08:00', 'reason' => 'Lupa absen', 'status' => 'pending']);

        foreach ([$hr, $leader] as $person) {
            $this->actingAs($person->user)->post(route('hris.attendance.corrections.decide', $correction), ['action' => 'approved'])->assertForbidden();
        }
        $this->actingAs($hr->user)->put(route('hris.attendance.update', [$hr, '2026-12-01']), ['check_in' => '08:00', 'notes' => 'Ubah sendiri'])->assertForbidden();
        $this->assertSame(0, AttendanceRecord::count());
    }

    public function test_hr_fills_in_attendance_by_hand_with_a_reason(): void
    {
        $hr = $this->employee('HR Admin');
        $employee = $this->employee('Karyawan');
        $url = route('hris.attendance.update', [$employee, '2026-12-01']);

        $this->actingAs($hr->user)->put($url, ['check_in' => '08:00', 'check_out' => '16:00'])->assertSessionHasErrors('notes');
        $this->put($url, ['check_in' => '08:00', 'check_out' => '16:00', 'notes' => 'HP rusak'])->assertSessionHasNoErrors();

        $record = $employee->attendance()->firstOrFail();
        $this->assertSame($hr->user_id, $record->edited_by);
        $this->get(route('hris.attendance.show', [$employee, '2026-12-01']), ['X-Panel' => '1'])
            ->assertOk()->assertSee('HP rusak')->assertSee($hr->user->name)->assertDontSee('<html', false);
    }

    public function test_mobile_check_in_follows_the_same_rules(): void
    {
        $employee = $this->employee('Karyawan');
        $token = $this->postJson('/api/mobile/login', ['username' => $employee->user->username, 'password' => 'password', 'device_name' => 'Uji'])->assertSuccessful()->json('access_token');
        $headers = ['Authorization' => "Bearer {$token}", 'Accept' => 'application/json'];

        $this->post('/api/mobile/attendance/check-in', $this->position(['longitude' => 106.9]), $headers)->assertUnprocessable();
        $this->travelTo('2026-12-02 08:25:00');
        $this->post('/api/mobile/attendance/check-in', $this->position(), $headers)->assertSuccessful();
        $this->assertSame(25, $employee->attendance()->firstOrFail()->late_minutes);

        $employee->update(['employment_status' => 'inactive']);
        $this->getJson('/api/mobile/me', $headers)->assertUnauthorized();
    }

    /** @param array<string, mixed> $attributes */
    private function employee(string $role, array $attributes = []): Employee
    {
        $number = Employee::count() + 1;
        $user = User::factory()->create(['username' => "orang{$number}", 'password' => 'password']);
        $user->assignRole($role);
        $employee = Employee::create([...['employee_number' => "T-{$number}", 'full_name' => "Orang {$number}", 'user_id' => $user->id,
            'employment_type' => 'permanent', 'employment_status' => 'active', 'join_date' => '2026-01-05'], ...$attributes]);
        $employee->workSites()->attach($this->site, ['effective_from' => '2026-01-05']);

        return $employee->setRelation('user', $user);
    }

    /**
     * @param  array<string, mixed>  $changes
     * @return array<string, mixed>
     */
    private function position(array $changes = []): array
    {
        return [...['work_site_id' => $this->site->id, 'latitude' => -6.2003, 'longitude' => 106.8, 'accuracy_meters' => 12,
            'photo' => UploadedFile::fake()->image('wajah.jpg', 200, 250)], ...$changes];
    }
}
