<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReportTest extends TestCase
{
    use RefreshDatabase;

    private const PAGES = [
        'report.ranks' => [], 'report.structure.positions' => [], 'report.structure.employees' => [],
        'report.attendance' => [], 'report.photos' => [], 'report.cash-payroll' => [],
        'report.requests' => ['type' => 'leave'],
    ];

    private const EXPORTS = [
        'report.ranks.export' => [], 'report.structure.export' => [], 'report.attendance.export' => [],
        'report.cash-payroll.export' => [], 'report.requests.export' => ['type' => 'overtime'],
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed(DemoSeeder::class);
    }

    public function test_the_super_admin_opens_every_report_and_download(): void
    {
        $this->actingAs(User::where('username', 'admin.demo')->firstOrFail());
        foreach (self::PAGES as $name => $parameters) {
            $this->get(route($name, $parameters))->assertOk();
        }
        foreach (['leave', 'permit', 'overtime'] as $type) {
            $this->get(route('report.requests', ['type' => $type, 'month' => today()->format('Y-m')]))->assertOk();
        }
        $this->get(route('report.photos', ['view' => 'employees']))->assertOk();
        $this->get(route('report.attendance', ['month' => today()->subMonth()->format('Y-m'), 'q' => 'Teknisi']))->assertOk();
        foreach (self::EXPORTS as $name => $parameters) {
            $this->get(route($name, $parameters))->assertOk()->assertDownload();
        }
        $this->get('/report/requests/bonus')->assertNotFound();
    }

    public function test_each_role_opens_only_the_reports_it_was_given(): void
    {
        $this->actingAs(User::where('username', 'hr.demo')->firstOrFail());
        $this->get(route('report.index'))->assertOk()->assertSee('Overview')->assertSee('Perlu perhatian')->assertSee('Cuti, izin, dan lembur')->assertSee('Organisasi')->assertSee('Kasbon dan payroll');
        $this->get(route('report.attendance'))->assertOk()->assertSee('Kasbon &amp; payroll', false)->assertDontSee('Log aktivitas');
        $this->get(route('report.requests.export', ['type' => 'leave']))->assertOk()->assertDownload();
        $this->get(route('superuser.activity'))->assertForbidden();

        $this->actingAs(User::where('username', 'finance.demo')->firstOrFail());
        $this->get(route('report.index'))->assertOk()->assertSee('Kasbon dan payroll')->assertDontSee('Perlu perhatian')->assertDontSee('Cuti, izin, dan lembur')->assertDontSee('Jabatan terisi');
        $this->get(route('report.cash-payroll'))->assertOk()->assertDontSee('Struktur per karyawan');
        $this->get(route('report.cash-payroll.export'))->assertOk()->assertDownload();
        foreach (['report.ranks', 'report.attendance', 'report.photos', 'superuser.activity'] as $name) {
            $this->get(route($name))->assertForbidden();
        }
        $this->get(route('report.requests', ['type' => 'leave']))->assertForbidden();

        $this->actingAs(User::where('username', 'karyawan.demo')->firstOrFail());
        $this->get(route('report.index'))->assertForbidden();
        foreach ([...self::PAGES, ...self::EXPORTS] as $name => $parameters) {
            $this->get(route($name, $parameters))->assertForbidden();
        }
    }

    public function test_the_activity_log_lives_in_the_superuser_portal(): void
    {
        $this->actingAs(User::where('username', 'admin.demo')->firstOrFail());
        $this->get(route('report.attendance'))->assertOk()->assertDontSee(route('superuser.activity'), false);
        $this->get(route('superuser.activity'))->assertOk()->assertSee('Diagram database');
    }

    public function test_the_structures_follow_positions_and_reporting_lines(): void
    {
        $this->actingAs(User::where('username', 'admin.demo')->firstOrFail());
        $this->get(route('report.ranks'))->assertOk()->assertSeeInOrder(['CEO', 'Project Manager FTTH', 'Teknisi FTTH', 'Office Boy']);
        $this->get(route('report.structure.positions'))->assertOk()->assertSee('Berdasarkan jabatan')->assertSeeInOrder(['CEO', 'COO', 'Project Manager XL', 'Teknisi XL']);

        $leader = Employee::where('employee_number', 'TSA-0008')->firstOrFail();
        $outsider = Employee::where('employee_number', 'TSA-0015')->firstOrFail();
        $member = $leader->subordinates()->firstOrFail();
        $this->get(route('report.structure.employees'))->assertOk()->assertSee($leader->full_name)->assertSee($outsider->full_name);
        $this->get(route('report.structure.employees', ['employee' => $leader->id]))->assertOk()
            ->assertSee('Mulai dari '.$leader->full_name)->assertSee($member->full_name)->assertDontSee('class="org-name" href="'.route('report.structure.employees', ['employee' => $outsider->id]).'"', false);
    }
}
