<?php

namespace Tests\Feature;

use App\Models\Project;
use App\Models\ProjectType;
use App\Models\User;
use App\Services\ProjectComponents;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ProjectComponentsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed(RoleSeeder::class);
    }

    public function test_existing_and_new_types_get_their_workflow_components_and_schedule(): void
    {
        $ikr = ProjectType::where('code', 'IKR')->firstOrFail();
        $this->assertSame('ikr', $ikr->category);
        $this->assertSame(count(collect(ProjectComponents::DEFAULTS['ikr'])->flatten(1)), DB::table('project_type_components')->where('project_type_id', $ikr->id)->count());
        $this->assertTrue(DB::table('project_type_components')->where('project_type_id', $ikr->id)->where('name', 'Tarik kabel drop core')->where('unit', 'm')->exists());
        $this->assertSame(count(ProjectComponents::SCHEDULES['ikr']), DB::table('project_type_milestones')->where('project_type_id', $ikr->id)->count());

        $admin = User::factory()->create()->assignRole('Super Admin');
        $this->actingAs($admin)->post(route('project.settings.store', 'types'), ['code' => 'DMT', 'name' => 'Dismantle', 'category' => 'dismantle', 'is_active' => 1])
            ->assertSessionHasNoErrors();
        $dismantle = ProjectType::where('code', 'DMT')->firstOrFail();
        $this->assertTrue(DB::table('project_type_components')->where('project_type_id', $dismantle->id)->where('name', 'Cabut tiang')->exists());
        $this->assertFalse(DB::table('project_type_components')->where('project_type_id', $dismantle->id)->where('name', 'Tarik kabel drop core')->exists());

        $this->get(route('project.settings', 'types'))->assertOk()->assertSee(route('project.settings.components', $dismantle));
        $this->get(route('project.settings.components', $dismantle))->assertOk()->assertSee('Pembongkaran')->assertSee('Bongkar kabel udara');
        $this->get(route('project.guide', ['w' => 'maintenance', 'p' => 'components']))->assertOk()->assertSee('Splicing ulang sambungan');
    }

    public function test_components_can_be_added_changed_removed_and_restored(): void
    {
        $type = ProjectType::where('code', 'MS')->firstOrFail();
        $this->actingAs(User::factory()->create()->assignRole('Super Admin'));

        $this->post(route('project.settings.components.store', $type), ['group' => 'Preventif', 'name' => 'Bersihkan kabinet ODC', 'unit' => 'unit', 'production_target' => '3'])
            ->assertSessionHasNoErrors();
        $added = DB::table('project_type_components')->where('project_type_id', $type->id)->where('name', 'Bersihkan kabinet ODC')->first();
        $this->assertSame(3000, (int) $added->production_target_milli);
        $preventive = DB::table('project_type_components')->where('project_type_id', $type->id)->where('group', 'Preventif')->orderBy('sort_order')->pluck('name')->all();
        $this->assertSame('Bersihkan kabinet ODC', end($preventive));

        $this->post(route('project.settings.components.store', $type), ['group' => 'Preventif', 'name' => 'Bersihkan kabinet ODC', 'unit' => 'unit'])
            ->assertSessionHasErrors('name');
        $this->put(route('project.settings.components.update', [$type, $added->id]), ['group' => 'Preventif', 'name' => 'Bersihkan kabinet ODC & ODP', 'unit' => 'unit', 'production_target' => ''])
            ->assertSessionHasNoErrors();
        $this->assertNull(DB::table('project_type_components')->where('id', $added->id)->value('production_target_milli'));

        $splicing = DB::table('project_type_components')->where('project_type_id', $type->id)->where('name', 'Splicing ulang sambungan')->value('id');
        $this->delete(route('project.settings.components.destroy', [$type, $splicing]))->assertSessionHasNoErrors();
        $this->assertDatabaseMissing('project_type_components', ['id' => $splicing]);
        $this->post(route('project.settings.components.defaults', $type))->assertSessionHas('status', '1 komponen standar ditambahkan.');
        $this->assertTrue(DB::table('project_type_components')->where('project_type_id', $type->id)->where('name', 'Splicing ulang sambungan')->exists());

        $this->actingAs(User::factory()->create()->assignRole('Waspang'))->get(route('project.settings.components', $type))->assertForbidden();
    }

    public function test_a_project_turns_the_components_it_works_on_into_work_items(): void
    {
        $type = ProjectType::where('code', 'IKR')->firstOrFail();
        $project = Project::create(['code' => 'IKR-01', 'name' => 'IKR Bandung', 'project_type_id' => $type->id, 'status' => 'active', 'starts_on' => '2026-12-01']);
        $area = DB::table('project_areas')->insertGetId(['project_id' => $project->id, 'code' => 'BDG-A', 'name' => 'Bandung A', 'created_at' => now(), 'updated_at' => now()]);
        $drop = DB::table('project_type_components')->where('project_type_id', $type->id)->where('name', 'Tarik kabel drop core')->value('id');
        $ont = DB::table('project_type_components')->where('project_type_id', $type->id)->where('name', 'Pasang ONT / modem')->value('id');
        $this->actingAs(User::factory()->create()->assignRole('Super Admin'));

        $this->get(route('project.show', [$project, 'tab' => 'work']))->assertOk()->assertSee('Komponen &amp; Target', false)->assertSee('Ambil dari komponen');
        $this->post(route('project.work-items.components', $project), ['component_area_id' => $area, 'targets' => [$drop => 'abc']])->assertSessionHasErrors('targets.'.$drop);
        $this->post(route('project.work-items.components', $project), ['targets' => [$drop => '']])->assertSessionHasErrors('targets');

        $this->post(route('project.work-items.components', $project), ['component_area_id' => $area, 'targets' => [$drop => '12.500', $ont => '50']])
            ->assertSessionHas('status', '2 komponen ditambahkan ke daftar pekerjaan.');
        $item = DB::table('project_work_items')->where('project_id', $project->id)->where('project_type_component_id', $drop)->first();
        $this->assertSame([12_500_000, 'm', $area, 600_000], [(int) $item->target_milli, $item->unit, (int) $item->project_area_id, (int) $item->production_target_milli]);

        $this->post(route('project.work-items.components', $project), ['component_area_id' => $area, 'targets' => [$drop => '10']])
            ->assertSessionHas('status', 'Tidak ada pekerjaan baru: komponen yang diisi sudah ada di area tersebut.');
        $this->post(route('project.work-items.components', $project), ['targets' => [$drop => '10']])->assertSessionHas('status', '1 komponen ditambahkan ke daftar pekerjaan.');
        $this->assertSame(3, DB::table('project_work_items')->where('project_id', $project->id)->count());
        $this->get(route('project.show', [$project, 'tab' => 'work']))->assertOk()->assertSee('Instalasi kabel')->assertSee('Sudah ada di BDG-A, Tanpa area');
    }
}
