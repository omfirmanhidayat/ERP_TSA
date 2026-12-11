<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\AttendanceRecord;
use App\Models\Employee;
use App\Models\User;
use App\Services\AttendancePhotoCleaner;
use App\Services\Branding;
use App\Services\MobileAppRelease;
use App\Services\MobileMenu;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SuperuserSystemTest extends TestCase
{
    use RefreshDatabase;

    private User $super;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Storage::fake('local');
        $this->seed(DemoSeeder::class);
        $this->super = User::factory()->create(['username' => 'super.sistem']);
        $this->super->assignRole('Super Admin');
    }

    public function test_every_installed_module_is_listed_and_switching_one_off_closes_it(): void
    {
        $this->actingAs($this->super)->get('/superuser/modules')->assertOk()
            ->assertSee('HRIS')->assertSee('Aset')->assertSee('Inventory')->assertSee('Laporan')->assertSee('Project')->assertSee('modul inti');
        $this->get(route('asset.index'))->assertOk();

        $this->put('/superuser/modules', ['modules' => ['report', 'inventory', 'accounting', 'project']])->assertSessionHas('status', 'Dinonaktifkan: Aset.');
        $this->get(route('asset.index'))->assertForbidden()->assertSee('Modul Aset sedang dinonaktifkan oleh superuser.');
        $this->get(route('report.index'))->assertOk();
        $this->get('/superuser')->assertOk()->assertDontSee('href="'.route('asset.index').'"', false);
        $this->assertNotContains('asset', array_column(app(MobileMenu::class)->for($this->super), 'key'));
        $this->assertTrue(ActivityLog::where('description', 'Mengubah modul yang aktif')->exists());

        $this->put('/superuser/modules', ['modules' => ['asset', 'report', 'inventory', 'accounting', 'project']])->assertSessionHas('status', 'Diaktifkan: Aset.');
        $this->get(route('asset.index'))->assertOk();
    }

    public function test_the_core_module_cannot_be_switched_off(): void
    {
        $this->actingAs($this->super)->put('/superuser/modules', ['modules' => []])->assertSessionHasNoErrors();
        $this->get(route('hris.index'))->assertOk();
        $this->put('/superuser/modules', ['modules' => ['bukan-modul']])->assertSessionHasErrors('modules.0');
    }

    public function test_the_android_asset_api_closes_with_the_module(): void
    {
        $token = $this->postJson('/api/mobile/login', ['username' => 'karyawan.demo', 'password' => DemoSeeder::PASSWORD, 'device_name' => 'Galaxy Uji'])->assertOk()->json('access_token');
        $headers = ['Authorization' => 'Bearer '.$token];
        $this->getJson('/api/mobile/assets', $headers)->assertOk();

        app(Branding::class)->save(['modules_disabled' => 'asset']);
        $this->getJson('/api/mobile/assets', $headers)->assertForbidden()->assertJson(['message' => 'Modul Aset sedang dinonaktifkan oleh superuser.']);
        $this->getJson('/api/mobile/me', $headers)->assertOk();
    }

    public function test_old_attendance_photos_are_removed_but_the_attendance_stays(): void
    {
        [$old, $recent] = $this->attendanceWithPhotos();

        $this->actingAs($this->super)->get('/superuser/attendance-photos')->assertOk()->assertSee('Hapus foto yang lebih dari 30 hari');
        $this->put('/superuser/attendance-photos', ['days' => '60'])->assertSessionHasNoErrors();
        $this->assertSame(60, app(AttendancePhotoCleaner::class)->days());

        $this->artisan('hris:prune-attendance-photos')->expectsOutputToContain('2 foto absen dari 1 catatan kehadiran lebih dari 60 hari dihapus')->assertSuccessful();

        Storage::disk('local')->assertMissing('attendance/T1/old-in.jpg');
        Storage::disk('local')->assertExists('attendance/T1/recent-in.jpg');
        $this->assertNull($old->fresh()->check_in_photo_path);
        $this->assertNotNull($old->fresh()->check_in_at);
        $this->assertSame('attendance/T1/recent-in.jpg', $recent->fresh()->check_in_photo_path);
        $this->get('/superuser/attendance-photos')->assertSee('2 foto lebih dari 60 hari dihapus');
    }

    public function test_photos_can_be_removed_now_and_the_schedule_can_be_switched_off(): void
    {
        [, $recent] = $this->attendanceWithPhotos();

        $this->actingAs($this->super)->post('/superuser/attendance-photos/prune', ['days' => 30])
            ->assertSessionHas('status', fn (string $status) => str_starts_with($status, '3 foto absen dari 2 catatan kehadiran dihapus'));
        $this->assertNull($recent->fresh()->check_in_photo_path);
        $this->assertTrue(ActivityLog::where('description', 'Menghapus foto absen lama')->exists());

        $this->put('/superuser/attendance-photos', ['days' => 'off'])->assertSessionHasNoErrors();
        $this->assertNull(app(AttendancePhotoCleaner::class)->days());
        $this->artisan('hris:prune-attendance-photos')->expectsOutputToContain('tidak diaktifkan')->assertSuccessful();
        $this->put('/superuser/attendance-photos', ['days' => '45'])->assertSessionHasErrors('days');
    }

    public function test_an_apk_sent_in_pieces_is_published_and_downloaded_by_any_signed_in_user(): void
    {
        $apk = 'PK'.str_repeat('A', MobileAppRelease::CHUNK_BYTES + 500);
        $pieces = str_split($apk, MobileAppRelease::CHUNK_BYTES);

        $this->actingAs($this->super)->get('/superuser/mobile-app')->assertOk()->assertSee('Belum ada aplikasi yang diunggah');
        foreach ($pieces as $index => $piece) {
            $this->postJson('/superuser/mobile-app/chunk', ['upload' => 'unggah-uji-1', 'index' => $index, 'chunk' => UploadedFile::fake()->createWithContent('chunk.bin', $piece)])
                ->assertOk()->assertJson(['received' => strlen(implode('', array_slice($pieces, 0, $index + 1)))]);
        }
        $this->post('/superuser/mobile-app', ['source' => 'upload', 'upload' => 'unggah-uji-1', 'version' => '0.9.0', 'notes' => 'Latar chat baru'])
            ->assertSessionHasNoErrors()->assertSessionHas('status', 'Aplikasi Android versi 0.9.0 siap diunduh.');
        $this->assertTrue(ActivityLog::where('description', 'Menerbitkan aplikasi Android')->exists());
        $this->assertFalse(ActivityLog::where('description', 'like', '%chunk%')->exists());

        $this->get('/superuser/mobile-app')->assertSee('Versi 0.9.0')->assertSee('Latar chat baru');
        $employee = User::where('username', 'karyawan.demo')->firstOrFail();
        $this->actingAs($employee)->get('/hris/me')->assertSee('Unduh aplikasi Android');
        $download = $this->get(route('mobile-app.download'))->assertOk()->assertDownload('si-kocak-0.9.0.apk');
        $this->assertSame('application/vnd.android.package-archive', $download->headers->get('Content-Type'));
        $this->assertSame(strlen($apk), (int) $download->headers->get('Content-Length'));

        $this->actingAs($this->super)->delete('/superuser/mobile-app')->assertSessionHasNoErrors();
        $this->get(route('mobile-app.download'))->assertNotFound();
        $this->assertSame([], Storage::disk('local')->files(MobileAppRelease::DIRECTORY));
    }

    public function test_the_release_is_pushed_to_every_active_account_and_the_android_app_downloads_it(): void
    {
        $this->actingAs($this->super)->post('/superuser/mobile-app/announce')->assertSessionHasErrors('announce');

        $this->postJson('/superuser/mobile-app/chunk', ['upload' => 'unggah-uji-4', 'index' => 0, 'chunk' => UploadedFile::fake()->createWithContent('chunk.bin', 'PK-apk-uji')])->assertOk();
        $this->post('/superuser/mobile-app', ['source' => 'upload', 'upload' => 'unggah-uji-4', 'version' => '0.9.1'])->assertSessionHasNoErrors();

        $resigned = Employee::where('employment_status', 'active')->whereNotNull('user_id')->firstOrFail();
        $resigned->update(['employment_status' => 'resigned']);
        $this->post('/superuser/mobile-app/announce', ['message' => 'Perbaikan absen dan chat.'])
            ->assertSessionHas('status', fn (string $status) => str_starts_with($status, 'Notifikasi pembaruan versi 0.9.1 dikirim ke '));
        $this->assertTrue(ActivityLog::where('description', 'Mengirim notifikasi pembaruan aplikasi Android')->exists());
        $this->get('/superuser/mobile-app')->assertSee('Kirim ulang notifikasi');

        $this->assertFalse($resigned->user->notifications()->where('data->target', 'app_update')->exists());
        $employee = User::where('username', 'karyawan.demo')->firstOrFail();
        $notice = $employee->notifications()->where('data->target', 'app_update')->firstOrFail();
        $this->assertSame(['title' => 'Aplikasi SI KOCAK versi 0.9.1 tersedia', 'body' => 'Perbaikan absen dan chat.', 'target' => 'app_update', 'url' => route('mobile-app.download')], $notice->data);

        $this->actingAs($employee)->get(route('notifications.open', $notice->id))->assertRedirect(route('mobile-app.download'));

        $token = $this->postJson('/api/mobile/login', ['username' => 'karyawan.demo', 'password' => DemoSeeder::PASSWORD, 'device_name' => 'Galaxy Uji'])->assertOk()->json('access_token');
        $headers = ['Authorization' => 'Bearer '.$token];
        $this->assertContains('app_update', $this->getJson('/api/mobile/notifications', $headers)->assertOk()->json('data.*.target'));
        $this->getJson('/api/mobile/app-update', $headers)->assertOk()->assertJsonPath('data.version', '0.9.1')->assertJsonPath('data.bytes', 10);
        $this->get('/api/mobile/app-update/download', $headers)->assertOk()->assertHeader('Content-Type', 'application/vnd.android.package-archive');
        $this->getJson('/api/mobile/app-update')->assertUnauthorized();
    }

    public function test_a_file_that_is_not_an_apk_or_arrives_out_of_order_is_refused(): void
    {
        $this->actingAs($this->super)->postJson('/superuser/mobile-app/chunk', ['upload' => 'unggah-uji-2', 'index' => 0, 'chunk' => UploadedFile::fake()->createWithContent('chunk.bin', 'bukan apk')])->assertOk();
        $this->post('/superuser/mobile-app', ['source' => 'upload', 'upload' => 'unggah-uji-2', 'version' => '1.0'])->assertSessionHasErrors(['file' => 'Berkas ini bukan APK Android.']);

        $this->postJson('/superuser/mobile-app/chunk', ['upload' => 'unggah-uji-3', 'index' => 0, 'chunk' => UploadedFile::fake()->createWithContent('chunk.bin', 'PK')])->assertOk();
        $this->postJson('/superuser/mobile-app/chunk', ['upload' => 'unggah-uji-3', 'index' => 2, 'chunk' => UploadedFile::fake()->createWithContent('chunk.bin', 'x')])->assertUnprocessable()->assertJsonValidationErrors('file');
        $this->post('/superuser/mobile-app', ['source' => 'upload', 'upload' => 'unggah-uji-3'])->assertSessionHasErrors(['version' => 'Isi nomor versi aplikasi.']);
        $this->assertNull(app(MobileAppRelease::class)->current());
    }

    public function test_only_the_super_admin_manages_these_pages(): void
    {
        $hr = User::where('username', 'hr.demo')->firstOrFail();
        foreach (['/superuser/modules', '/superuser/attendance-photos', '/superuser/mobile-app'] as $page) {
            $this->actingAs($hr)->get($page)->assertForbidden();
        }
        $this->put('/superuser/modules', ['modules' => []])->assertForbidden();
        $this->post('/superuser/attendance-photos/prune', ['days' => 30])->assertForbidden();
        $this->post('/superuser/mobile-app/branding', ['mobile_app_name' => 'Bukan Akses'])->assertForbidden();
        $this->delete('/superuser/mobile-app/logo/light')->assertForbidden();
        auth()->logout();
        $this->get(route('mobile-app.download'))->assertRedirect(route('login'));
    }

    public function test_android_app_name_and_logos_can_be_configured_from_superuser_portal(): void
    {
        $this->getJson('/api/mobile/branding')
            ->assertOk()
            ->assertJsonPath('data.app_name', 'SI KOCAK')
            ->assertJsonPath('data.logo_light_version', null)
            ->assertJsonPath('data.logo_dark_version', null);

        $this->get('/api/mobile/branding/logo/light')->assertNotFound();

        $light = UploadedFile::fake()->image('android-light.png', 240, 240);
        $dark = UploadedFile::fake()->image('android-dark.png', 240, 240);

        $this->actingAs($this->super)->post('/superuser/mobile-app/branding', [
            'mobile_app_name' => 'TRIVOHUB Mobile',
            'mobile_app_logo_light' => $light,
            'mobile_app_logo_dark' => $dark,
        ])->assertSessionHasNoErrors()->assertSessionHas('status', 'Nama dan logo aplikasi Android disimpan. Perubahan otomatis tampil saat aplikasi dibuka.');

        $this->assertTrue(ActivityLog::where('description', 'Mengubah nama dan logo aplikasi Android')->exists());

        $brand = app(Branding::class);
        $this->assertSame('TRIVOHUB Mobile', $brand->mobileAppName());
        $this->assertTrue($brand->hasMobileAppLogo(false));
        $this->assertTrue($brand->hasMobileAppLogo(true));

        $this->get('/superuser/mobile-app')->assertOk()->assertSee('TRIVOHUB Mobile');
        $this->get('/branding/mobile-logo/light')->assertOk();
        $this->get('/branding/mobile-logo/dark')->assertOk();

        auth()->logout();
        $branding = $this->getJson('/api/mobile/branding')
            ->assertOk()
            ->assertJsonPath('data.app_name', 'TRIVOHUB Mobile')
            ->json('data');
        $this->assertNotNull($branding['logo_light_version']);
        $this->assertNotNull($branding['logo_dark_version']);
        $this->get('/api/mobile/branding/logo/light')->assertOk();
        $this->get('/api/mobile/branding/logo/dark')->assertOk();

        $this->actingAs($this->super)->postJson('/superuser/mobile-app/chunk', [
            'upload' => 'unggah-branding-1',
            'index' => 0,
            'chunk' => UploadedFile::fake()->createWithContent('chunk.bin', 'PK-apk-uji'),
        ])->assertOk();
        $this->post('/superuser/mobile-app', ['source' => 'upload', 'upload' => 'unggah-branding-1', 'version' => '0.8.7'])->assertSessionHasNoErrors();
        $this->post('/superuser/mobile-app/announce')->assertSessionHasNoErrors();

        $employee = User::where('username', 'karyawan.demo')->firstOrFail();
        $notice = $employee->notifications()->where('data->target', 'app_update')->latest()->firstOrFail();
        $this->assertSame('Aplikasi TRIVOHUB Mobile versi 0.8.7 tersedia', $notice->data['title']);
        $this->actingAs($employee)->get(route('mobile-app.download'))->assertOk()->assertDownload('trivohub-mobile-0.8.7.apk');

        $this->actingAs($this->super)->delete('/superuser/mobile-app/logo/dark')->assertSessionHasNoErrors();
        $this->assertTrue(ActivityLog::where('description', 'Menghapus logo aplikasi Android')->exists());
        $this->assertFalse(app(Branding::class)->hasMobileAppLogo(true));

        $this->actingAs($this->super)->delete('/superuser/mobile-app/logo/light')->assertSessionHasNoErrors();
        auth()->logout();
        $this->get('/api/mobile/branding/logo/light')->assertNotFound();
    }

    /** @return array{0: AttendanceRecord, 1: AttendanceRecord} one record from 70 days ago and one from 40 days ago */
    private function attendanceWithPhotos(): array
    {
        $employee = Employee::where('employment_status', 'active')->firstOrFail();
        AttendanceRecord::where('employee_id', $employee->id)->delete();
        AttendanceRecord::whereNotNull('check_in_photo_path')->orWhereNotNull('check_out_photo_path')->update(['check_in_photo_path' => null, 'check_out_photo_path' => null]);
        foreach (['old-in', 'old-out', 'recent-in'] as $name) {
            Storage::disk('local')->put("attendance/T1/{$name}.jpg", str_repeat('x', 2048));
        }
        $old = AttendanceRecord::create(['employee_id' => $employee->id, 'work_date' => today()->subDays(70)->toDateString(), 'check_in_at' => today()->subDays(70)->setTime(8, 0), 'check_in_photo_path' => 'attendance/T1/old-in.jpg', 'check_out_photo_path' => 'attendance/T1/old-out.jpg', 'status' => 'present']);
        $recent = AttendanceRecord::create(['employee_id' => $employee->id, 'work_date' => today()->subDays(40)->toDateString(), 'check_in_at' => today()->subDays(40)->setTime(8, 0), 'check_in_photo_path' => 'attendance/T1/recent-in.jpg', 'status' => 'present']);

        return [$old, $recent];
    }
}
