<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Volt\Volt;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ActivityLogTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->travelTo('2026-12-05 10:00:00');
        $this->seed(DemoSeeder::class);
    }

    public function test_only_the_super_admin_opens_the_activity_log(): void
    {
        $this->actingAs($this->user('admin.demo'))->get(route('superuser.activity'))->assertOk()->assertSee('Log aktivitas')->assertSee('Portal superuser');
        $this->get('/report/activity')->assertRedirect('/superuser/activity');
        $this->actingAs($this->user('admin.demo'))->get(route('hris.index'))->assertSee('href="'.route('report.index').'"', false);

        $cfo = $this->user('finance.demo');
        $cfo->syncRoles(['CFO']);
        Role::findByName('CFO')->givePermissionTo('access.manage');
        foreach ([$cfo->fresh(), $this->user('hr.demo'), $this->user('karyawan.demo')] as $user) {
            $this->actingAs($user)->get(route('superuser.activity'))->assertForbidden();
            $this->actingAs($user)->get(route('superuser.activity.export'))->assertForbidden();
            $this->actingAs($user)->get(route('access.index'))->assertDontSee(route('superuser.activity'), false);
        }
    }

    public function test_logging_in_and_out_on_the_web_is_recorded(): void
    {
        Volt::test('pages.auth.login')->set('form.username', 'hr.demo')->set('form.password', 'salah')->call('login');
        Volt::test('pages.auth.login')->set('form.username', 'tidak.ada')->set('form.password', 'salah')->call('login');
        Volt::test('pages.auth.login')->set('form.username', 'hr.demo')->set('form.password', DemoSeeder::PASSWORD)->call('login')->assertHasNoErrors();
        $this->post(route('logout'));

        $hr = $this->user('hr.demo');
        $this->assertSame(['login_failed', 'login_failed', 'login', 'logout'], ActivityLog::orderBy('id')->pluck('event')->all());
        $this->assertSame([$hr->id, null, $hr->id, $hr->id], ActivityLog::orderBy('id')->pluck('user_id')->all());
        $this->assertSame('Username tidak.ada', ActivityLog::where('actor', 'tidak.ada')->value('subject'));
        $this->assertSame('Masuk ke web', ActivityLog::where('event', 'login')->value('description'));
        $this->assertStringNotContainsString(DemoSeeder::PASSWORD, ActivityLog::all()->toJson());
    }

    public function test_changes_on_the_web_are_recorded_with_what_was_filled_in(): void
    {
        $admin = $this->user('admin.demo');
        $finance = $this->user('finance.demo');
        $this->actingAs($admin)->put(route('access.accounts.update', $finance), ['roles' => ['Bukan role']])->assertSessionHasErrors();
        $this->assertSame(0, ActivityLog::count());

        $this->actingAs($admin)->put(route('access.accounts.update', $finance), ['roles' => ['CFO']])->assertSessionHasNoErrors();
        $log = ActivityLog::sole();
        $this->assertSame(['update', 'access', 'Mengubah role akun', $finance->name, 'web', $admin->id], [$log->event, $log->module, $log->description, $log->subject, $log->channel, $log->user_id]);
        $this->assertSame(['roles.0' => 'CFO'], $log->properties);
        $this->assertNotNull($log->result);

        $this->actingAs($admin)->put(route('account.password.update'), ['current_password' => DemoSeeder::PASSWORD, 'password' => 'BaruSekali1', 'password_confirmation' => 'BaruSekali1'])->assertSessionHasNoErrors();
        $changed = ActivityLog::latest('id')->first();
        $this->assertSame('Mengganti password', $changed->description);
        $this->assertNull($changed->properties);
        $this->assertStringNotContainsString('BaruSekali1', ActivityLog::all()->toJson());

        $this->actingAs($admin)->post(route('notifications.read'));
        $this->assertSame(2, ActivityLog::count());
    }

    public function test_the_app_is_recorded_too(): void
    {
        $this->postJson('/api/mobile/login', ['username' => 'karyawan.demo', 'password' => 'salah'])->assertUnprocessable();
        $token = $this->postJson('/api/mobile/login', ['username' => 'karyawan.demo', 'password' => DemoSeeder::PASSWORD, 'device_name' => 'Galaxy Uji'])->assertOk()->json('access_token');
        $headers = ['Authorization' => 'Bearer '.$token];
        $this->postJson('/api/mobile/password', ['current_password' => 'salah', 'password' => 'BaruSekali1', 'password_confirmation' => 'BaruSekali1'], $headers)->assertUnprocessable();
        $this->postJson('/api/mobile/notifications/read', [], $headers)->assertOk();
        $this->postJson('/api/mobile/logout', [], $headers)->assertOk();

        $logs = ActivityLog::orderBy('id')->get();
        $this->assertSame(['login_failed', 'login', 'logout'], $logs->pluck('event')->all());
        $this->assertSame(['app'], $logs->pluck('channel')->unique()->values()->all());
        $this->assertSame('Masuk lewat aplikasi Android', $logs[1]->description);
        $this->assertSame(['perangkat' => 'Galaxy Uji'], $logs[1]->properties);
    }

    public function test_the_report_filters_and_downloads(): void
    {
        $admin = $this->user('admin.demo');
        $this->actingAs($admin)->put(route('access.accounts.update', $this->user('finance.demo')), ['roles' => ['CFO']]);
        ActivityLog::create(['user_id' => null, 'actor' => 'penyusup', 'event' => 'login_failed', 'module' => 'account', 'description' => 'Gagal masuk', 'subject' => 'Username penyusup', 'channel' => 'web', 'ip_address' => '10.0.0.9', 'created_at' => now()]);

        $this->get(route('superuser.activity'))->assertOk()->assertSee('Mengubah role akun')->assertSee('penyusup')->assertSee('10.0.0.9');
        $this->get(route('superuser.activity', ['event' => 'login_failed']))->assertOk()->assertSee('penyusup')->assertDontSee('Mengubah role akun');
        $this->get(route('superuser.activity', ['q' => 'role akun']))->assertOk()->assertSee('Mengubah role akun')->assertDontSee('10.0.0.9');
        $this->get(route('superuser.activity', ['from' => '2026-12-06']))->assertOk()->assertSee('Belum ada aktivitas yang cocok');
        $this->get(route('superuser.activity.export'))->assertOk()->assertDownload('log-aktivitas-2026-12-05.xlsx');
    }

    private function user(string $username): User
    {
        return User::where('username', $username)->firstOrFail();
    }
}
