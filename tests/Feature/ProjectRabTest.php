<?php

namespace Tests\Feature;

use App\Models\Project;
use App\Models\User;
use Database\Seeders\ProjectCostDemoSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ProjectRabTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->travelTo('2026-12-09 12:00:00');
        $this->seed(RoleSeeder::class);
    }

    public function test_finance_can_save_costs_and_compare_only_posted_project_expenses_through_the_selected_date(): void
    {
        $this->actingAs(User::factory()->create()->assignRole('Finance'));
        $project = Project::factory()->create();
        $other = Project::factory()->create();
        $account = DB::table('accounting_accounts')->where('code', '5112')->value('id');
        $otherAccount = DB::table('accounting_accounts')->where('code', '6100')->value('id');
        $form = [
            'revision' => 0,
            'items' => [
                ['category' => 'material', 'description' => 'Kabel uji', 'unit' => 'meter', 'quantity' => '12,345', 'unit_price' => '2.500', 'account_id' => $account],
                ['category' => 'material', 'description' => 'Konektor uji', 'unit' => 'paket', 'quantity' => '2', 'unit_price' => '1.000', 'account_id' => $account],
                ['category' => 'other', 'description' => 'Cadangan', 'unit' => 'paket', 'quantity' => '1', 'unit_price' => '2.000'],
            ],
        ];
        $this->get(route('project.rab.index', ['project_id' => $project->id]))->assertOk()->assertSee('Simpan RAB');
        $this->put(route('project.rab.update', $project), $form)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('project_rab_items', ['project_id' => $project->id, 'description' => 'Kabel uji', 'quantity_milli' => 12345, 'unit_price' => 2500]);
        $this->put(route('project.rab.update', $project), $form)->assertSessionHasErrors('revision');

        foreach ([
            [$project->id, $account, '2026-12-02', 25_000, 0],
            [$project->id, $account, '2026-12-03', 0, 5_000],
            [$project->id, $account, '2026-12-07', 80_000, 0],
            [$other->id, $account, '2026-12-03', 60_000, 0],
            [$project->id, $otherAccount, '2026-12-03', 3_000, 0],
        ] as [$projectId, $accountId, $date, $debit, $credit]) {
            $journal = DB::table('accounting_journals')->insertGetId(['project_id' => $projectId, 'date' => $date, 'description' => 'Jurnal uji', 'source' => 'general']);
            DB::table('accounting_lines')->insert(['journal_id' => $journal, 'account_id' => $accountId, 'debit' => $debit, 'credit' => $credit]);
        }
        $this->get(route('project.rab.index', ['project_id' => $project->id, 'tab' => 'comparison', 'as_of' => '2026-12-06']))
            ->assertOk()->assertSee('RAB vs Aktual')->assertViewHas('comparison', function ($rows) {
                $this->assertSame([32863, 0, 2000], $rows->pluck('planned')->all());
                $this->assertSame([20000, 3000, null], $rows->pluck('actual')->all());

                return true;
            });
    }

    public function test_permissions_and_numeric_checks_protect_stored_rab(): void
    {
        $project = Project::factory()->create();
        $this->actingAs(User::factory()->create()->assignRole('HR Admin'));
        $this->get(route('project.rab.index'))->assertForbidden();
        $this->actingAs(User::factory()->create()->assignRole('CFO'));
        $this->get(route('project.rab.index', ['project_id' => $project->id]))->assertOk()->assertDontSee('Simpan RAB');
        $this->put(route('project.rab.update', $project))->assertForbidden();

        $this->actingAs(User::factory()->create()->assignRole('Finance'));
        $this->put(route('project.rab.update', $project), ['revision' => 0, 'items' => [[
            'category' => 'material', 'description' => 'Kabel', 'unit' => 'm', 'quantity' => '1,2345',
            'quantity_milli' => 1, 'unit_price' => '2.000',
            'account_id' => DB::table('accounting_accounts')->where('code', '1111')->value('id'),
        ]]])->assertSessionHasErrors(['items.0.quantity_milli', 'items.0.account_id']);
        $this->assertDatabaseCount('project_rab_items', 0);
    }

    public function test_fixture_fills_the_existing_project_type_and_rab_once(): void
    {
        $project = Project::factory()->create(['code' => 'DEMO-PRJ-01', 'is_demo' => true]);
        $actual = Project::factory()->create(['code' => 'DEMO-PRJ-02']);
        $this->seed(ProjectCostDemoSeeder::class);
        $this->seed(ProjectCostDemoSeeder::class);
        $this->assertSame('IKR', $project->fresh()->projectType->code);
        $this->assertNull($actual->fresh()->project_type_id);
        $this->assertDatabaseCount('project_rab_items', 5);
        $this->assertSame(1, (int) $project->fresh()->rab_revision);
    }
}
