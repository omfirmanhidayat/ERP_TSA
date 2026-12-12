<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\Project;
use App\Models\User;
use App\Services\AccountingLedger;
use App\Services\ProjectReports;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ProjectReportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->travelTo('2026-12-15 10:00:00');
        $this->seed(RoleSeeder::class);
    }

    public function test_s_curve_compares_the_schedule_with_reported_volumes(): void
    {
        $this->actingAs(User::factory()->create()->assignRole('Super Admin'));
        $project = Project::factory()->create(['starts_on' => '2026-12-01', 'ends_on' => '2026-12-28']);
        DB::table('project_milestones')->insert([
            ['project_id' => $project->id, 'name' => 'Tarik kabel', 'kind' => 'task', 'starts_on' => '2026-12-01', 'due_on' => '2026-12-20', 'created_at' => now(), 'updated_at' => now()],
            ['project_id' => $project->id, 'name' => 'Terminasi', 'kind' => 'task', 'starts_on' => '2026-12-11', 'due_on' => '2026-12-20', 'created_at' => now(), 'updated_at' => now()],
        ]);
        $item = DB::table('project_work_items')->insertGetId(['project_id' => $project->id, 'name' => 'Tarik kabel', 'unit' => 'meter', 'target_milli' => 1_000_000, 'production_period' => 'day', 'created_at' => now(), 'updated_at' => now()]);
        foreach ([['2026-12-03', 200_000], ['2026-12-10', 100_000]] as [$date, $volume]) {
            DB::table('project_daily_reports')->insert(['project_id' => $project->id, 'report_date' => $date, 'project_work_item_id' => $item, 'volume_milli' => $volume, 'created_at' => now(), 'updated_at' => now()]);
        }

        $curve = app(ProjectReports::class)->sCurve($project);
        $this->assertSame([63, 30], [$curve['planned'], $curve['actual']]);
        $points = collect($curve['points'])->keyBy('date');
        $this->assertSame(['planned' => 18, 'actual' => 20], ['planned' => $points['2026-12-07']['planned'], 'actual' => $points['2026-12-07']['actual']]);
        $this->assertSame(100, $points['2026-12-20']['planned']);
        $this->assertNull($points['2026-12-20']['actual']);

        $this->get(route('project.show', [$project, 'tab' => 'report']))->assertOk()->assertSee('Kurva S')->assertSee('Terlambat dari rencana')->assertSee('<polyline', false);
        $this->get(route('report.projects'))->assertOk()->assertSee('Fisik / rencana')->assertSee('30%')->assertSee('Terlambat 33%');
    }

    public function test_profit_cash_flow_and_crew_productivity_come_from_accounting_and_field_records(): void
    {
        $user = User::factory()->create()->assignRole('Super Admin');
        $this->actingAs($user);
        $project = Project::factory()->create(['starts_on' => '2026-11-01', 'contract_value' => 100_000_000, 'budget' => 60_000_000]);
        $account = fn (string $code) => DB::table('accounting_accounts')->where('code', $code)->value('id');
        $ledger = app(AccountingLedger::class);
        $ledger->post(['date' => '2026-11-20', 'description' => 'Termin 1', 'project_id' => $project->id, 'cash_flow' => 'operating'], [[$account('1110'), 40_000_000, 0], [$account('4100'), 0, 40_000_000]], 'manual', $user->id);
        $ledger->post(['date' => '2026-12-05', 'description' => 'Upah', 'project_id' => $project->id, 'cash_flow' => 'operating'], [[$account('6100'), 30_000_000, 0], [$account('1100'), 0, 30_000_000]], 'manual', $user->id);
        $ledger->post(['date' => '2026-12-06', 'description' => 'Pindah kas', 'project_id' => $project->id, 'cash_flow' => 'operating'], [[$account('1100'), 5_000_000, 0], [$account('1110'), 0, 5_000_000]], 'manual', $user->id);

        $reports = app(ProjectReports::class);
        $profit = $reports->profitability($project);
        $this->assertSame([40_000_000, 30_000_000, 10_000_000, 25], [$profit['revenue'], $profit['expense'], $profit['profit'], $profit['margin']]);
        $this->assertSame([
            ['month' => '2026-11', 'in' => 40_000_000, 'out' => 0, 'net' => 40_000_000, 'balance' => 40_000_000],
            ['month' => '2026-12', 'in' => 0, 'out' => 30_000_000, 'net' => -30_000_000, 'balance' => 10_000_000],
        ], $reports->cashflow($project)->all());

        $lead = Employee::create(['employee_number' => 'RG-01', 'full_name' => 'Mandor', 'join_date' => '2026-01-01']);
        $team = DB::table('project_teams')->insertGetId(['project_id' => $project->id, 'name' => 'Regu A', 'leader_employee_id' => $lead->id, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('project_team_members')->insert(['project_team_id' => $team, 'employee_id' => $lead->id]);
        $item = DB::table('project_work_items')->insertGetId(['project_id' => $project->id, 'name' => 'Pasang ODP', 'unit' => 'unit', 'target_milli' => 10_000, 'production_period' => 'day', 'created_at' => now(), 'updated_at' => now()]);
        foreach (['2026-12-02', '2026-12-02', '2026-12-03', '2026-11-28'] as $date) {
            DB::table('project_daily_reports')->insert(['project_id' => $project->id, 'report_date' => $date, 'project_work_item_id' => $item, 'project_team_id' => $team, 'volume_milli' => 1_000, 'created_at' => now(), 'updated_at' => now()]);
        }
        foreach (['2026-12-02', '2026-12-03', '2026-12-03', '2026-11-30'] as $index => $date) {
            DB::table('project_field_orders')->insert(['project_id' => $project->id, 'number' => 'WO-00'.$index, 'type' => 'install', 'title' => 'Pasang', 'project_team_id' => $team, 'scheduled_on' => $date, 'status' => 'done', 'completed_on' => $date, 'created_at' => now(), 'updated_at' => now()]);
        }

        $crew = $reports->crewProductivity($project, '2026-12-01', '2026-12-31')->first();
        $this->assertSame([3, 2, 3, 1.5, 1], [$crew->reports, $crew->days, $crew->orders, $crew->per_day, $crew->members]);
        $this->assertSame(3_000, $crew->volumes->first()['milli']);

        $this->get(route('project.show', [$project, 'tab' => 'report', 'month' => '2026-12']))->assertOk()
            ->assertSee('Profitabilitas')->assertSee('Rp 10.000.000')->assertSee('Arus kas project')->assertSee('Regu A')->assertSee('1,5');
        $this->get(route('report.projects'))->assertOk()->assertSee('Pendapatan')->assertSee('Rp 40.000.000')->assertSee('25%');
    }
}
