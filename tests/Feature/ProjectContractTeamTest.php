<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\Project;
use App\Models\ProjectType;
use App\Models\User;
use App\Services\ModuleConnections;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ProjectContractTeamTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->travelTo('2026-12-09 10:00:00');
        $this->seed(RoleSeeder::class);
    }

    public function test_contracts_and_addenda_set_the_contract_value_and_terms_stay_within_one_hundred_percent(): void
    {
        Storage::fake('local');
        $this->actingAs(User::factory()->create()->assignRole('Super Admin'));
        $project = Project::factory()->create(['starts_on' => '2026-12-01', 'ends_on' => '2027-01-31', 'contract_value' => null]);

        $this->post(route('project.contracts.store', $project), [
            'kind' => 'contract', 'number' => 'KTR/001', 'signed_on' => '2026-11-28', 'value' => '100.000.000',
            'contract_file' => UploadedFile::fake()->create('kontrak.pdf', 20, 'application/pdf'),
        ])->assertRedirect(route('project.show', [$project, 'tab' => 'contract', 'section' => 'contracts']));
        $this->assertSame(100_000_000, $project->fresh()->contract_value);
        $this->post(route('project.contracts.store', $project), ['kind' => 'addendum', 'number' => 'KTR/001', 'signed_on' => '2026-12-05'])
            ->assertSessionHasErrors('number');
        $this->post(route('project.contracts.store', $project), [
            'kind' => 'addendum', 'number' => 'ADD/001', 'signed_on' => '2026-12-05', 'value' => '120.000.000', 'ends_on' => '2027-02-28',
        ])->assertSessionHasNoErrors();
        $project->refresh();
        $this->assertSame(120_000_000, $project->contract_value);
        $this->assertSame('2027-02-28', $project->ends_on->toDateString());

        $contract = DB::table('project_contracts')->where('number', 'KTR/001')->first();
        Storage::disk('local')->assertExists($contract->file_path);
        $this->get(route('project.contracts.download', [$project, $contract->id]))->assertOk()->assertDownload('kontrak.pdf');
        $this->actingAs(User::factory()->create()->assignRole('HR Admin'))
            ->get(route('project.contracts.download', [$project, $contract->id]))->assertForbidden();
        $this->actingAs(User::factory()->create()->assignRole('Super Admin'));

        $this->post(route('project.terms.store', $project), ['name' => 'Uang muka', 'percent' => '30', 'planned_on' => '2026-12-10'])->assertSessionHasNoErrors();
        $this->post(route('project.terms.store', $project), ['name' => 'BAST', 'percent' => '70,5', 'retention_percent' => '5'])->assertSessionHasErrors('percent');
        $this->post(route('project.terms.store', $project), ['name' => 'BAST', 'percent' => '70', 'retention_percent' => '5'])->assertSessionHasNoErrors();
        $term = DB::table('project_payment_terms')->where('name', 'Uang muka')->value('id');
        $this->put(route('project.terms.update', [$project, $term]), ['name' => 'Uang muka', 'percent' => '31'])->assertSessionHasErrors('percent');
        $this->put(route('project.terms.update', [$project, $term]), ['name' => 'Uang muka 20%', 'percent' => '20'])->assertSessionHasNoErrors();

        $this->get(route('project.show', [$project, 'tab' => 'contract']))->assertOk()->assertSee('ADD/001')->assertSee('Termin');
        $this->get(route('project.show', [$project, 'tab' => 'contract', 'section' => 'terms']))->assertOk()
            ->assertSee('Uang muka 20%')->assertSee('Rp 84.000.000')->assertSee('Rp 4.200.000');
        $this->get(route('project.show', [$project, 'tab' => 'spk']))->assertOk()->assertViewHas('tab', 'contract');

        $addendum = DB::table('project_contracts')->where('number', 'ADD/001')->value('id');
        $this->delete(route('project.contracts.destroy', [$project, $addendum]))->assertSessionHasNoErrors();
        $this->assertSame(100_000_000, $project->fresh()->contract_value);
        $this->delete(route('project.contracts.destroy', [$project, $contract->id]))->assertSessionHasNoErrors();
        Storage::disk('local')->assertMissing($contract->file_path);
    }

    public function test_crews_use_project_employees_and_follow_the_hris_link(): void
    {
        $this->actingAs(User::factory()->create()->assignRole('Super Admin'));
        $project = Project::factory()->create();
        [$foreman, $technician, $outsider] = collect(['Mandor Satu', 'Teknisi Dua', 'Luar Project'])
            ->map(fn (string $name, int $index) => Employee::create(['employee_number' => 'REG-0'.$index, 'full_name' => $name, 'join_date' => '2026-01-01']))->all();
        $project->employees()->attach([$foreman->id, $technician->id]);

        $this->post(route('project.teams.store', $project), ['name' => 'Regu A', 'leader_employee_id' => $foreman->id, 'member_ids' => [$outsider->id]])
            ->assertSessionHasErrors('member_ids.0');
        $this->post(route('project.teams.store', $project), ['name' => 'Regu A', 'leader_employee_id' => $foreman->id, 'member_ids' => [$technician->id]])
            ->assertRedirect(route('project.show', [$project, 'tab' => 'employees']));
        $team = DB::table('project_teams')->where('name', 'Regu A')->value('id');
        $this->assertSame(2, DB::table('project_team_members')->where('project_team_id', $team)->count());
        $this->post(route('project.teams.store', $project), ['name' => 'Regu B', 'member_ids' => [$technician->id]])
            ->assertSessionHasErrors('member_ids');

        $this->get(route('project.show', [$project, 'tab' => 'employees']))->assertOk()->assertSee('Regu A')->assertSee('Mandor Satu');
        $this->get(route('project.show', $project))->assertOk()->assertSee('Regu A · 2 orang');

        $this->delete(route('project.employees.release', [$project, $foreman]))->assertSessionHasNoErrors();
        $this->assertNull(DB::table('project_teams')->where('id', $team)->value('leader_employee_id'));
        $this->assertSame(1, DB::table('project_team_members')->where('project_team_id', $team)->count());

        app(ModuleConnections::class)->save([], array_values(array_diff(array_keys(ModuleConnections::LINKS), ['hris_project'])));
        $this->put(route('project.teams.update', [$project, $team]), ['name' => 'Regu A1'])->assertForbidden();
        $this->get(route('project.show', $project))->assertOk()->assertDontSee('Regu A')->assertDontSee('PIC');
        $this->put(route('project.update', $project), [
            'code' => $project->code, 'name' => $project->name, 'status' => 'active', 'starts_on' => '2026-11-09', 'pic_employee_id' => $technician->id,
        ])->assertSessionHasErrors('pic_employee_id');
    }

    public function test_project_type_templates_fill_a_new_project_schedule_once(): void
    {
        $this->actingAs(User::factory()->create()->assignRole('CTO'));
        $type = ProjectType::where('code', 'IKR')->firstOrFail();
        DB::table('project_type_milestones')->where('project_type_id', $type->id)->delete();
        $this->put(route('project.settings.update', ['types', $type->id]), ['code' => 'IKR', 'name' => $type->name, 'category' => 'ikr', 'is_active' => 1])
            ->assertSessionHasNoErrors();
        $this->assertSame('ikr', $type->fresh()->category);

        $this->post(route('project.settings.template.store', $type), ['name' => 'Survei', 'kind' => 'task', 'start_day' => 0])->assertSessionHasErrors('duration_days');
        $this->post(route('project.settings.template.store', $type), ['name' => 'Survei', 'kind' => 'task', 'start_day' => 0, 'duration_days' => 3])->assertSessionHasNoErrors();
        $this->post(route('project.settings.template.store', $type), ['name' => 'BAST', 'kind' => 'milestone', 'start_day' => 30])->assertSessionHasNoErrors();
        $this->get(route('project.settings', 'types'))->assertOk()->assertSee('2 baris');
        $this->get(route('project.settings.template', $type))->assertOk()->assertSee('Survei')->assertSee('3 hari');
        $this->get(route('project.guide', ['p' => 'planning']))->assertOk()->assertSee('Jenis &amp; Template', false);
        $this->get(route('project.guide', ['p' => 'contract']))->assertOk()->assertSee('Bagi menjadi termin')->assertSee('Kontrak subkon &amp; mandor', false);

        $pic = Employee::create(['employee_number' => 'PIC-01', 'full_name' => 'Penanggung Jawab', 'join_date' => '2026-01-01']);
        $this->get(route('project.create'))->assertOk()->assertSee('Isi jadwal dari template Jenis Project')->assertSee('Penanggung Jawab');
        $this->post(route('project.store'), [
            'code' => 'PRJ-TPL', 'name' => 'Project Template', 'status' => 'planning', 'starts_on' => '2026-12-10',
            'project_type_id' => $type->id, 'use_template' => 1, 'pic_employee_id' => $pic->id, 'contract_value' => '50.000.000',
        ])->assertSessionHasNoErrors();
        $project = Project::where('code', 'PRJ-TPL')->firstOrFail();
        $this->assertSame([$pic->id, 50_000_000], [$project->pic_employee_id, $project->contract_value]);
        $this->assertDatabaseHas('project_milestones', ['project_id' => $project->id, 'name' => 'Survei', 'kind' => 'task', 'starts_on' => '2026-12-10', 'due_on' => '2026-12-12']);
        $this->assertDatabaseHas('project_milestones', ['project_id' => $project->id, 'name' => 'BAST', 'kind' => 'milestone', 'starts_on' => null, 'due_on' => '2027-01-09']);

        $this->get(route('project.show', [$project, 'tab' => 'timeline']))->assertOk()->assertSee('Terapkan template');
        $this->post(route('project.template.apply', $project))->assertSessionHas('status', 'Semua jadwal template sudah ada di project ini.');
        $this->assertSame(2, DB::table('project_milestones')->where('project_id', $project->id)->count());

        $row = DB::table('project_type_milestones')->where('name', 'BAST')->value('id');
        $this->delete(route('project.settings.template.destroy', [$type, $row]))->assertSessionHasNoErrors();
        $this->assertSame(1, DB::table('project_type_milestones')->where('project_type_id', $type->id)->count());
    }
}
