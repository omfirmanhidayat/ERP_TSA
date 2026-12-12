<?php

namespace Tests\Feature;

use App\Models\InventoryItem;
use App\Models\InventoryUom;
use App\Models\InventoryWarehouse;
use App\Models\Project;
use App\Models\ProjectType;
use App\Models\User;
use App\Services\ProjectFtth;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ProjectFtthTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->travelTo('2026-12-09 10:00:00');
        $this->seed(RoleSeeder::class);
    }

    public function test_ftth_projects_track_homepass_network_points_and_work_orders_per_cluster(): void
    {
        $this->actingAs(User::factory()->create()->assignRole('Super Admin'));
        $plain = Project::factory()->create();
        $this->get(route('project.show', [$plain, 'tab' => 'ftth']))->assertOk()->assertDontSee('Homepass per cluster');

        $this->post(route('project.settings.store', 'types'), ['code' => 'FTTH', 'name' => 'FTTH Deployment', 'category' => 'deployment', 'is_ftth' => 1, 'is_active' => 1])->assertSessionHasNoErrors();
        $project = Project::factory()->create(['project_type_id' => ProjectType::where('code', 'FTTH')->value('id')]);
        $this->post(route('project.areas.store', $project), ['code' => 'CL-01', 'name' => 'Cluster Melati'])->assertSessionHasNoErrors();
        $area = DB::table('project_areas')->where('project_id', $project->id)->value('id');

        $this->put(route('project.clusters.update', [$project, $area]), ['homepass_target' => 200, 'homepassed' => 150, 'rfs_on' => '2026-12-10'])->assertSessionHasErrors('rfs_on');
        $this->put(route('project.clusters.update', [$project, $area]), ['homepass_target' => 200, 'homepassed' => 150, 'rfs_on' => '2026-12-08'])->assertSessionHasNoErrors();

        $point = ['type' => 'odp', 'code' => 'odp-cl01-01', 'project_area_id' => $area, 'latitude' => '-6.2000000', 'longitude' => '106.8166660', 'capacity' => 8, 'used_ports' => 9, 'status' => 'installed'];
        $this->post(route('project.network.store', $project), $point)->assertSessionHasErrors('used_ports');
        $this->post(route('project.network.store', $project), array_replace($point, ['used_ports' => 6]))->assertRedirect(route('project.show', [$project, 'tab' => 'ftth']));
        $this->post(route('project.network.store', $project), array_replace($point, ['used_ports' => 2]))->assertSessionHasErrors('code');
        $this->post(route('project.network.store', $project), ['type' => 'odc', 'code' => 'ODC-01', 'latitude' => '-6.2010000', 'longitude' => '106.8150000', 'status' => 'installed'])->assertSessionHasNoErrors();
        $this->post(route('project.network.store', $project), ['type' => 'pole', 'code' => 'T-001', 'status' => 'planned'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('project_network_points', ['project_id' => $project->id, 'code' => 'ODP-CL01-01', 'used_ports' => 6]);

        foreach (['done', 'done', 'open'] as $index => $status) {
            DB::table('project_field_orders')->insert(['project_id' => $project->id, 'number' => 'WO-000'.$index, 'type' => 'install', 'title' => 'PSB', 'project_area_id' => $area,
                'scheduled_on' => '2026-12-05', 'status' => $status, 'completed_on' => $status === 'done' ? '2026-12-06' : null, 'created_at' => now(), 'updated_at' => now()]);
        }
        $cluster = app(ProjectFtth::class)->clusters($project)->first();
        $this->assertSame([150, 2, 75, 1, 8, 6], [(int) $cluster->homepassed, $cluster->connected, $cluster->homepass_percent, $cluster->odp, $cluster->ports, $cluster->used_ports]);
        $this->assertSame(['label' => 'Pasang baru', 'open' => 1, 'done' => 2, 'cancelled' => 0, 'this_month' => 2], app(ProjectFtth::class)->orderRecap($project)['install']);

        $this->get(route('project.show', [$project, 'tab' => 'ftth']))->assertOk()->assertSee('Homepass per cluster')->assertSee('CL-01')
            ->assertSee('ODP-CL01-01')->assertSee('<svg viewBox="0 0 640', false)->assertSee('google.com/maps?q=-6.2000000,106.8166660', false)->assertSee('Unduh KML');

        $kml = $this->get(route('project.network.kml', $project))->assertOk()->assertHeader('Content-Type', 'application/vnd.google-earth.kml+xml; charset=UTF-8');
        $this->assertStringContainsString('<name>ODP-CL01-01</name>', $kml->getContent());
        $this->assertStringContainsString('<coordinates>106.816666,-6.2,0</coordinates>', $kml->getContent());
        $this->assertStringNotContainsString('T-001', $kml->getContent());

        $this->actingAs(User::factory()->create()->assignRole('HR Admin'))->post(route('project.network.store', $project), array_replace($point, ['code' => 'X']))->assertForbidden();
    }

    public function test_cable_issued_from_inventory_is_counted_per_segment(): void
    {
        $this->actingAs(User::factory()->create()->assignRole('Super Admin'));
        $project = Project::factory()->create(['project_type_id' => ProjectType::factory()->create(['is_ftth' => true])->id]);
        $other = Project::factory()->create();
        $segment = DB::table('project_areas')->insertGetId(['project_id' => $project->id, 'code' => 'FDR-01', 'name' => 'Feeder ODC-01', 'created_at' => now(), 'updated_at' => now()]);
        $foreign = DB::table('project_areas')->insertGetId(['project_id' => $other->id, 'code' => 'X-01', 'name' => 'Lain', 'created_at' => now(), 'updated_at' => now()]);
        $item = InventoryItem::create(['code' => 'FO-24', 'name' => 'Kabel FO 24 core', 'base_uom_id' => InventoryUom::where('code', 'MTR')->value('id')]);
        $warehouse = InventoryWarehouse::create(['code' => 'WH-01', 'name' => 'Gudang']);
        $this->post(route('inventory.transactions.grn.store'), ['movement_date' => '2026-12-09', 'item_id' => $item->id, 'warehouse_id' => $warehouse->id, 'quantity' => 2000, 'unit_cost' => 5000])->assertSessionHasNoErrors();

        $this->get(route('inventory.transactions.issue'))->assertOk()->assertSee('Area / segmen ODN')->assertSee('data-project="'.$project->id.'"', false);
        $issue = ['movement_date' => '2026-12-09', 'item_id' => $item->id, 'warehouse_id' => $warehouse->id, 'quantity' => 500, 'project_id' => $project->id];
        $this->post(route('inventory.transactions.issue.store'), $issue + ['project_area_id' => $foreign])->assertSessionHasErrors('project_area_id');
        $this->post(route('inventory.transactions.issue.store'), $issue + ['project_area_id' => $segment])->assertSessionHasNoErrors();
        $this->post(route('inventory.transactions.issue.store'), array_replace($issue, ['quantity' => 100]))->assertSessionHasNoErrors();
        $this->assertDatabaseHas('inventory_movements', ['transaction_type' => 'issue', 'project_id' => $project->id, 'project_area_id' => $segment]);

        $usage = app(ProjectFtth::class)->segmentUsage($project);
        $this->assertSame([['FDR-01', 500.0], [null, 100.0]], $usage->map(fn (object $row) => [$row->area_code, (float) $row->net])->all());
        $this->get(route('project.show', [$project, 'tab' => 'ftth']))->assertOk()->assertSee('Kabel & material per segmen', false)->assertSee('Kabel FO 24 core')->assertSee('Tanpa segmen');
    }
}
