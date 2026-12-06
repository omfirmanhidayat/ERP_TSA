<?php

namespace Tests\Feature;

use App\Exports\TableExport;
use App\Models\Employee;
use App\Models\User;
use Database\Seeders\HrisReferenceSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Maatwebsite\Excel\Facades\Excel;
use Tests\TestCase;

class AttendanceRecapTest extends TestCase
{
    use RefreshDatabase;

    private User $hr;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed([RoleSeeder::class, HrisReferenceSeeder::class]);
        $this->travelTo('2026-12-06 10:00:00');
        $this->hr = User::factory()->create(['username' => 'hr.rekap']);
        $this->hr->assignRole('HR Admin');
        Employee::create([
            'employee_number' => 'TSA-777', 'full_name' => 'Rina Rekap', 'employment_type' => 'permanent',
            'employment_status' => 'active', 'join_date' => '2025-03-14',
        ]);
    }

    public function test_recap_shows_the_employee_number_and_join_date(): void
    {
        $this->actingAs($this->hr)->get('/hris/attendance/recap?month=2026-11')
            ->assertOk()
            ->assertSeeInOrder(['NIP', 'Karyawan', 'Tanggal bergabung'])
            ->assertSeeInOrder(['TSA-777', 'Rina Rekap', '14 Mar 2025'])
            ->assertSee('1 November – 30 November 2026');
    }

    public function test_recap_runs_from_the_21st_to_the_20th_when_chosen(): void
    {
        $response = $this->actingAs($this->hr)->get('/hris/attendance/recap?month=2026-12&period=21-20')->assertOk();

        $response->assertSee('Rekap Desember 2026')->assertSee('21 November – 20 Desember 2026');
        $this->assertCount(30, $response->viewData('dates'));
        $this->assertSame('2026-11-21', $response->viewData('from')->toDateString());
        $this->assertSame('2026-12-20', $response->viewData('to')->toDateString());
    }

    public function test_the_running_21_to_20_period_moves_to_next_month_after_the_20th(): void
    {
        $this->travelTo('2026-12-22 10:00:00');

        $response = $this->actingAs($this->hr)->get('/hris/attendance/recap?period=21-20')->assertOk();
        $this->assertSame('2026-12-21', $response->viewData('from')->toDateString());
        $this->assertSame('2027-01-20', $response->viewData('to')->toDateString());

        $calendar = $this->get('/hris/attendance/recap?month=2027-01')->assertOk();
        $this->assertSame('2026-12-01', $calendar->viewData('from')->toDateString());
    }

    public function test_export_follows_the_period_and_adds_the_join_date(): void
    {
        Excel::fake();

        $this->actingAs($this->hr)->get('/hris/attendance/recap/export?month=2026-12&period=21-20')->assertOk();

        Excel::assertDownloaded('rekap-absensi-2026-12-21-20.xlsx', function (TableExport $export): bool {
            $headings = $export->headings();
            $row = collect($export->array())->firstWhere(0, 'TSA-777');

            return array_slice($headings, 0, 5) === ['NIP', 'Nama', 'Tanggal bergabung', 'Unit', '21/11']
                && in_array('20/12', $headings, true)
                && $row[2] === '14/03/2025';
        });
    }
}
