<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\AttendanceRecord;
use App\Models\Employee;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;
use ZipArchive;

class SuperuserDataArchiveTest extends TestCase
{
    use RefreshDatabase;

    private User $super;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Storage::fake('local');
        $this->seed(DemoSeeder::class);
        $this->super = User::factory()->create(['username' => 'super.arsip']);
        $this->super->assignRole('Super Admin');
    }

    public function test_attendance_older_than_the_chosen_months_moves_into_a_zip_with_its_photos(): void
    {
        [$old, $recent] = $this->attendance();
        $before = AttendanceRecord::count();

        $this->actingAs($this->super)->get('/superuser/data-archive?months=3')->assertOk()
            ->assertSee('Lebih dari 1 bulan')->assertSee('Lebih dari 3 bulan')->assertSee('Belum ada file arsip');

        $response = $this->post('/superuser/data-archive', ['months' => 3, 'datasets' => ['attendance']])->assertSessionHasNoErrors();
        $response->assertRedirect(route('superuser.data-archive', ['months' => 3]));
        $response->assertSessionHas('status', fn (string $status): bool => str_contains($status, 'absensi') && str_contains($status, '1 foto'));

        $this->assertModelMissing($old);
        $this->assertModelExists($recent);
        $this->assertSame($before - 1, AttendanceRecord::count());
        Storage::disk('local')->assertMissing('attendance/T1/old-in.jpg');
        Storage::disk('local')->assertExists('attendance/T1/recent-in.jpg');

        $files = Storage::disk('local')->files('data-archives');
        $this->assertCount(1, $files);
        $zip = new ZipArchive;
        $this->assertTrue($zip->open(Storage::disk('local')->path($files[0])));
        $this->assertStringContainsString((string) $old->id, $zip->getFromName('attendance.csv'));
        $this->assertSame(str_repeat('x', 2048), $zip->getFromName('foto-absen/attendance/T1/old-in.jpg'));
        $this->assertFalse($zip->locateName('activity.csv'));
        $zip->close();

        $name = basename($files[0]);
        $this->assertMatchesRegularExpression('/^arsip-\d{8}-\d{6}-3bln\.zip$/', $name);
        $this->get('/superuser/data-archive')->assertSee($name);
        $this->get(route('superuser.data-archive.download', $name))->assertOk()->assertDownload($name);
        $this->assertTrue(ActivityLog::where('description', 'Mengarsipkan data lama ke file ZIP')->exists());

        $this->delete(route('superuser.data-archive.destroy', $name))->assertSessionHas('status');
        Storage::disk('local')->assertMissing($files[0]);
    }

    public function test_a_custom_number_of_months_keeps_newer_rows(): void
    {
        [$old, $recent] = $this->attendance();

        $this->actingAs($this->super)->post('/superuser/data-archive', ['months' => 7, 'datasets' => ['attendance']])
            ->assertSessionHas('status', 'Tidak ada data yang lebih dari 7 bulan. Tidak ada arsip yang dibuat.');
        $this->assertModelExists($old);
        $this->assertSame([], Storage::disk('local')->files('data-archives'));

        $this->post('/superuser/data-archive', ['months' => 5, 'datasets' => ['attendance']])->assertSessionHasNoErrors();
        $this->assertModelMissing($old);
        $this->assertModelExists($recent);
    }

    public function test_old_activity_logs_and_notifications_are_archived_together(): void
    {
        $oldLog = ActivityLog::create(['actor' => 'Uji', 'event' => 'update', 'module' => 'system', 'description' => 'Log lama untuk arsip', 'created_at' => now()->subMonths(2)]);
        $newLog = ActivityLog::create(['actor' => 'Uji', 'event' => 'update', 'module' => 'system', 'description' => 'Log baru', 'created_at' => now()->subDays(5)]);
        $oldNotice = (string) Str::uuid();
        DB::table('notifications')->insert([
            ['id' => $oldNotice, 'type' => 'uji', 'notifiable_type' => User::class, 'notifiable_id' => $this->super->id, 'data' => '{"title":"Lama"}', 'created_at' => now()->subMonths(2), 'updated_at' => now()->subMonths(2)],
            ['id' => (string) Str::uuid(), 'type' => 'uji', 'notifiable_type' => User::class, 'notifiable_id' => $this->super->id, 'data' => '{"title":"Baru"}', 'created_at' => now(), 'updated_at' => now()],
        ]);

        $this->actingAs($this->super)->post('/superuser/data-archive', ['months' => 1, 'datasets' => ['activity', 'notifications']])->assertSessionHasNoErrors();

        $this->assertModelMissing($oldLog);
        $this->assertModelExists($newLog);
        $this->assertFalse(DB::table('notifications')->where('id', $oldNotice)->exists());
        $this->assertTrue(DB::table('notifications')->where('type', 'uji')->exists());
        $zip = new ZipArchive;
        $zip->open(Storage::disk('local')->path(Storage::disk('local')->files('data-archives')[0]));
        $this->assertStringContainsString('Log lama untuk arsip', $zip->getFromName('activity.csv'));
        $this->assertStringContainsString($oldNotice, $zip->getFromName('notifications.csv'));
        $this->assertFalse($zip->locateName('attendance.csv'));
        $zip->close();
    }

    public function test_the_request_is_checked_and_only_superusers_may_archive(): void
    {
        $this->actingAs($this->super)->post('/superuser/data-archive', ['months' => 0, 'datasets' => ['attendance']])->assertSessionHasErrors('months');
        $this->post('/superuser/data-archive', ['months' => 3, 'datasets' => []])->assertSessionHasErrors('datasets');
        $this->post('/superuser/data-archive', ['months' => 3, 'datasets' => ['accounting_journals']])->assertSessionHasErrors('datasets.0');
        $this->get('/superuser/data-archive/arsip-20260101-000000-3bln.zip')->assertNotFound();

        $staff = User::factory()->create();
        $this->actingAs($staff)->get('/superuser/data-archive')->assertForbidden();
        $this->post('/superuser/data-archive', ['months' => 1, 'datasets' => ['attendance']])->assertForbidden();
    }

    /** @return array{AttendanceRecord, AttendanceRecord} one record six months old with a selfie, one from last week */
    private function attendance(): array
    {
        $employee = Employee::where('employment_status', 'active')->firstOrFail();
        AttendanceRecord::query()->delete();
        Storage::disk('local')->put('attendance/T1/old-in.jpg', str_repeat('x', 2048));
        Storage::disk('local')->put('attendance/T1/recent-in.jpg', str_repeat('y', 2048));
        $old = AttendanceRecord::create(['employee_id' => $employee->id, 'work_date' => today()->subMonths(6)->toDateString(), 'check_in_at' => today()->subMonths(6)->setTime(8, 0), 'check_in_photo_path' => 'attendance/T1/old-in.jpg', 'status' => 'present']);
        $recent = AttendanceRecord::create(['employee_id' => $employee->id, 'work_date' => today()->subDays(7)->toDateString(), 'check_in_at' => today()->subDays(7)->setTime(8, 0), 'check_in_photo_path' => 'attendance/T1/recent-in.jpg', 'status' => 'present']);

        return [$old, $recent];
    }
}
