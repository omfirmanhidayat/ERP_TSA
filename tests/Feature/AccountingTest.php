<?php

namespace Tests\Feature;

use App\Http\Controllers\AccountingController;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AccountingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed(RoleSeeder::class);
        $this->travelTo('2026-12-08 10:00:00');
    }

    public function test_finance_can_open_all_accounting_pages_but_viewers_cannot_post(): void
    {
        $this->actingAs(User::factory()->create()->assignRole('Finance'));
        $this->get(route('accounting.index'))->assertOk()->assertSee('Cash &amp; Bank', false);
        $this->get(route('accounting.guide'))->assertOk()->assertSee('Buku besar')->assertSee('Penyesuaian &amp; laporan', false);
        $this->get(route('accounting.guide', ['p' => 'payables']))->assertOk()->assertSee('Catat tagihan supplier');
        foreach (array_keys(AccountingController::SECTIONS) as $section) {
            $this->get(route('accounting.section', $section))->assertOk();
        }
        $this->actingAs(User::factory()->create()->assignRole('CFO'));
        $this->get(route('accounting.index'))->assertOk();
        $this->post(route('accounting.journals.store'))->assertForbidden();
        $this->actingAs(User::factory()->create()->assignRole('Karyawan'));
        $this->get(route('accounting.index'))->assertForbidden();
    }

    public function test_posting_and_settlement_keep_the_ledger_in_balance(): void
    {
        $this->actingAs(User::factory()->create()->assignRole('Finance'));
        foreach (['invoice' => ['4100', 100000, 10000], 'bill' => ['6100', 40000, 4000]] as $kind => [$code, $amount, $tax]) {
            $this->post(route('accounting.documents.store'), [
                'kind' => $kind, 'number' => strtoupper($kind).'-01', 'party' => 'Mitra Uji', 'description' => 'Transaksi Uji',
                'date' => '2026-12-01', 'due_date' => '2026-12-07', 'account_id' => $this->account($code), 'amount' => $amount, 'tax' => $tax,
            ])->assertSessionHasNoErrors();
            $id = DB::table('accounting_documents')->where('kind', $kind)->value('id');
            $this->assertDatabaseMissing('accounting_journals', ['document_id' => $id]);
            $this->get(route('accounting.documents.print', $id))->assertNotFound();
            $this->post(route('accounting.documents.post', $id))->assertSessionHasNoErrors();
            $this->get(route('accounting.documents.print', $id))->assertOk()
                ->assertSee('Mitra Uji')->assertSee('accounting-letterhead')->assertSee('Sisa tagihan');
            $this->post(route('accounting.documents.post', $id))->assertSessionHasErrors('document');
            $this->post(route('accounting.documents.settle', $id), ['date' => '2026-12-08', 'account_id' => $this->account('1110'), 'amount' => 20000])->assertSessionHasNoErrors();
            $this->post(route('accounting.documents.settle', $id), ['date' => '2026-12-08', 'account_id' => $this->account('1110'), 'amount' => $amount + $tax])->assertSessionHasErrors('amount');
        }
        $this->assertDatabaseCount('accounting_journals', 4);
        $this->assertSame(DB::table('accounting_lines')->sum('debit'), DB::table('accounting_lines')->sum('credit'));
        $this->get(route('accounting.section', 'receivables'))->assertOk()->assertSee('Lewat jatuh tempo')->assertSee('Rp 90.000');
        $this->get(route('accounting.section', 'tax'))->assertOk()->assertSee('Rp 6.000');
        $this->get(route('accounting.section', 'reports'))->assertOk()->assertSee('Rp 60.000');
    }

    public function test_journal_validation_budget_and_bank_matching(): void
    {
        $this->actingAs(User::factory()->create()->assignRole('Finance'));
        $date = '2026-12-08';
        $bank = $this->account('1110');
        $expense = $this->account('6100');
        $this->post(route('accounting.journals.store'), [
            'date' => $date, 'description' => 'Jurnal timpang',
            'lines' => [['account' => $expense, 'debit' => 50], ['account' => $bank, 'credit' => 40]],
        ])->assertSessionHasErrors('lines');
        $this->assertDatabaseCount('accounting_journals', 0);

        $this->post(route('accounting.cash.store'), [
            'date' => $date, 'kind' => 'payment', 'bank' => $bank, 'offset' => $expense,
            'description' => 'Beban uji', 'amount' => 40000, 'cash_flow' => 'operating',
        ])->assertSessionHasNoErrors();
        $this->post(route('accounting.budgets.store'), ['month' => '2026-12', 'account_id' => $expense, 'amount' => 50000])->assertSessionHasNoErrors();
        $this->get(route('accounting.section', 'budgeting'))->assertOk()->assertSee('Rp 10.000');

        $id = DB::table('accounting_lines')->where('account_id', $bank)->value('id');
        $data = ['cleared_on' => $date, 'statement_reference' => 'BANK-01'];
        $this->post(route('accounting.cash.reconcile', $id), $data + ['statement_amount' => 1])->assertSessionHasErrors('statement_amount');
        $this->post(route('accounting.cash.reconcile', $id), $data + ['statement_amount' => 40000])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('accounting_lines', ['id' => $id, 'statement_reference' => 'BANK-01']);
    }

    public function test_entry_forms_are_permission_checked_and_ledger_uses_tabs(): void
    {
        $this->actingAs(User::factory()->create()->assignRole('Finance'));
        foreach (array_keys(AccountingController::CREATE_FORMS) as $section) {
            $this->get(route('accounting.create', $section))->assertOk()->assertSee('Dokumen')->assertSee('data-money', false);
        }
        $this->get(route('accounting.create', 'ledger'))->assertOk()
            ->assertSee('2 dari 30 baris')->assertSee('data-journal-add', false)->assertSee('Total debit');
        $this->get(route('accounting.section', ['ledger', 'tab' => 'accounts']))->assertOk()
            ->assertSee('Tambah akun')->assertDontSee('Saldo debit');
        $this->get(route('accounting.section', ['ledger', 'tab' => 'trial']))->assertOk()
            ->assertSee('Saldo debit')->assertDontSee('Tambah akun');
        $this->get(route('accounting.reports', ['statement' => 'profit']))->assertOk()
            ->assertSee('aria-label="Jenis laporan keuangan"', false)->assertViewHas('statement', 'profit');

        $this->actingAs(User::factory()->create()->assignRole('CFO'));
        $this->get(route('accounting.create', 'ledger'))->assertForbidden();
        $this->get(route('accounting.create', 'invoicing'))->assertForbidden();
    }

    public function test_recording_menus_link_to_the_selected_transaction_form(): void
    {
        $finance = User::factory()->create()->assignRole('Finance');
        $this->actingAs($finance);
        foreach ([
            'income-cost' => ['direct-cost', 'Bayar biaya langsung'],
            'inventory' => ['issue', 'Pemakaian material'],
            'accruals' => ['pay-accrual', 'Bayar akrual / setor PPh'],
            'debt-equity' => ['repay', 'Bayar pokok pinjaman'],
        ] as $section => [$preset, $label]) {
            $url = route('accounting.create', [$section, 'from' => '2026-12-01', 'to' => '2026-12-08', 'preset' => $preset]);
            $this->get(route('accounting.section', ['section' => $section, 'from' => '2026-12-01', 'to' => '2026-12-08']))
                ->assertOk()->assertSee('href="'.e($url).'"', false)->assertSee($label);
            $this->get($url)->assertOk()->assertSee($label)
                ->assertSee('name="preset" value="'.$preset.'"', false);
        }

        $this->actingAs(User::factory()->create()->assignRole('CFO'));
        $this->get(route('accounting.section', 'inventory'))->assertOk()->assertDontSee('Catat transaksi persediaan');
        $this->get(route('accounting.create', ['inventory', 'preset' => 'issue']))->assertForbidden();
    }

    public function test_journal_posts_thirty_formatted_lines_and_rejects_more(): void
    {
        $this->actingAs(User::factory()->create()->assignRole('Finance'));
        $debit = ['account' => $this->account('6100'), 'debit' => '1.000.000'];
        $credit = ['account' => $this->account('4100'), 'credit' => '1.000.000'];
        $lines = [...array_fill(0, 15, $debit), ...array_fill(0, 15, $credit)];
        $data = ['date' => '2026-12-08', 'description' => 'Jurnal 30 baris'];

        $this->post(route('accounting.journals.store'), $data + ['lines' => $lines])->assertSessionHasNoErrors();
        $this->assertDatabaseCount('accounting_lines', 30);
        $this->assertSame(15_000_000, (int) DB::table('accounting_lines')->sum('debit'));

        $this->post(route('accounting.journals.store'), $data + ['lines' => [...$lines, $credit]])->assertSessionHasErrors('lines');
        $this->post(route('accounting.journals.store'), $data + ['lines' => [array_replace($debit, ['debit' => '10.00']), $credit]])
            ->assertSessionHasErrors('lines.0.debit');
        $this->assertDatabaseCount('accounting_journals', 1);
    }

    public function test_petty_cash_tracks_topup_expense_and_return_and_enforces_granular_permissions(): void
    {
        $pettyCash = $this->account('1105');
        $bank = $this->account('1110');
        $expense = $this->account('6100');

        $role = Role::findOrCreate('Kasir Kas Kecil', 'web');
        $role->syncPermissions(['accounting.view', 'accounting.petty_cash.view', 'accounting.petty_cash.manage']);
        $user = User::factory()->create()->assignRole($role);
        $this->actingAs($user);

        $this->get(route('accounting.section', 'petty-cash'))->assertOk()->assertSee('Saldo Petty Cash');
        $this->get(route('accounting.create', 'petty-cash'))->assertOk()->assertSee('Kas Kecil (Petty Cash)');
        $this->get(route('accounting.section', 'ledger'))->assertForbidden();
        $this->get(route('accounting.section', 'payables'))->assertForbidden();
        $this->get(route('accounting.section', 'cash-bank'))->assertForbidden();
        $this->get(route('accounting.reports'))->assertForbidden();

        $this->post(route('accounting.petty-cash.store'), [
            'kind' => 'topup', 'date' => '2026-12-08', 'description' => 'Pengisian kas kecil',
            'petty_cash_account' => $pettyCash, 'offset' => $bank, 'amount' => '1.000.000',
        ])->assertSessionHasNoErrors();

        $this->post(route('accounting.petty-cash.store'), [
            'kind' => 'expense', 'date' => '2026-12-08', 'description' => 'Beli perlengkapan kantor',
            'petty_cash_account' => $pettyCash, 'offset' => $expense, 'amount' => '250.000',
        ])->assertSessionHasNoErrors();

        $this->post(route('accounting.petty-cash.store'), [
            'kind' => 'return', 'date' => '2026-12-08', 'description' => 'Setor sisa kas kecil',
            'petty_cash_account' => $pettyCash, 'offset' => $bank, 'amount' => '150.000',
        ])->assertSessionHasNoErrors();

        $this->assertSame(DB::table('accounting_lines')->sum('debit'), DB::table('accounting_lines')->sum('credit'));
        $this->get(route('accounting.section', ['petty-cash', 'from' => '2026-12-01', 'to' => '2026-12-08']))
            ->assertOk()
            ->assertViewHas('data', fn (array $data) => $data['summary']['balance'] === 600_000
                && $data['summary']['topup'] === 1_000_000
                && $data['summary']['expense'] === 250_000
                && $data['summary']['return'] === 150_000)
            ->assertSee('Rp 600.000')
            ->assertSee('Alur proses');

        $this->get(route('accounting.guide', ['p' => 'petty-cash']))
            ->assertOk()
            ->assertSee('Petty Cash')
            ->assertSee('Isi dana kas kecil (Top-up)')
            ->assertSee('Periksa &amp; kembalikan sisa', false);
    }

    private function account(string $code): int
    {
        return DB::table('accounting_accounts')->where('code', $code)->value('id');
    }
}
