<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\Project;
use App\Models\ProjectClient;
use App\Models\ProjectType;
use App\Models\User;
use Database\Seeders\ProjectWorkflowDemoSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ProjectRemovalTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->travelTo('2026-12-13 10:00:00');
        $this->seed(RoleSeeder::class);
    }

    public function test_demo_projects_follow_each_active_client_and_can_be_deleted_whole(): void
    {
        $admin = User::factory()->create()->assignRole('Super Admin');
        foreach (range(1, 8) as $number) {
            Employee::create(['employee_number' => 'EMP-'.$number, 'full_name' => 'Teknisi '.$number, 'join_date' => '2026-01-01']);
        }
        ProjectClient::create(['code' => 'OLD', 'name' => 'Client lama', 'is_active' => false]);
        foreach (['AAA', 'BBB', 'CCC', 'DDD'] as $code) {
            ProjectClient::create(['code' => $code, 'name' => 'PT '.$code, 'is_active' => true]);
        }

        $this->seed(ProjectWorkflowDemoSeeder::class);
        $this->seed(ProjectWorkflowDemoSeeder::class);

        $this->assertSame(['DMY-AAA-IKR', 'DMY-AAA-MS', 'DMY-BBB-IKR', 'DMY-CCC-MS', 'DMY-DDD-NRO'], Project::orderBy('code')->pluck('code')->all());
        $this->assertSame(0, Project::whereHas('clientRecord', fn ($clients) => $clients->where('code', 'OLD'))->count());
        $ikr = Project::where('code', 'DMY-AAA-IKR')->firstOrFail();
        $this->assertTrue($ikr->is_demo);
        $this->assertSame(29, DB::table('project_field_orders')->where('project_id', $ikr->id)->whereNotNull('customer')->count());
        $this->assertSame(3, DB::table('project_field_orders')->where('project_id', $ikr->id)->where('status', 'inbox')->count());
        $this->assertSame(1, DB::table('project_invoices')->where('project_id', $ikr->id)->count());
        $ms = Project::where('code', 'DMY-AAA-MS')->firstOrFail();
        $this->assertSame(23, DB::table('project_field_orders')->where('project_id', $ms->id)->whereNotNull('due_at')->count());
        $this->assertSame(['flat_active', 'per_ticket'], Project::whereIn('code', ['DMY-AAA-MS', 'DMY-CCC-MS'])->orderBy('code')->pluck('billing_model')->all());
        $this->assertSame(4, DB::table('project_customer_snapshots')->where('project_id', $ms->id)->count());
        $nro = Project::where('code', 'DMY-DDD-NRO')->firstOrFail();
        $this->assertSame(1, DB::table('project_opnames')->where('project_id', $nro->id)->where('status', 'approved')->count());

        $this->actingAs($admin);
        foreach ([$ikr, $ms, $nro] as $project) {
            $this->get(route('project.show', $project))->assertOk();
            $this->get(route('project.show', [$project, 'tab' => 'field']))->assertOk();
        }
        foreach (['recon', 'billing', 'fees', 'profit', 'inventory'] as $tab) {
            $this->get(route('project.show', [$ikr, 'tab' => $tab]))->assertOk();
        }
        foreach (['customers', 'sla', 'pm', 'recon', 'billing'] as $tab) {
            $this->get(route('project.show', [$ms, 'tab' => $tab]))->assertOk();
        }
        $this->get(route('project.edit', $nro))->assertOk()->assertSee('Ketik DMY-DDD-NRO untuk menghapus');

        $this->delete(route('project.destroy', $nro), ['confirm_code' => 'salah'])->assertSessionHasErrors('confirm_code');
        $this->delete(route('project.destroy', $nro), ['confirm_code' => 'DMY-DDD-NRO'])->assertRedirect(route('project.projects'));

        $this->assertNull(Project::find($nro->id));
        foreach (['project_field_orders', 'project_work_items', 'project_daily_reports', 'project_opnames', 'project_contracts', 'project_fund_requests'] as $table) {
            $this->assertSame(0, DB::table($table)->where('project_id', $nro->id)->count(), $table);
        }
        $this->assertSame(4, Project::count());
    }

    public function test_a_project_other_modules_still_use_is_kept(): void
    {
        $this->actingAs(User::factory()->create()->assignRole('Super Admin'));
        $project = Project::factory()->create(['code' => 'PRJ-JRN']);
        DB::table('accounting_journals')->insert(['project_id' => $project->id, 'date' => '2026-12-01', 'description' => 'Jurnal uji', 'source' => 'general']);

        $this->delete(route('project.destroy', $project), ['confirm_code' => 'PRJ-JRN'])
            ->assertSessionHasErrors(['confirm_code' => 'Project masih dipakai modul lain: 1 jurnal Accounting. Ubah statusnya menjadi Dibatalkan, atau lepaskan dulu tautannya di modul tersebut.']);
        $this->assertNotNull(Project::find($project->id));

        $this->actingAs(User::factory()->create()->assignRole('Admin Project'));
        $this->delete(route('project.destroy', $project), ['confirm_code' => 'PRJ-JRN'])->assertForbidden();
    }

    public function test_settings_rows_can_be_deleted_until_something_uses_them(): void
    {
        $this->actingAs(User::factory()->create()->assignRole('Super Admin'));
        $unused = ProjectClient::create(['code' => 'OFF', 'name' => 'Client nonaktif', 'is_active' => false]);
        $used = ProjectClient::create(['code' => 'ON', 'name' => 'Client dipakai', 'is_active' => true]);
        $type = ProjectType::factory()->create(['category' => 'ikr']);
        Project::factory()->create(['project_client_id' => $used->id, 'project_type_id' => $type->id]);

        $this->get(route('project.settings', 'clients'))->assertOk()->assertSee('Hapus Client nonaktif')->assertDontSee('Hapus Client dipakai');
        $this->delete(route('project.settings.destroy', ['clients', $unused->id]))->assertSessionHasNoErrors();
        $this->assertNull(ProjectClient::find($unused->id));
        $this->delete(route('project.settings.destroy', ['clients', $used->id]))->assertSessionHasErrors('delete');
        $this->delete(route('project.settings.destroy', ['types', $type->id]))->assertSessionHasErrors(['delete' => 'Jenis Project '.$type->name.' masih dipakai 1 project. Nonaktifkan saja agar tidak bisa dipilih lagi.']);

        $template = DB::table('project_qc_templates')->insertGetId(['name' => 'Checklist uji', 'items' => json_encode(['Label']), 'is_active' => true]);
        $this->delete(route('project.settings.qc.destroy', $template))->assertSessionHasNoErrors();
        $this->assertNull(DB::table('project_qc_templates')->find($template));
    }
}
