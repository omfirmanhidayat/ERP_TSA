<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\Project;
use App\Models\User;
use App\Services\AccountingAssetBridge;
use App\Services\ModuleConnections;
use App\Services\ModuleRegistry;
use App\Services\ProjectRequirements;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ModuleConnectionsTest extends TestCase
{
    use RefreshDatabase;

    private User $super;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed(DemoSeeder::class);
        $this->super = User::factory()->create(['username' => 'super.modul']);
        $this->super->assignRole('Super Admin');
        Project::factory()->create();
    }

    public function test_every_module_starts_connected(): void
    {
        $connections = app(ModuleConnections::class);
        foreach (ModuleConnections::LINKS as $link) {
            $this->assertTrue($connections->linked(...$link['modules']));
        }

        $this->actingAs($this->super)->get('/superuser/modules')->assertOk()
            ->assertSee('Standalone atau terhubung')->assertSee('Hubungan antar modul')->assertSee('Aset ↔ Project', false);
        $this->get(route('project.rab.index'))->assertOk();
    }

    public function test_a_standalone_module_drops_all_its_links_and_a_single_link_can_be_switched_off(): void
    {
        $this->actingAs($this->super)->put('/superuser/modules/links', [
            'mode' => ['asset' => 'standalone', 'hris' => 'linked', 'project' => 'linked'],
            'links' => ['hris_project', 'asset_project', 'inventory_project', 'accounting_asset'],
        ])->assertSessionHasNoErrors()->assertSessionHas('status', 'Hubungan antar modul disimpan.');
        $this->assertTrue(ActivityLog::where('description', 'Mengubah hubungan antar modul')->exists());

        $connections = app(ModuleConnections::class);
        $this->assertTrue($connections->standalone('asset'));
        $this->assertFalse($connections->linked('asset', 'project'));
        $this->assertFalse($connections->linked('accounting', 'asset'));
        $this->assertFalse($connections->linked('accounting', 'project'));
        $this->assertTrue($connections->linked('project', 'hris'));
        $this->assertTrue($connections->linked('inventory', 'project'));

        $requirements = app(ProjectRequirements::class);
        $this->assertSame(['prohibited'], $requirements->rules('asset_transaction'));
        $this->assertSame(['prohibited'], $requirements->rules('accounting_entry'));
        $this->assertNotSame(['prohibited'], $requirements->rules('employee'));
        $this->assertSame([], $requirements->options('asset_transaction'));
        $this->assertSame(['prohibited'], Project::referenceRules($this->super, from: 'asset'));
        $this->assertSame([], Project::references($this->super, from: 'accounting'));
        $this->assertNotSame([], Project::references($this->super, false, 'hris'));
        $this->assertFalse(app(AccountingAssetBridge::class)->enabled());

        $this->get(route('project.rab.index'))->assertForbidden();
        $this->get(route('accounting.assets.disposals'))->assertForbidden();
        $this->get('/superuser/modules')->assertSee('tidak berjalan: Aset standalone')->assertSee('dimatikan');
    }

    public function test_inventory_hides_projects_while_it_runs_on_its_own(): void
    {
        $this->assertNotEmpty(Project::linkedList('inventory'));

        $this->actingAs($this->super)->put('/superuser/modules/links', [
            'mode' => ['inventory' => 'standalone'],
            'links' => array_keys(ModuleConnections::LINKS),
        ])->assertSessionHasNoErrors();

        $this->assertTrue(Project::linkedList('inventory')->isEmpty());
        $this->assertSame(['prohibited'], Project::linkedRules('inventory'));
        $this->assertTrue(app(ModuleConnections::class)->linked('asset', 'project'));
    }

    public function test_a_link_stops_while_either_module_is_switched_off(): void
    {
        app(ModuleRegistry::class)->save(['asset', 'report', 'inventory', 'accounting']);

        $this->assertFalse(app(ModuleConnections::class)->linked('asset', 'project'));
        $this->assertTrue(app(ModuleConnections::class)->linked('accounting', 'asset'));
        $this->actingAs($this->super)->get('/superuser/modules')->assertSee('tidak berjalan: Project nonaktif');
    }

    public function test_only_known_modules_and_links_are_accepted(): void
    {
        $this->actingAs($this->super)->put('/superuser/modules/links', ['mode' => ['report' => 'standalone']])->assertSessionHasErrors('mode');
        $this->put('/superuser/modules/links', ['mode' => ['asset' => 'sendiri']])->assertSessionHasErrors('mode.asset');
        $this->put('/superuser/modules/links', ['links' => ['hris_report']])->assertSessionHasErrors('links.0');

        $this->actingAs(User::factory()->create())->put('/superuser/modules/links', ['links' => []])->assertForbidden();
    }
}
