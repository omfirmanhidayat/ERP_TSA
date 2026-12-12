<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class MobileMenuTest extends TestCase
{
    use RefreshDatabase;

    /** @var array<string, string> */
    private array $tokens = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed(DemoSeeder::class);
    }

    public function test_the_menu_follows_the_permissions_of_each_role(): void
    {
        $admin = $this->labels('admin.demo');
        $this->assertSame(['hris', 'asset', 'inventory', 'report', 'system'], array_keys($admin));
        foreach (['Data karyawan', 'Periode gaji', 'Jabatan & unit', 'Jam kerja & libur', 'Alur persetujuan'] as $label) {
            $this->assertContains($label, $admin['hris']);
        }
        $this->assertContains('Kategori item', $admin['asset']);
        $this->assertNotContains('Log aktivitas', $admin['report']);
        $this->assertSame(['Role & akses', 'Log aktivitas'], $admin['system']);

        $finance = $this->labels('finance.demo');
        $this->assertSame(['hris', 'asset', 'inventory', 'report'], array_keys($finance));
        $this->assertContains('Kasbon', $finance['hris']);
        $this->assertNotContains('Jabatan & unit', $finance['hris']);
        $this->assertSame(['Overview', 'Kasbon & payroll'], $finance['report']);

        $hr = $this->labels('hr.demo');
        $this->assertContains('Jabatan & unit', $hr['hris']);
        $this->assertNotContains('Log aktivitas', $hr['report']);
        $this->assertArrayNotHasKey('system', $hr);

        $this->assertSame([], $this->labels('karyawan.demo'));

        $scanner = User::factory()->create(['username' => 'scanner.only', 'password' => DemoSeeder::PASSWORD]);
        $scanner->assignRole('Scanner Gudang');
        $me = $this->api('scanner.only', 'GET', '/me')->assertOk()->json('data');
        $this->assertTrue($me['can_scan_barcode']);
        $this->assertFalse($me['can_approve_scan']);
        $this->assertSame([], $me['modules']);
    }

    public function test_a_one_time_link_opens_the_web_page_inside_the_app(): void
    {
        $url = $this->api('admin.demo', 'POST', '/web-link', ['path' => '/hris/positions', 'theme' => 'dark'])->assertOk()->json('url');
        $this->assertStringStartsWith('/mobile/open/', $url);

        $this->get($url)->assertRedirect('/hris/positions');
        $this->assertAuthenticatedAs(User::where('username', 'admin.demo')->firstOrFail());
        $this->get('/hris/positions')->assertOk()->assertSee('Jabatan')->assertDontSee('Buka menu')->assertSee("localStorage.setItem('theme', 'dark')", false);

        auth()->logout();
        $this->flushSession();
        $this->get($url)->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_links_stay_on_this_site_and_with_active_accounts(): void
    {
        foreach (['//contoh.test/x', 'https://contoh.test', '/api/mobile/me', 'hris'] as $path) {
            $this->api('hr.demo', 'POST', '/web-link', ['path' => $path])->assertUnprocessable();
        }

        $url = $this->api('karyawan.demo', 'POST', '/web-link', ['path' => '/hris/me'])->json('url');
        User::where('username', 'karyawan.demo')->firstOrFail()->employee->update(['employment_status' => 'resigned']);
        $this->get($url)->assertRedirect(route('login'));
        $this->assertGuest();
    }

    /** @return array<string, list<string>> module key => item labels */
    private function labels(string $username): array
    {
        $modules = $this->api($username, 'GET', '/me')->assertOk()->json('data.modules');

        return collect($modules)->mapWithKeys(fn (array $module) => [$module['key'] => Arr::pluck(Arr::collapse(Arr::pluck($module['groups'], 'items')), 'label')])->all();
    }

    private function api(string $username, string $method, string $path, array $data = []): TestResponse
    {
        $this->tokens[$username] ??= $this->postJson('/api/mobile/login', ['username' => $username, 'password' => DemoSeeder::PASSWORD, 'device_name' => 'Uji'])->assertOk()->json('access_token');

        return $this->json($method, '/api/mobile'.$path, $data, ['Authorization' => 'Bearer '.$this->tokens[$username]]);
    }
}
