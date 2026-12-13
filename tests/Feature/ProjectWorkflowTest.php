<?php

namespace Tests\Feature;

use App\Models\Project;
use App\Models\ProjectType;
use App\Models\User;
use App\Services\ProjectFieldWork;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class ProjectWorkflowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->travelTo('2026-12-09 10:00:00');
        $this->seed(RoleSeeder::class);
    }

    private function project(string $workflow): Project
    {
        return Project::factory()->create([
            'status' => 'active', 'starts_on' => '2026-12-01',
            'project_type_id' => ProjectType::factory()->create(['category' => $workflow])->id,
        ]);
    }

    public function test_each_project_type_follows_its_own_stages(): void
    {
        $this->actingAs(User::factory()->create()->assignRole('Super Admin'));

        $this->get(route('project.show', $this->project('nro')))->assertOk()
            ->assertSee('Perencanaan')->assertSee('Kualitas &amp; Serah Terima', false)->assertDontSee('Order &amp; Jadwal', false);
        $this->get(route('project.show', $this->project('ikr')))->assertOk()
            ->assertSee('Order &amp; Jadwal', false)->assertSee('QC &amp; Aktivasi', false)->assertSee('Rekon &amp; Tagihan', false)
            ->assertSee('Terima order pasang baru dan jadwalkan teknisi');
        $this->get(route('project.show', $this->project('maintenance')))->assertOk()
            ->assertSee('Tiket &amp; Penanganan', false)->assertSee('Verifikasi &amp; BA', false)->assertDontSee('>Perencanaan<', false);
        $dismantle = $this->project('dismantle');
        $this->get(route('project.show', $dismantle))->assertOk()
            ->assertSee('Survei &amp; Daftar Bongkar', false)->assertSee('BA Dismantle')->assertSee('Survei lokasi dan susun daftar yang dibongkar');
        $this->get(route('project.show', [$dismantle, 'tab' => 'work']))->assertOk()->assertSee('Daftar Bongkar');
    }

    public function test_ikr_orders_carry_the_customer_and_open_first(): void
    {
        $this->actingAs(User::factory()->create()->assignRole('Super Admin'));
        $project = $this->project('ikr');

        $this->get(route('project.show', [$project, 'tab' => 'field']))->assertOk()
            ->assertSee('Order Pelanggan')->assertSee('Buat Order')->assertSee('ID layanan');
        $this->post(route('project.field-orders.store', $project), ['type' => 'install', 'title' => 'Pasang baru 50 Mbps', 'customer' => 'Bpk. Andi',
            'service_id' => '1220034455', 'scheduled_on' => '2026-12-09'])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('project_field_orders', ['project_id' => $project->id, 'customer' => 'Bpk. Andi', 'service_id' => '1220034455', 'priority' => null]);
        $this->get(route('project.show', [$project, 'tab' => 'field', 'q' => '1220034455']))->assertOk()->assertSee('Bpk. Andi');
    }

    public function test_maintenance_tickets_get_an_sla_deadline_from_their_priority(): void
    {
        $this->actingAs(User::factory()->create()->assignRole('Super Admin'));
        $project = $this->project('maintenance');

        $this->post(route('project.field-orders.store', $project), ['type' => 'maintenance', 'title' => 'Internet mati', 'scheduled_on' => '2026-12-09'])
            ->assertSessionHasErrors(['priority', 'reported_at']);
        $this->post(route('project.field-orders.store', $project), ['type' => 'maintenance', 'title' => 'Internet mati', 'priority' => 'critical',
            'reported_at' => '2026-12-09T04:00', 'scheduled_on' => '2026-12-09'])->assertSessionHasNoErrors();
        $this->post(route('project.field-orders.store', $project), ['type' => 'maintenance', 'title' => 'Redaman tinggi', 'priority' => 'low',
            'reported_at' => '2026-12-09T09:00', 'scheduled_on' => '2026-12-09'])->assertSessionHasNoErrors();

        $late = DB::table('project_field_orders')->where('title', 'Internet mati')->first();
        $this->assertSame('2026-12-09 08:00:00', $late->due_at);
        $this->get(route('project.show', [$project, 'tab' => 'field', 'overdue' => 1]))->assertOk()
            ->assertSee('Internet mati')->assertSee('Lewat SLA')->assertDontSee('Redaman tinggi');
        $this->get(route('project.index'))->assertOk()->assertSee('WO atau tiket lewat jadwal / SLA');

        $onTime = DB::table('project_field_orders')->where('title', 'Redaman tinggi')->value('id');
        $this->patch(route('project.field-orders.complete', [$project, $onTime]), ['cause' => 'Konektor kotor, dibersihkan'])->assertSessionHasNoErrors();
        $this->patch(route('project.field-orders.complete', [$project, $late->id]))->assertSessionHasNoErrors();

        $this->assertDatabaseHas('project_field_orders', ['id' => $onTime, 'status' => 'done', 'cause' => 'Konektor kotor, dibersihkan', 'completed_at' => '2026-12-09 10:00:00']);
        $this->get(route('project.show', [$project, 'tab' => 'field']))->assertOk()->assertSee('SLA terpenuhi')->assertSee('Penyebab: Konektor kotor, dibersihkan');
        $this->assertSame(50, app(ProjectFieldWork::class)->slaMet($project));
    }

    public function test_process_guide_shows_the_flow_of_each_project_type(): void
    {
        $this->actingAs(User::factory()->create()->assignRole('Super Admin'));

        $this->get(route('project.guide'))->assertOk()->assertSee('NRO / Pembangunan jaringan')->assertSee('Tahapan Project');
        $this->get(route('project.guide', ['w' => 'ikr', 'p' => 'orders']))->assertOk()->assertSee('Work Order')->assertSee('Dispatch &amp; jadwal', false)->assertSee('QC evidence');
        $this->get(route('project.guide', ['w' => 'maintenance', 'p' => 'tickets']))->assertOk()->assertSee('Tiket Gangguan')->assertSee('Reopen');
        $this->get(route('project.guide', ['w' => 'maintenance', 'p' => 'closing']))->assertOk()->assertSee('Pelanggan aktif')->assertSee('Flat: pelanggan aktif × tarif per pelanggan');
        $this->get(route('project.guide', ['w' => 'dismantle', 'p' => 'orders']))->assertOk()->assertSee('Kunjungan gagal');
        $this->get(route('project.guide', ['w' => 'dismantle', 'p' => 'recovery']))->assertOk()->assertSee('Retur dari Lapangan');
        $this->get(route('project.guide', ['w' => 'ikr', 'p' => 'roles']))->assertOk()->assertSee('Team Leader Lapangan')->assertSee('Waspang')->assertSee('Teknisi Project');
    }

    public function test_project_roles_only_reach_their_part_of_the_work(): void
    {
        $project = $this->project('nro');
        $leader = User::factory()->create()->assignRole('Team Leader Lapangan');
        $this->actingAs($leader);
        $this->post(route('project.field-orders.store', $project), ['type' => 'install', 'title' => 'Tarik feeder', 'scheduled_on' => '2026-12-09'])
            ->assertSessionHasNoErrors();
        $this->get(route('project.settings'))->assertForbidden();
        $this->post(route('project.opnames.store', $project), [])->assertForbidden();
        $this->post(route('project.acceptances.store', $project), [])->assertForbidden();
        $this->post(route('project.areas.store', $project), [])->assertForbidden();
        $this->get(route('project.show', [$project, 'tab' => 'report']))->assertOk()->assertDontSee('aria-label="Bagian Laporan"', false);

        $this->actingAs(User::factory()->create()->assignRole('QC Project'));
        $this->post(route('project.field-orders.store', $project), [])->assertForbidden();
        $this->post(route('project.funds.store', $project), [])->assertForbidden();
        $this->post(route('project.acceptances.store', $project), [])->assertSessionHasErrors();

        $this->actingAs(User::factory()->create()->assignRole('Admin Project'));
        $this->get(route('project.settings'))->assertOk();
        $this->put(route('project.opnames.approve', [$project, 1]), [])->assertForbidden();
        $this->get(route('project.create'))->assertForbidden();

        $this->actingAs(User::factory()->create()->assignRole('Project Manager'));
        $this->get(route('project.create'))->assertOk();
        $this->get(route('project.show', [$project, 'tab' => 'funds']))->assertOk()->assertSee('Dana');
    }

    public function test_existing_roles_keep_what_they_could_do_after_the_split(): void
    {
        $migration = require database_path('migrations/2026_12_13_003139_add_detailed_project_permissions.php');
        Permission::query()->whereIn('name', ['project.qc.manage', 'project.opname.approve', 'project.funds.request', 'project.reports.view'])->delete();
        $field = Role::create(['name' => 'Mandor', 'guard_name' => 'web'])->givePermissionTo(['project.view', 'project.field.manage']);
        $manager = Role::create(['name' => 'Kepala Proyek', 'guard_name' => 'web'])->givePermissionTo(['project.view', 'project.manage']);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $migration->up();

        $this->assertTrue($field->fresh()->hasPermissionTo('project.qc.manage'));
        $this->assertTrue($field->fresh()->hasPermissionTo('project.funds.request'));
        $this->assertFalse($field->fresh()->hasPermissionTo('project.opname.approve'));
        $this->assertTrue($manager->fresh()->hasPermissionTo('project.opname.approve'));
        $this->assertTrue($manager->fresh()->hasPermissionTo('project.reports.view'));
        $this->assertTrue(Role::findByName('Waspang')->hasPermissionTo('project.network.manage'));
    }
}
