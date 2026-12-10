<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class HrisLandingTest extends TestCase
{
    use RefreshDatabase;

    private const EMPLOYEE_AREA = ['/hris/employees', '/hris/employees?missing=site', '/hris/attendance', '/hris/attendance/recap', '/hris/attendance/recap/export', '/hris/attendance/corrections'];

    private const TEAM_REQUESTS = ['/hris/menu/leave', '/hris/menu/permit', '/hris/menu/overtime'];

    private const HR_AREA = [
        '/hris/employees/create', ...self::TEAM_REQUESTS,
        '/hris/cash-advances', '/hris/cash-advances/export', '/hris/cash-advances/settings', '/hris/menu/organization', '/hris/payroll', '/hris/payroll-components', '/hris/payroll-rules', '/hris/payroll-rules/bpjs', '/hris/payroll-rules/pph21',
        '/hris/approval-workflows', '/hris/request-types', '/hris/work-sites', '/hris/work-shifts', '/hris/employees/export',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    public function test_guest_cannot_access_hris(): void
    {
        $this->get('/hris', ['Accept' => 'application/json'])->assertUnauthorized();
    }

    /** @return array<string, array{string, list<string>, list<string>}> */
    public static function roles(): array
    {
        return [
            'super admin' => ['admin.demo', ['/hris', '/hris/guide', ...self::EMPLOYEE_AREA, ...self::HR_AREA], ['/hris/me', '/hris/me/payslips']],
            'hr admin' => ['hr.demo', ['/hris', '/hris/me', '/hris/me/payslips', '/hris/guide', '/hris/guide?p=payroll', '/hris/guide?p=offboarding', '/hris/approvals', ...self::EMPLOYEE_AREA, ...self::HR_AREA], []],
            'atasan' => ['atasan.demo', ['/hris', '/hris/me', '/hris/me/payslips', '/hris/guide', ...self::EMPLOYEE_AREA, ...self::TEAM_REQUESTS], array_values(array_diff(self::HR_AREA, self::TEAM_REQUESTS))],
            'karyawan' => ['karyawan.demo', ['/hris/me', '/hris/me/payslips', '/hris/guide', '/hris/guide?p=requests', '/hris/approvals'], [...self::EMPLOYEE_AREA, ...self::HR_AREA]],
        ];
    }

    /**
     * @param  list<string>  $allowed
     * @param  list<string>  $forbidden
     */
    #[DataProvider('roles')]
    public function test_each_role_opens_its_own_pages_only(string $username, array $allowed, array $forbidden): void
    {
        $this->seed(DemoSeeder::class);
        $this->actingAs(User::where('username', $username)->firstOrFail());

        foreach ($allowed as $url) {
            $this->assertSame(200, $this->get($url)->getStatusCode(), "{$username} harus bisa membuka {$url}");
        }
        foreach ($forbidden as $url) {
            $this->assertSame(403, $this->get($url)->getStatusCode(), "{$username} tidak boleh membuka {$url}");
        }
    }

    public function test_employee_lands_on_own_attendance_and_sees_no_hr_menu(): void
    {
        $this->seed(DemoSeeder::class);
        $this->actingAs(User::where('username', 'karyawan.demo')->firstOrFail());

        $this->get('/hris')->assertRedirect('/hris/me');
        $this->get('/hris/me')->assertSee('Absensi saya')->assertDontSee('Rekap bulanan')->assertDontSee('Periode gaji');
    }

    public function test_account_without_employee_or_role_gets_an_explanation(): void
    {
        $this->actingAs(User::factory()->create(['username' => 'baru']))->get('/hris')
            ->assertOk()->assertSee('belum terhubung dengan data karyawan');
    }

    public function test_supervisor_only_sees_the_team_and_no_private_data(): void
    {
        $this->seed(DemoSeeder::class);
        $member = Employee::where('employee_number', 'TSA-0012')->firstOrFail();
        $outsider = Employee::where('employee_number', 'TSA-0004')->firstOrFail();
        $this->actingAs(User::where('username', 'atasan.demo')->firstOrFail());

        $this->get('/hris/employees')->assertSee($member->full_name)->assertDontSee($outsider->full_name);
        $this->get('/hris/attendance')->assertSee($member->full_name)->assertDontSee($outsider->full_name);
        $this->get(route('hris.employees.show', $member))->assertOk()->assertSee($member->phone)->assertDontSee($member->identity_number);
        $this->get(route('hris.employees.show', $outsider))->assertForbidden();
        $this->get(route('hris.attendance.show', [$outsider, today()->toDateString()]))->assertForbidden();
    }
}
