<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\InventoryItem;
use App\Models\InventoryUom;
use App\Models\InventoryWarehouse;
use App\Models\PayrollPeriod;
use App\Models\Project;
use App\Models\User;
use App\Services\ModuleConnections;
use App\Services\ProjectFieldWork;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ProjectFieldWorkTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->travelTo('2026-12-09 10:00:00');
        $this->seed(RoleSeeder::class);
    }

    public function test_volumes_are_read_in_indonesian_notation(): void
    {
        $this->assertSame(1_250_500, ProjectFieldWork::milli('1.250,5'));
        $this->assertSame(12_500, ProjectFieldWork::milli('12,5'));
        $this->assertSame(12_500, ProjectFieldWork::milli('12.5'));
        $this->assertSame(1_250_000, ProjectFieldWork::milli('1.250'));
        $this->assertNull(ProjectFieldWork::milli('12,3456'));
        $this->assertNull(ProjectFieldWork::milli('abc'));
        $this->assertSame('1.250,5', ProjectFieldWork::quantity(1_250_500));
    }

    public function test_work_items_track_daily_progress_with_photo_and_position(): void
    {
        Storage::fake('local');
        $this->actingAs(User::factory()->create()->assignRole('CTO'));
        $project = Project::factory()->create(['starts_on' => '2026-12-01']);

        $this->post(route('project.areas.store', $project), ['code' => 'cl-01', 'name' => 'Cluster Melati'])->assertSessionHasNoErrors();
        $area = DB::table('project_areas')->where('code', 'CL-01')->value('id');
        $this->post(route('project.areas.store', $project), ['code' => 'CL-01', 'name' => 'Ganda'])->assertSessionHasErrors('code');
        $this->post(route('project.work-items.store', $project), ['project_area_id' => $area, 'name' => 'Tarik kabel', 'unit' => 'meter', 'target' => 'seribu', 'production_period' => 'day'])
            ->assertSessionHasErrors('target');
        $this->post(route('project.work-items.store', $project), [
            'project_area_id' => $area, 'name' => 'Tarik kabel', 'unit' => 'meter', 'target' => '1.000', 'production_target' => '200', 'production_period' => 'day',
        ])->assertRedirect(route('project.show', [$project, 'tab' => 'work']));
        $this->post(route('project.work-items.store', $project), ['name' => 'Tanam tiang', 'unit' => 'batang', 'target' => '10', 'production_period' => 'week'])->assertSessionHasNoErrors();
        [$cable, $pole] = DB::table('project_work_items')->orderBy('id')->pluck('id')->all();

        $this->post(route('project.progress.store', $project), [
            'report_date' => '2026-12-09', 'project_work_item_id' => $cable, 'volume' => '150,5', 'notes' => 'Ruas A',
            'photo' => UploadedFile::fake()->image('bukti.jpg', 800, 600), 'latitude' => '-6.2000000', 'longitude' => '106.8166660',
        ])->assertRedirect(route('project.show', [$project, 'tab' => 'field', 'section' => 'progress']));
        $this->post(route('project.progress.store', $project), ['report_date' => '2026-12-10', 'project_work_item_id' => $pole, 'volume' => '20'])->assertSessionHasErrors('report_date');
        $this->post(route('project.progress.store', $project), ['report_date' => '2026-12-08', 'project_work_item_id' => $pole])->assertSessionHasErrors('volume');
        $this->post(route('project.progress.store', $project), ['report_date' => '2026-12-08', 'project_work_item_id' => $pole, 'volume' => '20'])->assertSessionHasNoErrors();

        $report = DB::table('project_daily_reports')->where('project_work_item_id', $cable)->first();
        Storage::disk('local')->assertExists($report->photo_path);
        $this->get(route('project.progress.photo', [$project, $report->id]))->assertOk();

        $items = app(ProjectFieldWork::class)->workItems($project);
        $this->assertSame([150_500, 15], [$items->firstWhere('id', $cable)->done_milli, $items->firstWhere('id', $cable)->percent]);
        $this->assertSame(100, $items->firstWhere('id', $pole)->percent);
        $this->assertSame(58, ProjectFieldWork::physicalProgress($items));

        $this->get(route('project.show', [$project, 'tab' => 'work']))->assertOk()->assertSee('Cluster Melati')->assertSee('150,5 meter')->assertSee('Hari ini: 150,5');
        $this->get(route('project.show', [$project, 'tab' => 'field']))->assertOk()->assertSee('Ruas A')->assertSee('google.com/maps?q=-6.2000000,106.8166660', false);
        $this->get(route('project.show', $project))->assertOk()->assertViewHas('fieldSummary', fn (array $summary) => $summary['physical'] === 58);

        $this->delete(route('project.areas.destroy', [$project, $area]))->assertSessionHasErrors('area');
        $this->delete(route('project.work-items.destroy', [$project, $cable]))->assertSessionHasErrors('item');
        $this->delete(route('project.progress.destroy', [$project, $report->id]))->assertSessionHasNoErrors();
        Storage::disk('local')->assertMissing($report->photo_path);

        $this->actingAs(User::factory()->create()->assignRole('HR Admin'))
            ->post(route('project.progress.store', $project), ['report_date' => '2026-12-09', 'notes' => 'Coba'])->assertForbidden();
    }

    public function test_work_orders_feed_crew_counts_and_the_payroll_bonus_form(): void
    {
        $this->actingAs(User::factory()->create()->assignRole('Super Admin'));
        $project = Project::factory()->create();
        [$lead, $member, $solo] = collect(['Mandor', 'Anggota', 'Teknisi'])
            ->map(fn (string $name, int $index) => Employee::create(['employee_number' => 'WO-0'.$index, 'full_name' => $name, 'join_date' => '2026-01-01']))->all();
        $project->employees()->attach([$lead->id, $member->id, $solo->id]);
        $this->post(route('project.teams.store', $project), ['name' => 'Regu A', 'leader_employee_id' => $lead->id, 'member_ids' => [$member->id]])->assertSessionHasNoErrors();
        $team = DB::table('project_teams')->value('id');

        $order = ['type' => 'install', 'title' => 'Pasang baru', 'scheduled_on' => '2026-12-05'];
        $this->post(route('project.field-orders.store', $project), $order + ['project_team_id' => $team])->assertSessionHasNoErrors();
        $this->post(route('project.field-orders.store', $project), array_replace($order, ['employee_id' => $solo->id, 'type' => 'maintenance']))->assertSessionHasNoErrors();
        $this->post(route('project.field-orders.store', $project), array_replace($order, ['type' => 'dismantle']))->assertSessionHasNoErrors();
        $this->assertSame(['WO-0001', 'WO-0002', 'WO-0003'], DB::table('project_field_orders')->orderBy('id')->pluck('number')->all());
        [$teamOrder, $soloOrder, $spare] = DB::table('project_field_orders')->orderBy('id')->pluck('id')->all();

        $this->patch(route('project.field-orders.complete', [$project, $teamOrder]))->assertSessionHasNoErrors();
        $this->put(route('project.field-orders.update', [$project, $soloOrder]), array_replace($order, ['type' => 'maintenance', 'employee_id' => $solo->id, 'status' => 'done', 'completed_on' => '2026-12-07']))
            ->assertSessionHasNoErrors();
        $this->assertDatabaseHas('project_field_orders', ['id' => $soloOrder, 'completed_on' => '2026-12-07']);
        $this->delete(route('project.field-orders.destroy', [$project, $teamOrder]))->assertSessionHasErrors('order');
        $this->delete(route('project.field-orders.destroy', [$project, $spare]))->assertSessionHasNoErrors();

        $counts = app(ProjectFieldWork::class)->completedOrderCounts($project, '2026-12-01', '2026-12-31');
        $this->assertSame([$lead->id => 1, $member->id => 1, $solo->id => 1], $counts->sortKeys()->all());
        $this->get(route('project.show', [$project, 'tab' => 'field', 'section' => 'orders', 'type' => 'maintenance']))->assertOk()
            ->assertSee('WO-0002')->assertDontSee('WO-0001');

        $period = PayrollPeriod::create(['period_code' => '2026-12', 'starts_on' => '2026-12-01', 'ends_on' => '2026-12-31', 'payment_date' => '2026-12-31', 'status' => 'draft']);
        DB::table('payroll_project_wo_schemes')->insert(['project_id' => $project->id, 'rules' => json_encode(['use_tier_base' => false, 'bonus_mode' => 'flat', 'flat_fee' => 10_000, 'tiers' => []]), 'version' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $this->get(route('hris.payroll.wo-bonuses.index', ['period' => $period, 'project' => $project->id]))->assertOk()
            ->assertSee('Isi dari WO Project')->assertSee('data-wo-project="1"', false);
    }

    public function test_issues_are_resolved_with_a_note_and_material_comes_from_inventory(): void
    {
        $this->actingAs(User::factory()->create()->assignRole('Super Admin'));
        $project = Project::factory()->create();
        $this->post(route('project.issues.store', $project), ['title' => 'Izin galian', 'severity' => 'high', 'reported_on' => '2026-12-08'])->assertSessionHasNoErrors();
        $issue = DB::table('project_issues')->value('id');
        $this->get(route('project.show', $project))->assertOk()->assertViewHas('fieldSummary', fn (array $summary) => $summary['high_issues'] === 1);
        $this->put(route('project.issues.update', [$project, $issue]), ['status' => 'resolved'])->assertSessionHasErrors('resolution');
        $this->put(route('project.issues.update', [$project, $issue]), ['status' => 'resolved', 'resolution' => 'Izin terbit'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('project_issues', ['id' => $issue, 'status' => 'resolved', 'resolved_on' => '2026-12-09']);
        $this->get(route('project.show', [$project, 'tab' => 'field', 'section' => 'issues']))->assertOk()->assertSee('Penyelesaian: Izin terbit');

        $item = InventoryItem::create(['code' => 'DC-01', 'name' => 'Kabel dropcore', 'base_uom_id' => InventoryUom::where('code', 'MTR')->value('id')]);
        $warehouse = InventoryWarehouse::create(['code' => 'WH-PRJ', 'name' => 'Gudang Project']);
        foreach ([['issue', 300, 'out', 600_000], ['return_field', 50, 'in', 100_000]] as [$type, $qty, $direction, $cost]) {
            DB::table('inventory_movements')->insert([
                'document_number' => strtoupper($type), 'transaction_type' => $type, 'movement_date' => '2026-12-08', 'item_id' => $item->id,
                'warehouse_id' => $warehouse->id, 'direction' => $direction, 'base_qty' => $qty, 'signed_qty' => $direction === 'out' ? -$qty : $qty,
                'total_cost' => $cost, 'project_id' => $project->id, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        DB::table('project_rab_items')->insert(['project_id' => $project->id, 'inventory_item_id' => $item->id, 'category' => 'material',
            'description' => 'Dropcore', 'unit' => 'meter', 'quantity_milli' => 200_000, 'unit_price' => 2_000]);

        $this->get(route('project.show', [$project, 'tab' => 'inventory']))->assertOk()->assertSee('Kabel dropcore')
            ->assertViewHas('materials', fn ($rows) => $rows->first()->net == 250 && $rows->first()->planned == 200)
            ->assertSee('Minta material');
        $this->get(route('inventory.requests.index', ['project_id' => $project->id]))->assertOk()->assertSee('data-autoopen', false);
        $this->get(route('project.rab.index', ['project_id' => $project->id]))->assertOk()->assertSee('Barang Inventory')->assertSee('data-unit="MTR"', false);
        $this->put(route('project.rab.update', $project), ['revision' => 0, 'items' => [[
            'category' => 'material', 'description' => 'Dropcore', 'unit' => 'meter', 'quantity' => '220', 'unit_price' => '2.000', 'inventory_item_id' => $item->id,
        ]]])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('project_rab_items', ['project_id' => $project->id, 'inventory_item_id' => $item->id, 'quantity_milli' => 220_000]);

        app(ModuleConnections::class)->save([], array_values(array_diff(array_keys(ModuleConnections::LINKS), ['inventory_project'])));
        $this->get(route('project.show', [$project, 'tab' => 'inventory']))->assertOk()->assertDontSee('Kabel dropcore');
    }
}
