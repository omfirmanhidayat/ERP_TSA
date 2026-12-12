<?php

namespace Tests\Feature;

use App\Models\Project;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ProjectStagesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->travelTo('2026-12-09 10:00:00');
        $this->seed(RoleSeeder::class);
    }

    public function test_project_page_groups_tabs_by_stage_and_overviews_show_where_work_stands(): void
    {
        $this->actingAs(User::factory()->create()->assignRole('Super Admin'));
        $project = Project::factory()->create(['code' => 'PRJ-STG', 'status' => 'active']);
        DB::table('project_fund_requests')->insert(['project_id' => $project->id, 'number' => 'DANA-0001', 'category' => 'operational', 'purpose' => 'BBM',
            'amount' => 500_000, 'requested_on' => '2026-12-08', 'status' => 'submitted', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('project_field_orders')->insert(['project_id' => $project->id, 'number' => 'WO-0001', 'type' => 'install', 'title' => 'PSB',
            'scheduled_on' => '2026-12-01', 'status' => 'open', 'created_at' => now(), 'updated_at' => now()]);

        $this->get(route('project.show', $project))->assertOk()
            ->assertSee('Tahapan project')->assertSee('1 menunggu persetujuan')->assertSee('Catat kontrak, termin, dan SPK')
            ->assertSee('Pelaksanaan')->assertSee('1 WO berjalan');
        $this->get(route('project.show', [$project, 'tab' => 'gantt']))->assertOk()->assertSee('aria-label="Bagian Perencanaan"', false);

        $this->get(route('project.index'))->assertOk()->assertSee('Perlu tindakan')->assertSee('Dana menunggu persetujuan')
            ->assertSee('WO atau tiket lewat jadwal / SLA')->assertSee('Project tanpa kontrak')->assertSee('PRJ-STG');
    }
}
