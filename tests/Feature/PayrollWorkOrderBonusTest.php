<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\EmployeePayrollComponent;
use App\Models\PayrollPeriod;
use App\Models\Project;
use App\Models\User;
use App\Services\PayrollWorkOrderBonuses;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PayrollWorkOrderBonusTest extends TestCase
{
    use RefreshDatabase;

    public function test_project_scheme_is_saved_once_and_applies_to_multiple_members_in_one_submission(): void
    {
        $this->withoutVite();
        $this->travelTo('2026-12-09 12:00');
        $this->seed(DemoSeeder::class);
        $this->actingAs(User::where('username', 'hr.demo')->firstOrFail());
        $period = PayrollPeriod::where('period_code', '2026-12')->firstOrFail();
        $project = Project::factory()->create(['name' => 'Project XL']);
        $extra = Project::factory()->create();
        $first = Employee::where('employee_number', 'TSA-0012')->firstOrFail();
        $second = Employee::where('employee_number', 'TSA-0016')->firstOrFail();
        $outside = Employee::where('employee_number', 'TSA-0001')->firstOrFail();
        $project->employees()->attach([$first->id, $second->id]);
        $extra->employees()->attach($first);
        $page = route('hris.payroll.wo-bonuses.index', ['period' => $period, 'project' => $project->id]);
        $format = [
            'scheme_version' => 0, 'use_tier_base' => '0', 'bonus_mode' => 'tier',
            'tiers' => [['min' => 0, 'fee' => '2.000'], ['min' => 70, 'fee' => '4.000']],
        ];
        $this->get($page)->assertOk()->assertSee('Buat skema project');
        $this->get($page.'&tab=settings')->assertOk()->assertSee('Simpan skema project');
        $this->put(route('hris.payroll.wo-bonuses.scheme', [$period, $project]), $format)->assertRedirect($page)->assertSessionHasNoErrors();
        $this->get($page)->assertOk()->assertSee($first->full_name)->assertSee($second->full_name)->assertDontSee($outside->full_name);

        $url = route('hris.payroll.wo-bonuses.counts', [$period, $project]);
        $this->put($url, ['scheme_version' => 1, 'counts' => [$first->id => 70, $outside->id => 5]])->assertSessionHasErrors('counts');
        $this->assertDatabaseCount('payroll_project_wo_entries', 0);
        $this->put($url, ['scheme_version' => 1, 'counts' => [$first->id => 70, $second->id => 40]])->assertRedirect()->assertSessionHasNoErrors();
        $this->get($page)->assertOk()->assertSee('Rp 280.000')->assertSee('Rp 80.000');
        $this->assertDatabaseCount('payroll_project_wo_entries', 2);

        $this->put(route('hris.payroll.wo-bonuses.scheme', [$period, $extra]), [
            'scheme_version' => 0, 'use_tier_base' => '0', 'bonus_mode' => 'flat', 'flat_fee' => '1.000',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->put(route('hris.payroll.wo-bonuses.counts', [$period, $extra]), [
            'scheme_version' => 1, 'counts' => [$first->id => 10],
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->post(route('hris.payroll.calculate', $period))->assertSessionHasNoErrors();
        $bonus = $period->items()->where('employee_id', $first->id)->sole()->lines()->where('code', 'WO_BONUS')->sole();
        $this->assertEquals(290000, $bonus->amount);

        $this->put(route('hris.payroll.wo-bonuses.scheme', [$period, $project]), [
            'scheme_version' => 1, 'tiers' => [['min' => 0, 'fee' => '5.000']],
        ] + $format)->assertRedirect()->assertSessionHasNoErrors();
        $this->get($page)->assertSee('Rp 280.000');
        $this->assertSame('calculated', $period->fresh()->status);
        $this->put($url, ['scheme_version' => 1, 'counts' => [$first->id => 71]])->assertSessionHasErrors('scheme_version');
        $this->put($url, ['scheme_version' => 2, 'counts' => [$first->id => 71]])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('draft', $period->fresh()->status);
        $this->get($page)->assertSee('Rp 355.000')->assertSee('Rp 80.000')->assertSee('Skema aktif (v2)');
        $this->get(route('hris.payroll.wo-bonuses.index', $period))
            ->assertOk()
            ->assertSee('Project XL')
            ->assertSee('1 tier bonus · Gaji pokok reguler')
            ->assertSee('Rp 435.000');
        $this->get(route('hris.payroll.show', $period))
            ->assertOk()
            ->assertSee('Bonus WO tercatat')
            ->assertSee('Rp 445.000');
    }

    public function test_amounts_match_the_workbook_around_both_tier_boundaries(): void
    {
        $examples = [
            [0, 1, 1000000, 0, -2000000],
            [69, 1, 1000000, 1380000, 2140000],
            [70, 2, 1000000, 1575000, 1850000],
            [89, 2, 1000000, 2002500, 2895000],
            [90, 3, 3000000, 337500, 2325000],
            [100, 3, 3000000, 375000, 3250000],
        ];

        foreach ($examples as [$count, $tier, $base, $fee, $margin]) {
            $result = PayrollWorkOrderBonuses::calculate($count, PayrollWorkOrderBonuses::DEFAULT_VENDOR_RATE, 2, PayrollWorkOrderBonuses::DEFAULT_TIERS);
            $this->assertSame($tier, $result['tier']);
            $this->assertSame($base, $result['rule']['base']);
            $this->assertSame($fee, $result['fee_each']);
            $this->assertSame($margin, $result['margin']);
        }
    }

    public function test_individual_work_orders_use_any_reached_tier_without_overriding_base_salary(): void
    {
        $this->withoutVite();
        $this->travelTo('2026-12-09 12:00');
        $this->seed(DemoSeeder::class);
        $period = PayrollPeriod::where('period_code', '2026-12')->firstOrFail();
        $employee = Employee::where('employee_number', 'TSA-0012')->firstOrFail();
        $page = route('hris.payroll.wo-bonuses.index', $period);
        $form = [
            'employee_id' => $employee->id, 'wo_count' => 95, 'vendor_rate' => '100.000',
            'use_tier_base' => '0', 'bonus_mode' => 'tier',
            'tiers' => [
                ['min' => 0, 'fee' => '1.000'],
                ['min' => 50, 'fee' => '2.000'],
                ['min' => 75, 'fee' => '3.000'],
                ['min' => 90, 'fee' => '4.000'],
            ],
        ];
        $this->actingAs($employee->user)->get($page)->assertForbidden();
        $this->actingAs(User::where('username', 'hr.demo')->firstOrFail());
        $this->get($page)->assertOk()->assertSee('Catat WO karyawan');
        $this->post(route('hris.payroll.calculate', $period))->assertSessionHasNoErrors();
        $item = $period->items()->where('employee_id', $employee->id)->sole();
        $regularBase = $item->lines()->where('code', 'BASIC_SALARY')->sole()->amount;

        $this->followingRedirects()->post(route('hris.payroll.wo-bonuses.preview', $period), $form)
            ->assertOk()->assertSee('Tier 4')->assertSee('Rp 380.000')->assertDontSee('Margin simulasi');
        $this->assertDatabaseCount('payroll_work_order_entries', 0);
        $store = route('hris.payroll.wo-bonuses.store', $period);
        $this->post($store, ['tiers' => [['min' => 0, 'fee' => 1000], ['min' => 25, 'fee' => 2000], ['min' => 20, 'fee' => 3000]]] + $form)
            ->assertSessionHasErrors('tiers.2.min');
        $this->post($store, $form)->assertRedirect($page)->assertSessionHasNoErrors();
        $this->post($store, $form)->assertSessionHasErrors('employee_id');
        $this->assertDatabaseCount('payroll_work_order_entries', 1);
        $this->assertSame('draft', $period->fresh()->status);
        $this->get(route('hris.payroll.export', $period))->assertConflict();
        $this->post(route('hris.payroll.calculate', $period))->assertSessionHasNoErrors();

        $this->assertSame($regularBase, $item->lines()->where('code', 'BASIC_SALARY')->sole()->amount);
        $bonus = $item->lines()->where('code', 'WO_BONUS')->sole();
        $this->assertEquals(380000, $bonus->amount);
        $this->assertSame(4, $bonus->calculation_detail['tier']);
        $this->assertSame(95, $bonus->calculation_detail['wo_count']);

        $entry = app(PayrollWorkOrderBonuses::class)->entries($period)->sole();
        $this->get(route('hris.payroll.wo-bonuses.index', ['period' => $period, 'copy' => $entry->id]))
            ->assertOk()->assertSee('Tier 4')->assertSee('Catat WO karyawan');
        $update = route('hris.payroll.wo-bonuses.update', [$period, $entry->id]);
        $this->put($update, ['wo_count' => 89] + $form)->assertSessionHasNoErrors();
        $this->assertSame('draft', $period->fresh()->status);
        $this->post(route('hris.payroll.approve', $period))->assertSessionHasErrors('payroll');
        $period->update(['status' => 'approved']);
        $this->put($update, $form)->assertSessionHasErrors('period');
        $this->assertDatabaseHas('payroll_work_order_entries', ['id' => $entry->id, 'wo_count' => 89]);
    }

    public function test_bonus_can_use_a_flat_rate_without_base_salary_or_use_a_tier_base_without_bonus(): void
    {
        $this->withoutVite();
        $this->travelTo('2026-12-09 12:00');
        $this->seed(DemoSeeder::class);
        $this->actingAs(User::where('username', 'hr.demo')->firstOrFail());
        $period = PayrollPeriod::where('period_code', '2026-12')->firstOrFail();
        $employee = Employee::where('employee_number', 'TSA-0012')->firstOrFail();
        $second = Employee::where('employee_number', 'TSA-0016')->firstOrFail();
        EmployeePayrollComponent::where('employee_id', $employee->id)->delete();
        $store = route('hris.payroll.wo-bonuses.store', $period);
        $page = route('hris.payroll.wo-bonuses.index', $period);

        $this->post($store, [
            'employee_id' => $employee->id, 'wo_count' => 9,
            'use_tier_base' => '0', 'bonus_mode' => 'flat', 'flat_fee' => '50.000',
        ])->assertRedirect($page)->assertSessionHasNoErrors();
        $this->post($store, [
            'employee_id' => $second->id, 'wo_count' => 15,
            'use_tier_base' => '1', 'bonus_mode' => 'none',
            'tiers' => [['min' => 0, 'base' => '3.300.000']],
        ])->assertRedirect($page)->assertSessionHasNoErrors();
        $this->post(route('hris.payroll.calculate', $period))->assertSessionHasNoErrors();

        $bonusOnly = $period->items()->where('employee_id', $employee->id)->sole();
        $this->assertFalse($bonusOnly->lines()->where('code', 'BASIC_SALARY')->exists());
        $this->assertEquals(450000, $bonusOnly->lines()->where('code', 'WO_BONUS')->sole()->amount);
        $baseOnly = $period->items()->where('employee_id', $second->id)->sole();
        $this->assertEquals(3300000, $baseOnly->lines()->where('code', 'BASIC_SALARY')->sole()->amount);
        $this->assertFalse($baseOnly->lines()->where('code', 'WO_BONUS')->exists());

        $entries = app(PayrollWorkOrderBonuses::class)->entries($period)->keyBy('employee_id');
        $url = route('hris.payroll.wo-bonuses.update', [$period, $entries[$employee->id]->id]);
        $this->put($url, [
            'employee_id' => $employee->id, 'wo_count' => 9, 'use_tier_base' => '0', 'bonus_mode' => 'none',
        ])->assertRedirect($page)->assertSessionHasNoErrors();
        $this->post(route('hris.payroll.calculate', $period))->assertSessionHasNoErrors();
        $this->assertFalse($period->items()->where('employee_id', $employee->id)->exists());
    }
}
