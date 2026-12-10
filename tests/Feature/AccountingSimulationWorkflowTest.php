<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\AccountingSimulationSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AccountingSimulationWorkflowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->travelTo('2026-12-08 10:00:00');
        $this->seed(RoleSeeder::class);
        $this->actingAs(User::factory()->create()->assignRole('Finance'));
    }

    public function test_example_documents_reconcile_to_the_general_ledger_and_fill_the_other_menus(): void
    {
        $this->seed(AccountingSimulationSeeder::class);
        $this->assertSame('2026-12-08', DB::table('accounting_journals')->where('is_simulation', true)->max('date'));
        $overview = $this->get(route('accounting.index'))->assertOk()
            ->assertSee('Pendapatan & beban', false)->assertSee('Umur utang & piutang', false)
            ->assertSee('Des 2026')->assertSee('Memuat data contoh')->assertDontSee('Buka data simulasi');
        $this->assertGreaterThan(0, $overview->viewData('trend')[5]['revenue']);
        $examples = [
            'ledger' => 'Contoh ·', 'invoicing' => 'SIM-INV-2612-07', 'receivables' => 'Sebagian',
            'payables' => 'SIM-BILL-2612-08', 'cash-bank' => 'RK-SIM', 'tax' => 'SIM-INV-2612-01',
            'budgeting' => 'Selisih menguntungkan', 'income-cost' => 'Jasa pasang box',
            'inventory' => 'Material proyek', 'fixed-assets' => 'Penyusutan', 'accruals' => 'Utang akru gaji',
            'debt-equity' => 'Pinjaman',
        ];
        foreach ($examples as $section => $text) {
            $page = $this->get(route('accounting.section', $section))->assertOk()
                ->assertSee($text)->assertDontSee('Mode simulasi');
            $rows = $page->viewData('data')['rows'];
            $this->assertGreaterThan(0, count($rows), $section);
        }

        $document = DB::table('accounting_documents')->where('number', 'SIM-INV-2612-01')->first();
        $this->assertEquals($document->amount + $document->tax, $document->paid);
        $this->get(route('accounting.documents.print', $document->id))->assertOk()->assertSee('Dokumen contoh');
        $open = DB::table('accounting_documents')->where('number', 'SIM-INV-2612-02')->firstOrFail();
        $this->post(route('accounting.documents.settle', $open->id), [
            'date' => '2026-12-08', 'account_id' => $this->account('1110'), 'amount' => 1,
        ])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('accounting_journals', ['document_id' => $open->id, 'posted_by' => auth()->id(), 'is_simulation' => true]);

        $filtered = $this->get(route('accounting.section', ['ledger', 'search' => $document->number]))->assertOk()->assertSee($document->number);
        $this->assertSame(5, $filtered->viewData('data')['rows']->total());

        foreach (['invoice' => '1200', 'bill' => '2100'] as $kind => $code) {
            $balances = DB::table('accounting_lines as l')->join('accounting_journals as j', 'j.id', '=', 'l.journal_id')
                ->where('j.is_simulation', true)->where('l.account_id', $this->account($code));
            $net = (int) $balances->sum('l.debit') - (int) $balances->sum('l.credit');
            $outstanding = DB::table('accounting_documents')->where('is_simulation', true)->where('kind', $kind)
                ->whereNotNull('posted_at')->selectRaw('SUM(amount + tax - paid) AS balance')->value('balance');
            $this->assertSame((int) $outstanding, $kind === 'bill' ? -$net : $net);
        }
    }

    public function test_clearing_the_simulation_preserves_real_budgets_and_documents(): void
    {
        $this->seed(AccountingSimulationSeeder::class);
        $account = $this->account('4110');
        $this->post(route('accounting.budgets.store'), ['month' => '2026-04', 'account_id' => $account, 'amount' => 901_000])
            ->assertSessionHasNoErrors();
        $this->post(route('accounting.documents.store'), [
            'kind' => 'invoice', 'number' => 'AKTUAL-UJI-01', 'party' => 'Mitra Uji', 'description' => 'Transaksi Uji',
            'date' => '2026-12-01', 'due_date' => '2026-12-07', 'account_id' => $account, 'amount' => 100_000,
        ])->assertSessionHasNoErrors();

        $this->get(route('accounting.section', 'invoicing'))->assertOk()->assertSee('AKTUAL-UJI-01')->assertSee('SIM-INV');
        $budgets = $this->get(route('accounting.section', ['budgeting', 'from' => '2026-04-01', 'to' => '2026-04-30']))->assertOk()->viewData('data')['rows'];
        $this->assertCount(3, $budgets);
        $this->assertEquals(901_000, collect($budgets)->firstWhere('account_id', $account)->amount);
        $this->actingAs(User::factory()->create()->assignRole('Super Admin'));
        $this->post(route('superuser.database.cleanup', 'accounting_examples'))->assertRedirect();
        $this->assertDatabaseCount('accounting_documents', 1);
        $this->assertDatabaseCount('accounting_budgets', 1);
        $this->assertDatabaseHas('accounting_budgets', ['account_id' => $account, 'amount' => 901_000, 'is_simulation' => false]);
    }

    public function test_granular_permissions_control_writes_and_visible_actions(): void
    {
        $viewer = User::factory()->create()->givePermissionTo(['accounting.view', 'accounting.ledger.view', 'accounting.budget.manage']);
        $this->actingAs($viewer);
        $this->get(route('accounting.section', 'budgeting'))->assertOk()->assertSee('Simpan anggaran');
        $this->get(route('accounting.section', 'ledger'))->assertOk()->assertDontSee('Posting jurnal');
        $this->get(route('accounting.section', 'petty-cash'))->assertForbidden();
        $this->post(route('accounting.journals.store'))->assertForbidden();
        $this->post(route('accounting.documents.store'))->assertForbidden();
        $this->post(route('accounting.cash.store'))->assertForbidden();
        $this->post(route('accounting.entries.store', 'inventory'))->assertForbidden();
        $this->post(route('accounting.budgets.store'), [
            'month' => '2026-09', 'account_id' => $this->account('4110'), 'amount' => 40_000,
        ])->assertSessionHasNoErrors();

        $this->actingAs(User::factory()->create()->assignRole('Super Admin'));
        $this->get(route('access.index', ['module' => 'accounting']))->assertOk()->assertSee('Kelola Buku Besar')->assertSee('Kelola AP, AR, dan Invoicing');
        $this->get(route('accounting.guide', ['p' => 'receivables']))->assertOk()
            ->assertSee('Invoice &amp; piutang', false)->assertDontSee('Buka data simulasi');
    }

    private function account(string $code): int
    {
        return DB::table('accounting_accounts')->where('code', $code)->value('id');
    }
}
