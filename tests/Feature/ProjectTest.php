<?php

namespace Tests\Feature;

use App\Models\Asset;
use App\Models\AssetBranch;
use App\Models\AssetCategory;
use App\Models\AssetItem;
use App\Models\Employee;
use App\Models\OrganizationalUnit;
use App\Models\Position;
use App\Models\Project;
use App\Models\User;
use App\Models\WorkShift;
use App\Models\WorkSite;
use App\Services\Branding;
use App\Services\ProjectRequirements;
use Database\Seeders\ProjectDemoSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ProjectTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->travelTo('2026-12-09 10:00:00');
        $this->seed(RoleSeeder::class);
    }

    public function test_a_project_can_be_created_and_its_milestones_control_progress(): void
    {
        $this->actingAs(User::factory()->create()->assignRole('Super Admin'));
        $this->get(route('project.create'))->assertOk()->assertSee('Rincian Project');
        $this->post(route('project.store'), [
            'code' => 'PRJ-TSA', 'name' => 'Pemasangan FTTH', 'status' => 'active',
            'starts_on' => '2026-12-01', 'ends_on' => '2027-01-05', 'budget' => '27.000.000',
        ])->assertSessionHasNoErrors();
        $project = Project::where('code', 'PRJ-TSA')->firstOrFail();
        $this->assertSame(27_000_000, $project->budget);

        $this->get(route('project.index'))->assertOk()->assertSee('Pemasangan FTTH')->assertSee('Distribusi status')->assertSee('Agenda 30 hari');
        $this->get(route('project.guide'))->assertOk()->assertSee('Tahapan Project')->assertSee('Kualitas & Serah Terima');
        $this->get(route('project.guide', ['p' => 'planning']))->assertOk()->assertSee('Susun &amp; revisi RAB', false);
        $this->get(route('project.guide', ['p' => 'operations']))->assertOk()->assertSee('Bonus WO');
        $this->get(route('project.guide', ['p' => 'finance']))->assertOk()->assertSee('RAB vs Aktual');
        $this->post(route('project.milestones.store', $project), ['name' => 'Survei', 'due_on' => '2026-12-08'])->assertSessionHasNoErrors();
        $milestone = DB::table('project_milestones')->value('id');
        $this->patch(route('project.milestones.complete', [$project, $milestone]), ['done' => 1])->assertSessionHasNoErrors();
        $this->get(route('project.show', $project))->assertOk()->assertViewHas('progress', 100)->assertSee('1 dari 1 milestone')
            ->assertViewHas('tabs', fn (array $tabs) => $tabs['employees'] === 'Tim');

        $other = Project::factory()->create();
        $this->patch(route('project.milestones.complete', [$other, $milestone]), ['done' => 0])->assertNotFound();
        $this->get(route('report.projects', ['project_id' => $project->id]))->assertOk()->assertSee('Pemasangan FTTH')
            ->assertViewHas('projects', fn ($rows) => $rows->getCollection()->modelKeys() === [$project->id]);
    }

    public function test_hris_assignments_and_asset_receipts_feed_the_project_overview(): void
    {
        $project = Project::factory()->create();
        $other = Project::factory()->create();
        $unit = OrganizationalUnit::create(['name' => 'Tim Uji Project', 'code' => 'UJI-PRJ', 'unit_type' => 'division']);
        $parent = Position::create(['name' => 'Supervisor Project', 'code' => 'UJI-PRJ-ATASAN', 'rank' => 8, 'organizational_unit_id' => $unit->id]);
        $position = Position::create(['name' => 'Teknisi Project', 'code' => 'UJI-PRJ', 'rank' => 9, 'parent_id' => $parent->id, 'organizational_unit_id' => $unit->id]);
        $manager = Employee::create(['employee_number' => 'UJI-PRJ-ATASAN', 'full_name' => 'Atasan Uji Project', 'position_id' => $parent->id,
            'employment_status' => 'active', 'employment_type' => 'permanent', 'join_date' => '2026-11-01']);
        $shift = WorkShift::create(['code' => 'PRJ-UJI', 'name' => 'Shift Project', 'start_time' => '08:00', 'end_time' => '17:00', 'work_days' => [1, 2, 3, 4, 5], 'is_active' => true]);
        $site = WorkSite::create(['code' => 'PRJ-UJI', 'name' => 'Lokasi Project', 'latitude' => -6.2, 'longitude' => 106.8, 'geofence_radius_meters' => 100, 'is_active' => true]);
        $this->actingAs(User::factory()->create()->assignRole('HR Admin'));
        $this->get(route('hris.employees.create'))->assertOk()->assertSee('Tanpa penugasan baru');
        $this->post(route('hris.employees.store'), [
            'employee_number' => 'UJI-PRJ-01', 'full_name' => 'Tim Uji Jaringan',
            'position_id' => $position->id, 'organizational_unit_id' => $unit->id, 'employment_status' => 'active',
            'employment_type' => 'permanent', 'join_date' => '2026-11-01', 'project_id' => $project->id,
            'manager_id' => $manager->id, 'work_shift_id' => $shift->id, 'work_site_ids' => [$site->id],
            'identity_number' => '3275999900000098', 'bank_name' => 'BCA', 'bank_account_number' => '1234567890', 'bank_account_name' => 'Tim Uji Jaringan',
        ])->assertSessionHasNoErrors();
        $employee = Employee::where('employee_number', 'UJI-PRJ-01')->firstOrFail();
        $this->assertDatabaseHas('project_employee', ['employee_id' => $employee->id, 'project_id' => $project->id]);
        $this->get(route('hris.employees.index', ['project_id' => $other->id]))->assertOk()
            ->assertViewHas('employees', fn ($employees) => $employees->isEmpty());
        $this->get(route('project.show', [$project, 'tab' => 'employees']))->assertOk()->assertSee('Tim Uji Jaringan');

        $this->actingAs(User::factory()->create()->assignRole('Warehouse'));
        $branch = AssetBranch::create(['code' => 'UJP', 'name' => 'Gudang Project']);
        $category = AssetCategory::create(['code' => 'UJP', 'name' => 'Peralatan Project']);
        $item = AssetItem::create(['code' => 'UJP-01', 'asset_category_id' => $category->id, 'name' => 'Alat Ukur Jaringan']);
        $this->post(route('asset.transactions.store', 'in'), [
            'reason' => 'purchase', 'transacted_on' => '2026-12-08', 'asset_branch_id' => $branch->id, 'asset_item_id' => $item->id,
            'quantity' => 2, 'unit_cost' => 1_500_000, 'condition' => 'good', 'project_id' => $project->id,
        ])->assertSessionHasNoErrors();
        $asset = Asset::where('project_id', $project->id)->firstOrFail();
        $this->assertDatabaseHas('asset_transactions', ['type' => 'in', 'project_id' => $project->id]);
        $this->get(route('asset.assets.index', ['project_id' => $other->id]))->assertOk()->assertDontSee($asset->asset_tag);
        $this->post(route('project.assets.assign', $other), ['asset_id' => $asset->id])->assertSessionHasErrors('asset_id');
        $this->get(route('project.show', [$project, 'tab' => 'assets']))->assertOk()->assertSee('Alat Ukur Jaringan');
        $this->get(route('project.show', $project))->assertOk()->assertViewHas('assetCount', 2)->assertDontSee('Beban aktual');
    }

    public function test_invoice_settlement_and_inventory_keep_their_project_and_calc_cost_once(): void
    {
        $this->actingAs(User::factory()->create()->assignRole('Finance'));
        $project = Project::factory()->create();
        $another = Project::factory()->create();
        $this->post(route('accounting.documents.store'), [
            'kind' => 'bill', 'number' => 'UJI-PROJECT', 'party' => 'Vendor Uji', 'description' => 'Jasa inspeksi',
            'date' => '2026-12-07', 'due_date' => '2026-12-09', 'account_id' => $this->account('6100'), 'amount' => '1.200.000',
            'project_id' => $project->id,
        ])->assertSessionHasNoErrors();
        $document = DB::table('accounting_documents')->value('id');
        $this->post(route('accounting.documents.post', $document))->assertSessionHasNoErrors();
        $this->post(route('accounting.documents.settle', $document), [
            'date' => '2026-12-08', 'account_id' => $this->account('1110'), 'amount' => 600_000, 'project_id' => $another->id,
        ])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('accounting_journals', ['document_id' => $document, 'source' => 'settlement', 'project_id' => $project->id]);

        $this->get(route('accounting.create', ['inventory', 'preset' => 'issue', 'project_id' => $project->id]))->assertOk()->assertSee('name="project_id"', false);
        $this->post(route('accounting.entries.store', 'inventory'), [
            'date' => '2026-12-08', 'description' => 'Material untuk proyek', 'amount' => '500.000', 'preset' => 'issue',
            'debit_account' => $this->account('5112'), 'credit_account' => $this->account('1300'), 'project_id' => $project->id,
        ])->assertSessionHasNoErrors();
        $this->get(route('project.show', [$project, 'tab' => 'inventory']))->assertOk()->assertSee('Material untuk proyek')->assertSee('Rp 500.000');
        $this->get(route('project.show', [$project, 'tab' => 'finance']))->assertOk()
            ->assertViewHas('expense', 1_700_000)->assertViewHas('cashOut', 600_000)->assertSee('Jasa inspeksi');
        $this->get(route('accounting.section', ['inventory', 'project_id' => $another->id]))->assertOk()->assertDontSee('Material untuk proyek');
        $this->get(route('project.show', $another))->assertOk()->assertViewHas('expense', 0);
    }

    public function test_demo_projects_are_linked_and_can_be_seeded_twice(): void
    {
        $super = User::factory()->create()->assignRole('Super Admin');
        Employee::create(['employee_number' => 'UJI-PROJECT', 'full_name' => 'Operator Uji', 'employment_type' => 'permanent',
            'employment_status' => 'active', 'join_date' => '2026-01-01']);
        $this->seed(ProjectDemoSeeder::class);
        $this->seed(ProjectDemoSeeder::class);
        $this->assertDatabaseCount('projects', 5);
        $this->assertDatabaseCount('assets', 16);
        $this->assertDatabaseCount('accounting_journals', 15);

        $project = Project::firstWhere('code', 'DEMO-PRJ-01');
        $this->actingAs($super)->get(route('project.show', $project))->assertOk()->assertSee('Simulasi')
            ->assertViewHas('teamCount', 1)->assertViewHas('assetCount', 4)->assertViewHas('expense', 15_500_000);
    }

    public function test_access_and_module_switch_apply_to_integration_routes(): void
    {
        $project = Project::factory()->create(['status' => 'completed']);
        $this->actingAs(User::factory()->create()->assignRole('Karyawan'))->get(route('project.index'))->assertForbidden();

        $this->actingAs(User::factory()->create()->assignRole('HR Admin'))->get(route('project.show', $project))->assertOk()
            ->assertDontSee('Keuangan')->assertDontSee('Ubah Project');
        $this->post(route('project.store'))->assertForbidden();

        $this->actingAs(User::factory()->create()->assignRole('Finance'));
        $payload = ['date' => '2026-12-09', 'description' => 'Biaya uji', 'kind' => 'payment', 'bank' => $this->account('1110'),
            'offset' => $this->account('6100'), 'amount' => 12_000, 'cash_flow' => 'operating', 'project_id' => $project->id];
        $this->post(route('accounting.cash.store'), $payload)->assertSessionHasErrors('project_id');
        app(Branding::class)->save(['modules_disabled' => 'project']);
        $this->get(route('project.show', $project))->assertForbidden();
        $this->get(route('report.projects'))->assertForbidden();
        $this->get(route('accounting.create', 'cash-bank'))->assertOk()->assertDontSee('name="project_id"', false);
    }

    public function test_project_schedule_can_be_edited_and_is_reused_by_gantt_and_calendar(): void
    {
        $this->actingAs(User::factory()->create()->assignRole('Super Admin'));
        $project = Project::factory()->create();
        $record = ['name' => 'Pemasangan kabel', 'kind' => 'task', 'starts_on' => '2026-11-27', 'due_on' => '2026-12-04'];
        $this->post(route('project.milestones.store', $project), array_replace($record, ['due_on' => '2026-11-20']))
            ->assertSessionHasErrors('due_on');
        $this->post(route('project.milestones.store', $project), $record)->assertSessionHasNoErrors();
        $task = DB::table('project_milestones')->where('kind', 'task')->first();
        $this->get(route('project.milestones.edit', [$project, $task->id]))->assertOk()->assertSee('Pemasangan kabel');
        $this->put(route('project.milestones.update', [$project, $task->id]), array_replace($record, ['due_on' => '2026-12-08']))
            ->assertRedirect(route('project.show', [$project, 'tab' => 'timeline']));

        $this->get(route('project.show', [$project, 'tab' => 'timeline']))->assertOk()->assertSee('Pemasangan kabel');
        $this->get(route('project.show', [$project, 'tab' => 'gantt', 'month' => '2026-12']))->assertOk()
            ->assertViewHas('plot', fn ($plot) => $plot->first()->name === 'Pemasangan kabel'
                && $plot->first()->offset == 0 && abs($plot->first()->width - 800 / 31) < 0.01);
        $this->get(route('project.show', [$project, 'tab' => 'calendar', 'month' => '2026-12']))->assertOk()
            ->assertViewHas('eventsByDay', fn ($events) => $events->get('2026-12-08')?->first()[1] === 'Target · Pemasangan kabel');
        $this->get(route('project.show', $project))->assertViewHas('milestoneCount', 0);
    }

    public function test_project_work_orders_are_uploaded_privately_and_download_requires_access(): void
    {
        Storage::fake('local');
        $this->actingAs(User::factory()->create()->assignRole('Super Admin'));
        $project = Project::factory()->create();
        $other = Project::factory()->create();
        $data = ['number' => 'SPK/12/001', 'title' => 'Pemasangan jaringan', 'issued_on' => '2026-12-01', 'amount' => '2.500.000'];
        $this->post(route('project.work-orders.store', $project), $data + ['spk_file' => UploadedFile::fake()->create('catatan.txt', 15)])
            ->assertSessionHasErrors('spk_file');
        $this->post(route('project.work-orders.store', $project), $data + ['spk_file' => UploadedFile::fake()->create('spk.pdf', 15, 'application/pdf')])
            ->assertRedirect(route('project.show', [$project, 'tab' => 'contract', 'section' => 'spk']));
        $order = DB::table('project_work_orders')->first();
        $this->assertDatabaseHas('project_work_orders', ['project_id' => $project->id, 'amount' => 2_500_000]);
        Storage::disk('local')->assertExists($order->file_path);

        $this->get(route('project.show', [$project, 'tab' => 'spk']))->assertOk()->assertSee('SPK/12/001');
        $this->get(route('project.work-orders.download', [$project, $order->id]))->assertOk()->assertDownload('spk.pdf');
        $this->get(route('project.work-orders.download', [$other, $order->id]))->assertNotFound();
        $this->actingAs(User::factory()->create()->assignRole('HR Admin'))
            ->get(route('project.work-orders.download', [$project, $order->id]))->assertForbidden();
    }

    public function test_required_project_selection_is_enforced_and_can_be_relaxed_per_form(): void
    {
        config(['project.selection_required' => true]);
        $super = User::factory()->create()->assignRole('Super Admin');
        $this->actingAs($super);
        $project = Project::factory()->create();
        $routes = [
            route('hris.employees.store'), route('asset.transactions.store', 'in'),
            route('accounting.documents.store'), route('accounting.journals.store'),
            route('accounting.cash.store'), route('accounting.entries.store', 'inventory'), route('accounting.budgets.store'),
        ];
        foreach ($routes as $url) {
            $this->post($url, [])->assertSessionHasErrors('project_id');
        }

        $this->get(route('superuser.project-options'))->assertOk()->assertSee('Penerimaan, pelepasan');
        $modes = array_fill_keys(array_keys(ProjectRequirements::FORMS), 'required');
        $modes['accounting_entry'] = 'optional';
        $this->put(route('superuser.project-options.update'), ['modes' => $modes])->assertSessionHasNoErrors();

        $this->post(route('accounting.cash.store'), [
            'date' => '2026-12-09', 'description' => 'Pembayaran umum', 'kind' => 'payment', 'bank' => $this->account('1110'),
            'offset' => $this->account('6100'), 'amount' => 5_000, 'cash_flow' => 'operating',
        ])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('accounting_journals', ['description' => 'Pembayaran umum', 'project_id' => null]);
        $this->post(route('accounting.budgets.store'), [
            'month' => '2026-12', 'account_id' => $this->account('6100'), 'amount' => 10_000, 'project_id' => $project->id,
        ])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('accounting_budgets', ['amount' => 10_000, 'project_id' => $project->id]);
        $this->post(route('accounting.documents.store'), [])->assertSessionHasErrors('project_id');
    }

    private function account(string $code): int
    {
        return DB::table('accounting_accounts')->where('code', $code)->value('id');
    }
}
