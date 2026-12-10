<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\AccountingSimulationSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class AccountingStatementsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed(RoleSeeder::class);
        $this->travelTo('2026-12-08 10:00:00');
        $this->actingAs(User::factory()->create()->assignRole('Finance'));
    }

    public function test_month_end_balances_and_profit_cover_different_periods(): void
    {
        $this->postEntry('income-cost', 'cash-sale', '2025-12-15', '1110', '4110', 125_000)->assertSessionHasNoErrors();
        $this->postEntry('income-cost', 'cash-sale', '2026-03-12', '1110', '4120', 200_000)->assertSessionHasNoErrors();
        $this->postEntry('inventory', 'purchase', '2026-04-04', '1300', '1110', 80_000)->assertSessionHasNoErrors();
        $this->postEntry('inventory', 'issue', '2026-04-05', '5112', '1300', 60_000)->assertSessionHasNoErrors();
        $this->postEntry('debt-equity', 'capital', '2026-05-20', '1110', '3110', 400_000)->assertSessionHasNoErrors();
        $this->postEntry('fixed-assets', 'acquisition', '2026-05-21', '1510', '1110', 120_000)->assertSessionHasNoErrors();
        $this->postEntry('fixed-assets', 'depreciation', '2026-05-25', '6121', '1591', 10_000)->assertSessionHasNoErrors();

        $balance = $this->report('balance', '2026-04', '2026-05')->assertSee('30 Apr 2026')->assertSee('31 Mei 2026');
        $this->assertSame([125_000, 125_000], $this->row($balance, 'Laba tahun lalu yang belum ditutup')['values']);
        $this->assertSame([140_000, 130_000], $this->row($balance, 'Laba tahun ini')['values']);
        $this->assertSame([265_000, 655_000], $this->row($balance, 'JUMLAH ASET')['values']);
        $this->assertSame([265_000, 655_000], $this->row($balance, 'JUMLAH LIABILITAS DAN EKUITAS')['values']);
        $this->assertSame([0, -10_000], $this->row($balance, 'Akumulasi penyusutan')['values']);

        $profit = $this->report('profit', '2026-04', '2026-05');
        $this->assertSame([0, 0], $this->row($profit, 'Pendapatan usaha')['values']);
        $this->assertSame([-60_000, -10_000], $this->row($profit, 'LABA BERSIH')['values']);
        $this->assertSame(-70_000, $this->row($profit, 'LABA BERSIH')['total']);

        $cash = $this->report('cash', '2026-04', '2026-05');
        $this->assertSame([-80_000, 0], $this->row($cash, 'Aktivitas Operasi')['values']);
        $this->assertSame([0, -120_000], $this->row($cash, 'Aktivitas Investasi')['values']);
        $this->assertSame([0, 400_000], $this->row($cash, 'Aktivitas Pendanaan')['values']);
        $this->assertSame([245_000, 525_000], $this->row($cash, 'Saldo kas akhir')['values']);

        $rollover = $this->report('balance', '2025-12', '2026-01');
        $this->assertSame([0, 125_000], $this->row($rollover, 'Laba tahun lalu yang belum ditutup')['values']);
        $this->assertSame([125_000, 0], $this->row($rollover, 'Laba tahun ini')['values']);
    }

    public function test_report_combines_example_and_existing_journals_and_portal_cleanup_is_scoped(): void
    {
        $this->postEntry('income-cost', 'cash-sale', '2026-04-10', '1110', '4100', 5_321)->assertSessionHasNoErrors();

        $this->seed(AccountingSimulationSeeder::class);
        $demoCount = DB::table('accounting_journals')->where('is_simulation', true)->count();
        $this->assertGreaterThan(150, $demoCount);
        $this->seed(AccountingSimulationSeeder::class);
        $this->assertSame($demoCount, DB::table('accounting_journals')->where('is_simulation', true)->count());

        $balance = $this->get(route('accounting.reports', ['from' => '2026-04-01', 'to' => '2026-12-08']))->assertOk()
            ->assertSee('Memuat data contoh')->assertSee('30 Apr 2026')->assertSee('08 Des 2026')->assertDontSee('Buka simulasi');
        $balance->assertSee('accounting-letterhead');
        $this->assertSame(9, count($balance->viewData('periods')));
        $this->assertSame($this->row($balance, 'JUMLAH ASET')['values'], $this->row($balance, 'JUMLAH LIABILITAS DAN EKUITAS')['values']);
        foreach (['profit', 'cash'] as $statement) {
            $this->get(route('accounting.reports', ['statement' => $statement]))->assertOk();
        }
        $this->report('profit', '2026-04', '2026-09')->assertSee('Rp 5.321')->assertSee('Memuat data contoh');
        $this->get(route('accounting.section', 'ledger'))->assertOk()->assertSee('SIM-INV-2612')->assertDontSee('Buka data simulasi');
        $this->post(route('superuser.database.cleanup', 'accounting_examples'))->assertForbidden();
        $this->actingAs(User::factory()->create()->assignRole('Super Admin'));
        $this->post(route('superuser.database.cleanup', 'accounting_examples'))->assertRedirect();
        $this->assertDatabaseCount('accounting_journals', 1);
        $this->assertDatabaseCount('accounting_lines', 2);
        $this->assertDatabaseMissing('accounting_journals', ['is_simulation' => true]);
    }

    public function test_presets_validate_account_groups_and_only_finance_can_change_them(): void
    {
        $account = $this->account('6100');
        $this->patch(route('accounting.accounts.group', $account), ['report_group' => 'inventory'])->assertSessionHasErrors('report_group');
        $this->patch(route('accounting.accounts.group', $account), ['report_group' => 'cost-of-sales'])->assertSessionHasNoErrors();
        $this->postEntry('inventory', 'issue', '2026-12-07', '6100', '1110', 1_000)->assertSessionHasErrors('credit_account');
        $this->postEntry('inventory', 'issue', '2026-12-07', '6100', '1300', 1_000)->assertSessionHasNoErrors();
        $this->get(route('accounting.section', 'inventory'))->assertOk()->assertSee('Transaksi pengujian');
        $this->assertDatabaseCount('accounting_journals', 1);
        $this->assertSame(DB::table('accounting_lines')->sum('debit'), DB::table('accounting_lines')->sum('credit'));

        $this->actingAs(User::factory()->create()->assignRole('CFO'));
        $this->get(route('accounting.section', 'inventory'))->assertOk()->assertDontSee('Posting Pembelian tunai');
        $this->patch(route('accounting.accounts.group', $account), ['report_group' => 'operating'])->assertForbidden();
        $this->postEntry('inventory', 'issue', '2026-12-07', '6100', '1300', 1_000)->assertForbidden();

        $this->get(route('accounting.reports', ['start_month' => '2025-01', 'end_month' => '2026-01']))->assertSessionHasErrors('end_month');
        $this->get(route('accounting.reports', ['start_month' => '2026-06', 'end_month' => '2026-04']))->assertSessionHasErrors('end_month');
    }

    private function report(string $statement, string $from, string $to): TestResponse
    {
        return $this->get(route('accounting.reports', ['statement' => $statement, 'start_month' => $from, 'end_month' => $to]))->assertOk();
    }

    private function row(TestResponse $report, string $label): array
    {
        return collect($report->viewData('rows'))->firstWhere('label', $label);
    }

    private function postEntry(string $section, string $preset, string $date, string $debit, string $credit, int $amount): TestResponse
    {
        return $this->post(route('accounting.entries.store', $section), [
            'preset' => $preset, 'date' => $date, 'description' => 'Transaksi pengujian',
            'debit_account' => $this->account($debit), 'credit_account' => $this->account($credit), 'amount' => $amount,
        ]);
    }

    private function account(string $code): int
    {
        return DB::table('accounting_accounts')->where('code', $code)->value('id');
    }
}
