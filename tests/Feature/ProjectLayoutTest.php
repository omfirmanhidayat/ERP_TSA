<?php

namespace Tests\Feature;

use App\Models\Project;
use App\Models\ProjectType;
use App\Models\User;
use App\Services\ProjectWorkflow;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ProjectLayoutTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed(RoleSeeder::class);
        $this->actingAs(User::factory()->create()->assignRole('Super Admin'));
    }

    /** @param  list<string>  $hidden */
    private function parts(string $workflow, array $hidden): array
    {
        return array_values(array_diff(ProjectWorkflow::partKeys($workflow), $hidden));
    }

    public function test_a_new_project_picks_its_workflow_and_the_stages_tabs_and_sections_it_shows(): void
    {
        $nroType = ProjectType::factory()->create(['category' => 'nro']);
        $ikrType = ProjectType::factory()->create(['category' => 'ikr']);
        $this->get(route('project.create'))->assertOk()->assertSee('Alur project')->assertSee('data-workflow-panel="maintenance"', false)
            ->assertSee('section.contract.po')->assertSee('Tahapan &amp; bagian yang ditampilkan', false);

        $data = ['code' => 'IKR-01', 'name' => 'IKR Cimahi', 'status' => 'active', 'starts_on' => '2026-12-01', 'workflow' => 'ikr', 'parts_submitted' => 1];
        $this->post(route('project.store'), $data + ['project_type_id' => $nroType->id])->assertSessionHasErrors('project_type_id');

        $hidden = ['section.contract.subcontracts', 'section.contract.documents', 'section.contract.rates', 'tab.calendar', 'stage.install', 'section.field.progress'];
        $this->post(route('project.store'), $data + ['project_type_id' => $ikrType->id, 'parts' => $this->parts('ikr', $hidden)])->assertSessionHasNoErrors();
        $project = Project::where('code', 'IKR-01')->firstOrFail();
        $this->assertSame('ikr', $project->workflow);
        $this->assertEqualsCanonicalizing($hidden, $project->hidden_parts);

        $this->get(route('project.show', [$project, 'tab' => 'contract']))->assertOk()
            ->assertSee('Kontrak &amp; addendum', false)->assertSee('>PO<', false)->assertSee('Termin')->assertSee('>SPK<', false)
            ->assertDontSee('Subkon &amp; mandor', false)->assertDontSee('Model tagih &amp; tarif', false)->assertDontSee('Instalasi &amp; Material', false);
        $this->get(route('project.show', [$project, 'tab' => 'calendar']))->assertOk()->assertSee('Tahapan project');
        $this->get(route('project.show', [$project, 'tab' => 'field', 'section' => 'progress']))->assertOk()->assertDontSee('Progres harian')->assertSee('Kendala');

        $this->put(route('project.update', $project), ['workflow' => 'maintenance', 'project_type_id' => '', 'parts' => $this->parts('maintenance', ['stage.contract'])] + $data)
            ->assertSessionHasNoErrors();
        $project->refresh();
        $this->assertSame(['maintenance', ['stage.contract']], [$project->workflow, $project->hidden_parts]);
        $this->assertArrayNotHasKey('contract', ProjectWorkflow::visibleStages($project));
        $this->get(route('project.edit', $project))->assertOk()->assertSee('value="maintenance" selected', false);
        $this->get(route('project.guide'))->assertOk()->assertSee('bisa disembunyikan per project lewat Ubah Project');
        $this->get(route('project.guide', ['w' => 'ikr', 'p' => 'contract']))->assertOk()->assertSee('Unggah PO &amp; SPK', false);
    }

    public function test_purchase_orders_and_spk_are_kept_apart(): void
    {
        Storage::fake('local');
        $project = Project::factory()->create(['workflow' => 'ikr', 'status' => 'active']);
        $file = fn (string $name) => UploadedFile::fake()->create($name, 20, 'application/pdf');

        $this->post(route('project.work-orders.store', $project), ['kind' => 'po', 'number' => 'PO-77', 'title' => 'PO Desember', 'issued_on' => '2026-12-01', 'spk_file' => $file('po.pdf')])
            ->assertRedirect(route('project.show', [$project, 'tab' => 'contract', 'section' => 'po']));
        $this->post(route('project.work-orders.store', $project), ['number' => 'SPK-01', 'title' => 'SPK pasang', 'issued_on' => '2026-12-02', 'spk_file' => $file('spk.pdf')])->assertSessionHasNoErrors();
        $this->post(route('project.work-orders.store', $project), ['kind' => 'spk', 'number' => 'PO-77', 'title' => 'Ganda', 'issued_on' => '2026-12-02', 'spk_file' => $file('x.pdf')])->assertSessionHasErrors('number');

        $this->assertSame(['PO-77' => 'po', 'SPK-01' => 'spk'], DB::table('project_work_orders')->orderBy('number')->pluck('kind', 'number')->all());
        $this->get(route('project.show', [$project, 'tab' => 'contract', 'section' => 'po']))->assertOk()->assertSee('PO Desember')->assertDontSee('SPK pasang');
        $this->get(route('project.show', [$project, 'tab' => 'contract', 'section' => 'spk']))->assertOk()->assertSee('SPK pasang')->assertDontSee('PO Desember');
    }

    public function test_changing_a_type_workflow_moves_its_projects(): void
    {
        $type = ProjectType::factory()->create(['category' => 'nro']);
        $project = Project::factory()->create(['project_type_id' => $type->id, 'workflow' => 'nro', 'hidden_parts' => ['tab.gantt']]);

        $this->put(route('project.settings.update', ['types', $type->id]), ['code' => $type->code, 'name' => $type->name, 'category' => 'dismantle', 'is_active' => 1])->assertSessionHasNoErrors();
        $this->assertSame(['dismantle', null], [$project->refresh()->workflow, $project->hidden_parts]);
    }
}
