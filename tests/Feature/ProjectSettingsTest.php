<?php

namespace Tests\Feature;

use App\Models\Project;
use App\Models\ProjectClient;
use App\Models\ProjectType;
use App\Models\User;
use App\Models\WorkSite;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProjectSettingsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed(RoleSeeder::class);
    }

    public function test_project_settings_manage_clients_and_project_types_with_existing_permissions(): void
    {
        $this->actingAs(User::factory()->create()->assignRole('CTO'));
        $this->get(route('project.settings', 'types'))->assertOk()->assertSee('IKR')->assertSee('MS')->assertSee('NRO');

        $this->post(route('project.settings.store', 'clients'), ['code' => 'mtr', 'name' => 'PT Mitra Proyek', 'is_active' => 1])
            ->assertRedirect(route('project.settings', 'clients'));
        $client = ProjectClient::where('name', 'PT Mitra Proyek')->firstOrFail();
        $this->assertSame('MTR', $client->code);
        $this->post(route('project.settings.store', 'clients'), ['code' => 'mtr', 'name' => 'PT Mitra Lain', 'is_active' => 1])
            ->assertSessionHasErrors('code');
        $this->get(route('project.settings', ['clients', 'edit' => $client->id]))->assertOk()->assertSee('Ubah Client')->assertSee('Kode client');

        $this->post(route('project.settings.store', 'types'), ['code' => 'ikr', 'name' => 'Jenis lain', 'is_active' => 1])
            ->assertSessionHasErrors('code');
        $type = ProjectType::where('code', 'NRO')->firstOrFail();
        $this->put(route('project.settings.update', ['types', $type->id]), ['code' => 'NRO', 'name' => 'NRO Regional', 'is_active' => 1])
            ->assertRedirect(route('project.settings', 'types'));
        $this->assertDatabaseHas('project_types', ['id' => $type->id, 'name' => 'NRO Regional']);

        $this->actingAs(User::factory()->create()->assignRole('Finance'));
        $this->get(route('project.settings'))->assertForbidden();
        $this->post(route('project.settings.store', 'clients'), ['code' => 'TTI', 'name' => 'Client Tanpa Izin', 'is_active' => 1])->assertForbidden();
    }

    public function test_a_project_supports_multiple_work_sites_and_client_code_search(): void
    {
        $this->actingAs(User::factory()->create()->assignRole('Super Admin'));
        $client = ProjectClient::factory()->create(['code' => 'CL-MULTI', 'name' => 'PT Multi Lokasi']);
        $first = $this->site();
        $second = WorkSite::create([
            'code' => 'SITE-UJI-2', 'name' => 'Cabang Bekasi Project', 'latitude' => -6.23827, 'longitude' => 106.97557, 'is_active' => true,
        ]);
        $third = WorkSite::create([
            'code' => 'SITE-UJI-3', 'name' => 'Cabang Depok Project', 'latitude' => -6.40248, 'longitude' => 106.79424, 'is_active' => true,
        ]);

        $project = Project::factory()->make();
        $this->post(route('project.store'), $this->projectData($project) + [
            'project_client_id' => $client->id,
            'work_sites_submitted' => '1',
            'work_site_ids' => [$first->id, $second->id],
        ])->assertSessionHasNoErrors();

        $project = Project::where('code', $project->code)->firstOrFail();
        $this->assertEqualsCanonicalizing([$first->id, $second->id], $project->workSites()->pluck('work_sites.id')->all());
        $this->get(route('project.show', $project))->assertOk()
            ->assertSee('CL-MULTI · PT Multi Lokasi')
            ->assertSee('Gudang Uji Project')
            ->assertSee('Cabang Bekasi Project');
        $this->get(route('project.projects', ['search' => 'CL-MULTI']))->assertOk()->assertSee($project->name);

        $this->put(route('project.update', $project), $this->projectData($project) + [
            'project_client_id' => $client->id,
            'work_sites_submitted' => '1',
            'work_site_ids' => [$second->id, $third->id],
        ])->assertSessionHasNoErrors();

        $this->assertEqualsCanonicalizing([$second->id, $third->id], $project->fresh()->workSites()->pluck('work_sites.id')->all());
        $this->get(route('project.show', $project))->assertOk()
            ->assertSee('Cabang Bekasi Project')
            ->assertSee('Cabang Depok Project')
            ->assertDontSee('Gudang Uji Project');
    }

    public function test_a_project_uses_master_data_and_displays_changes_from_hris(): void
    {
        $this->actingAs(User::factory()->create()->assignRole('Super Admin'));
        $client = ProjectClient::factory()->create(['name' => 'PT Client Uji']);
        $type = ProjectType::where('code', 'IKR')->firstOrFail();
        $site = $this->site();
        $this->get(route('project.create'))->assertOk()->assertSee('PT Client Uji')->assertSee('Lokasi Kerja HRIS')->assertSee('Gudang Uji Project');

        $project = Project::factory()->make();
        $this->post(route('project.store'), $this->projectData($project) + [
            'project_client_id' => $client->id, 'project_type_id' => $type->id, 'work_site_id' => $site->id,
        ])->assertSessionHasNoErrors();
        $project = Project::where('code', $project->code)->firstOrFail();
        $this->assertDatabaseHas('projects', [
            'id' => $project->id, 'project_client_id' => $client->id, 'project_type_id' => $type->id, 'work_site_id' => $site->id,
        ]);

        $unrelated = Project::factory()->create();
        $site->update(['name' => 'Gudang Uji Berganti Nama']);
        $client->update(['name' => 'PT Client Uji Baru']);
        $this->get(route('project.show', $project))->assertOk()->assertSee('Gudang Uji Berganti Nama')->assertSee('PT Client Uji Baru');
        $this->get(route('project.projects', ['project_client_id' => $client->id, 'project_type_id' => $type->id, 'search' => 'Client Uji Baru']))
            ->assertOk()->assertSee($project->name)->assertDontSee($unrelated->name);
    }

    public function test_inactive_choices_are_kept_on_existing_projects_and_rejected_for_new_ones(): void
    {
        $this->actingAs(User::factory()->create()->assignRole('Super Admin'));
        $client = ProjectClient::factory()->create(['is_active' => false, 'name' => 'Client Arsip Uji']);
        $type = ProjectType::factory()->create(['is_active' => false, 'name' => 'Jenis Arsip Uji']);
        $site = $this->site(false);
        $references = ['project_client_id' => $client->id, 'project_type_id' => $type->id, 'work_site_id' => $site->id];
        $project = Project::factory()->create($references + ['location' => $site->name]);

        $this->get(route('project.edit', $project))->assertOk()->assertSee('Client Arsip Uji (Nonaktif)')->assertSee('Gudang Uji Project (Nonaktif)');
        $this->put(route('project.update', $project), $this->projectData($project) + $references)->assertSessionHasNoErrors();
        $this->post(route('project.store'), $this->projectData(Project::factory()->make()) + $references)
            ->assertSessionHasErrors(array_keys($references));

        $site->delete();
        $this->assertDatabaseHas('projects', ['id' => $project->id, 'work_site_id' => null, 'location' => 'Gudang Uji Project']);
        $this->get(route('project.show', $project))->assertOk()->assertSee('Gudang Uji Project');
    }

    public function test_a_legacy_location_can_be_kept_while_updating_a_project(): void
    {
        $this->actingAs(User::factory()->create()->assignRole('Super Admin'));
        $project = Project::factory()->create(['location' => 'Lokasi Lama Uji', 'client' => 'Client Lama Uji']);
        $this->get(route('project.edit', $project))->assertOk()->assertSee('Lokasi tersimpan: Lokasi Lama Uji');
        $this->put(route('project.update', $project), $this->projectData($project) + ['project_client_id' => null, 'work_site_id' => null])
            ->assertSessionHasNoErrors();
        $this->assertDatabaseHas('projects', ['id' => $project->id, 'location' => 'Lokasi Lama Uji', 'client' => 'Client Lama Uji']);
    }

    private function projectData(Project $project): array
    {
        return ['code' => $project->code, 'name' => $project->name, 'status' => $project->status, 'starts_on' => $project->starts_on->toDateString()];
    }

    private function site(bool $active = true): WorkSite
    {
        return WorkSite::create([
            'code' => 'SITE-UJI-PROJECT', 'name' => 'Gudang Uji Project', 'latitude' => -6.20000, 'longitude' => 106.81666, 'is_active' => $active,
        ]);
    }
}
