<?php

namespace Tests\Feature;

use App\Models\Project;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ProjectQualityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->travelTo('2026-12-09 10:00:00');
        $this->seed(RoleSeeder::class);
    }

    public function test_opname_is_verified_then_approved_and_printed_as_progress_minutes(): void
    {
        $this->actingAs(User::factory()->create()->assignRole('CTO'));
        $project = Project::factory()->create(['starts_on' => '2026-12-01']);
        $this->post(route('project.opnames.store', $project), ['period_end' => '2026-12-08'])->assertSessionHasErrors('period_end');

        $this->post(route('project.work-items.store', $project), ['name' => 'Tarik kabel', 'unit' => 'meter', 'target' => '1.000', 'production_period' => 'day']);
        $this->post(route('project.work-items.store', $project), ['name' => 'Tanam tiang', 'unit' => 'batang', 'target' => '10', 'production_period' => 'day']);
        [$cable, $pole] = DB::table('project_work_items')->orderBy('id')->pluck('id')->all();
        foreach ([['2026-12-05', $cable, '400'], ['2026-12-08', $cable, '200'], ['2026-12-09', $cable, '300'], ['2026-12-06', $pole, '5']] as [$date, $item, $volume]) {
            $this->post(route('project.progress.store', $project), ['report_date' => $date, 'project_work_item_id' => $item, 'volume' => $volume])->assertSessionHasNoErrors();
        }

        $this->post(route('project.opnames.store', $project), ['period_end' => '2026-12-08', 'notes' => 'Termin 1'])->assertSessionHasNoErrors();
        $opname = DB::table('project_opnames')->first();
        $this->assertSame('OPN-001', $opname->number);
        $lines = DB::table('project_opname_lines')->where('project_opname_id', $opname->id)->pluck('id', 'project_work_item_id');
        $this->assertDatabaseHas('project_opname_lines', ['id' => $lines[$cable], 'reported_milli' => 600_000]);
        $this->get(route('project.opnames.show', [$project, $opname->id]))->assertOk()->assertSee('Verifikasi opname')->assertSee('value="600"', false);

        $this->put(route('project.opnames.approve', [$project, $opname->id]), [])->assertSessionHasErrors('opname');
        $this->put(route('project.opnames.verify', [$project, $opname->id]), ['volumes' => [$lines[$cable] => 'enam ratus', $lines[$pole] => '5']])
            ->assertSessionHasErrors('volumes.'.$lines[$cable]);
        $this->put(route('project.opnames.verify', [$project, $opname->id]), ['volumes' => [$lines[$cable] => '550', $lines[$pole] => '5']])->assertSessionHasNoErrors();
        $this->put(route('project.opnames.approve', [$project, $opname->id]), [
            'volumes' => [$lines[$cable] => '500', $lines[$pole] => '4'], 'approved_on' => '2026-12-09', 'client_signer' => 'Budi, Waspang',
        ])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('project_opnames', ['id' => $opname->id, 'status' => 'approved', 'client_signer' => 'Budi, Waspang']);
        $this->assertDatabaseHas('project_opname_lines', ['id' => $lines[$cable], 'verified_milli' => 550_000, 'approved_milli' => 500_000]);
        $this->delete(route('project.opnames.destroy', [$project, $opname->id]))->assertSessionHasErrors('opname');

        $this->get(route('project.show', $project))->assertOk()->assertViewHas('approvedProgress', 45);
        $this->get(route('project.show', [$project, 'tab' => 'quality']))->assertOk()->assertSee('OPN-001')->assertSee('45%');

        $this->post(route('project.acceptances.store', $project), ['kind' => 'progress', 'number' => 'BA/001', 'signed_on' => '2026-12-09', 'first_party' => 'PT Client', 'second_party' => 'Kami'])
            ->assertSessionHasErrors('project_opname_id');
        $this->post(route('project.acceptances.store', $project), [
            'kind' => 'progress', 'number' => 'BA/001', 'signed_on' => '2026-12-09', 'project_opname_id' => $opname->id, 'first_party' => 'PT Client', 'second_party' => 'Kami',
        ])->assertRedirect();
        $acceptance = DB::table('project_acceptances')->first();
        $this->assertSame(45, (int) $acceptance->progress_percent);
        $this->get(route('project.acceptances.print', [$project, $acceptance->id]))->assertOk()->assertSee('Berita Acara Progres Pekerjaan')->assertSee('45%')->assertSee('PT Client');
        $this->post(route('project.acceptances.store', $project), ['kind' => 'bast1', 'number' => 'BA/001', 'signed_on' => '2026-12-09', 'first_party' => 'PT Client', 'second_party' => 'Kami'])
            ->assertSessionHasErrors('number');

        $this->actingAs(User::factory()->create()->assignRole('HR Admin'))
            ->post(route('project.opnames.store', $project), ['period_end' => '2026-12-08'])->assertForbidden();
    }

    public function test_qc_checklists_flag_rework_until_it_is_done(): void
    {
        $this->actingAs(User::factory()->create()->assignRole('Super Admin'));
        $project = Project::factory()->create();
        $this->post(route('project.settings.qc.store'), ['name' => 'Pasang baru pelanggan', 'items' => "A\nB", 'is_active' => 1])->assertSessionHasErrors('name');
        $this->post(route('project.settings.qc.store'), ['name' => 'Splicing', 'items' => "Redaman sambungan\n\nTray rapi\nRedaman sambungan", 'is_active' => 1])
            ->assertRedirect(route('project.settings.qc'));
        $template = DB::table('project_qc_templates')->where('name', 'Splicing')->first();
        $this->assertSame(['Redaman sambungan', 'Tray rapi'], json_decode($template->items, true));
        $this->get(route('project.settings.qc'))->assertOk()->assertSee('Splicing')->assertSee('Instalasi ODP');

        $check = ['project_qc_template_id' => $template->id, 'title' => 'Closure JB-01', 'checked_on' => '2026-12-09'];
        $this->post(route('project.qc.store', $project), $check + ['results' => ['pass']])->assertSessionHasErrors('results');
        $this->post(route('project.qc.store', $project), $check + ['results' => ['pass', 'fail']])->assertSessionHasErrors('rework_note');
        $this->post(route('project.qc.store', $project), $check + ['results' => ['pass', 'fail'], 'rework_note' => 'Rapikan tray', 'rework_due' => '2026-12-11'])->assertSessionHasNoErrors();
        $this->post(route('project.qc.store', $project), array_replace($check, ['title' => 'Closure JB-02']) + ['results' => ['pass', 'na']])->assertSessionHasNoErrors();
        $this->assertSame(['rework', 'passed'], DB::table('project_qc_checks')->orderBy('id')->pluck('status')->all());

        $this->get(route('project.show', [$project, 'tab' => 'quality', 'section' => 'qc']))->assertOk()
            ->assertViewHas('reworkCount', 1)->assertSee('Rapikan tray')->assertSee('✕ Tray rapi')->assertSee('Rework selesai');
        $rework = DB::table('project_qc_checks')->where('status', 'rework')->value('id');
        $this->patch(route('project.qc.rework', [$project, $rework]))->assertSessionHasNoErrors();
        $this->assertDatabaseHas('project_qc_checks', ['id' => $rework, 'status' => 'reworked', 'rework_done_on' => '2026-12-09']);
        $this->patch(route('project.qc.rework', [$project, $rework]))->assertNotFound();
    }

    public function test_project_documents_are_private_files_on_the_contract_tab(): void
    {
        Storage::fake('local');
        $this->actingAs(User::factory()->create()->assignRole('Super Admin'));
        $project = Project::factory()->create();

        $this->post(route('project.documents.store', $project), ['category' => 'asbuilt', 'title' => 'As-built cluster A', 'document' => UploadedFile::fake()->create('virus.exe', 10)])
            ->assertSessionHasErrors('document');
        $this->post(route('project.documents.store', $project), ['category' => 'asbuilt', 'title' => 'As-built cluster A', 'document' => UploadedFile::fake()->create('asbuilt.pdf', 20, 'application/pdf')])
            ->assertRedirect(route('project.show', [$project, 'tab' => 'contract', 'section' => 'documents']));
        $document = DB::table('project_documents')->first();
        Storage::disk('local')->assertExists($document->file_path);

        $this->get(route('project.show', [$project, 'tab' => 'contract', 'section' => 'documents']))->assertOk()->assertSee('As-built cluster A')->assertSee('As-built drawing');
        $this->get(route('project.documents.download', [$project, $document->id]))->assertOk()->assertDownload('asbuilt.pdf');
        $this->actingAs(User::factory()->create()->assignRole('HR Admin'))->get(route('project.documents.download', [$project, $document->id]))->assertForbidden();

        $this->actingAs(User::factory()->create()->assignRole('Super Admin'))->delete(route('project.documents.destroy', [$project, $document->id]))->assertSessionHasNoErrors();
        Storage::disk('local')->assertMissing($document->file_path);
    }
}
