<?php

namespace Tests\Feature;

use App\Models\Asset;
use App\Models\Project;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AmountVisibilityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->travelTo('2026-12-09 10:00:00');
    }

    public function test_project_amounts_are_masked_for_roles_without_the_permission(): void
    {
        $this->seed(RoleSeeder::class);
        $role = Role::create(['name' => 'Admin Proyek', 'guard_name' => 'web']);
        $role->givePermissionTo(['project.view', 'project.manage', 'project.documents.view', 'accounting.view']);
        $user = User::factory()->create()->assignRole($role);
        $project = Project::factory()->create(['contract_value' => 180_000_000, 'budget' => 150_000_000]);
        $this->actingAs(User::factory()->create()->assignRole('Super Admin'))
            ->post(route('project.terms.store', $project), ['name' => 'Uang muka', 'percent' => '20', 'retention_percent' => '0'])->assertSessionHasNoErrors();

        $this->actingAs($user);
        $this->get(route('project.show', [$project, 'tab' => 'contract', 'section' => 'terms']))->assertOk()
            ->assertSee('Rp •••')->assertDontSee('36.000.000')->assertDontSee('180.000.000');
        $this->get(route('project.show', $project))->assertOk()->assertDontSee('Keuangan')->assertDontSee('150.000.000');
        $this->get(route('project.rab.index'))->assertForbidden();
        $this->get(route('project.edit', $project))->assertOk()->assertDontSee('name="contract_value"', false)->assertDontSee('name="budget"', false);
        $this->put(route('project.update', $project), ['contract_value' => 1])->assertSessionHasErrors('contract_value');

        $role->givePermissionTo('project.amounts.view');
        $this->get(route('project.show', [$project, 'tab' => 'contract', 'section' => 'terms']))->assertOk()
            ->assertSee('Rp 36.000.000')->assertDontSee('Rp •••');
        $this->get(route('project.rab.index'))->assertOk();
    }

    public function test_asset_values_are_masked_without_the_permission_and_shown_with_it(): void
    {
        $this->seed(DemoSeeder::class);
        $role = Role::create(['name' => 'Staf Aset', 'guard_name' => 'web']);
        $role->givePermissionTo(['asset.view']);
        $this->actingAs(User::factory()->create()->assignRole($role));
        $asset = Asset::query()->where('acquisition_cost', '>', 0)->firstOrFail();
        $cost = 'Rp '.number_format((float) $asset->acquisition_cost, 0, ',', '.');

        $this->get(route('asset.assets.show', $asset))->assertOk()->assertSee('Rp •••')->assertDontSee($cost);
        $role->givePermissionTo('asset.amounts.view');
        $this->get(route('asset.assets.show', $asset))->assertOk()->assertSee($cost);
        $this->assertTrue(User::firstWhere('username', 'warehouse.demo')->can('asset.amounts.view'));
    }
}
