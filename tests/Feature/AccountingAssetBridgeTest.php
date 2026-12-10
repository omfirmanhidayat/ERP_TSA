<?php

namespace Tests\Feature;

use App\Models\AssetBranch;
use App\Models\AssetCategory;
use App\Models\AssetItem;
use App\Models\AssetTransaction;
use App\Models\User;
use App\Services\AssetLedger;
use Carbon\CarbonImmutable;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AccountingAssetBridgeTest extends TestCase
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

    public function test_asset_cost_and_depreciation_are_posted_from_source_and_can_be_reversed(): void
    {
        $receipt = $this->receive();
        $asset = $receipt->lines()->first()->asset;
        $source = $receipt->lines()->first();
        $this->get(route('accounting.section', ['fixed-assets', 'from' => '2026-11-01', 'to' => '2026-12-31']))->assertOk()
            ->assertSee('Register aset perusahaan')->assertSee($asset->asset_tag)->assertSee('Cabang Uji Accounting')
            ->assertSee('Posting atau tautkan perolehan')->assertSee('Posting penyusutan')->assertDontSee('Catat hibah aset di Modul Aset');
        $this->get(route('accounting.section', ['fixed-assets', 'tab' => 'acquisitions', 'from' => '2026-11-01', 'to' => '2026-12-31']))
            ->assertOk()->assertSee('Perolehan dari Modul Aset')->assertSee($receipt->number);

        $payload = ['debit_account' => $this->account('1510'), 'credit_account' => $this->account('1110'), 'amount' => 1];
        $this->post(route('accounting.assets.post', $source), $payload)->assertSessionHasNoErrors();
        $this->post(route('accounting.assets.post', $source), $payload)->assertSessionHasErrors('asset_source');
        $this->assertDatabaseHas('accounting_asset_links', ['asset_transaction_line_id' => $source->id, 'amount' => 1_200_000]);

        $run = app(AssetLedger::class)->depreciate(CarbonImmutable::parse('2026-11-01'), auth()->user());
        $depreciation = $run->lines()->first();
        $this->post(route('accounting.assets.post', $depreciation), [
            'debit_account' => $this->account('6121'), 'credit_account' => $this->account('1591'),
        ])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('accounting_asset_links', ['asset_transaction_line_id' => $depreciation->id, 'amount' => 100_000]);
        $this->get(route('accounting.reports', ['start_month' => '2026-11', 'end_month' => '2026-11', 'statement' => 'profit']))
            ->assertOk()->assertSee('Rp 100.000');

        $this->delete(route('asset.depreciation.destroy', $run))->assertSessionHasErrors('month');
        $this->post(route('accounting.assets.reverse', $depreciation))->assertSessionHasNoErrors();
        $this->delete(route('asset.depreciation.destroy', $run))->assertSessionHasNoErrors();
        $this->assertDatabaseMissing('asset_transactions', ['id' => $run->id]);
        $this->assertDatabaseHas('accounting_journals', ['source' => 'asset-reverse']);
        $this->assertSame(DB::table('accounting_lines')->sum('debit'), DB::table('accounting_lines')->sum('credit'));
    }

    public function test_an_existing_supplier_bill_can_be_linked_without_posting_a_second_acquisition(): void
    {
        $receipt = $this->receive(2);
        $lines = $receipt->lines()->orderBy('id')->get();
        $offset = $this->account('1510');
        $this->post(route('accounting.documents.store'), [
            'kind' => 'bill', 'number' => 'UJI-ACC-ASSET', 'party' => 'Supplier Uji', 'description' => 'Tagihan aset',
            'date' => '2026-11-08', 'due_date' => '2026-12-08', 'account_id' => $offset, 'amount' => 2_400_000,
        ])->assertSessionHasNoErrors();
        $bill = DB::table('accounting_documents')->where('number', 'UJI-ACC-ASSET')->value('id');
        $this->post(route('accounting.documents.post', $bill))->assertSessionHasNoErrors();
        $existing = DB::table('accounting_lines')->where('account_id', $offset)->value('id');

        foreach ($lines as $line) {
            $this->post(route('accounting.assets.post', $line), ['existing_line' => $existing])->assertSessionHasNoErrors();
            $this->assertDatabaseHas('accounting_asset_links', ['accounting_line_id' => $existing, 'asset_transaction_line_id' => $line->id]);
        }
        $this->assertDatabaseCount('accounting_journals', 1);
    }

    public function test_disposal_uses_asset_documents_and_posts_gain_and_loss_once(): void
    {
        $receipt = $this->receive(2);
        $items = $receipt->lines()->orderBy('id')->get();
        $ledger = app(AssetLedger::class);
        $actor = auth()->user();
        $run = $ledger->depreciate(CarbonImmutable::parse('2026-11-01'), $actor);
        $sale = $ledger->record('out', [
            'reason' => 'sale', 'transacted_on' => '2026-12-05', 'counterparty' => 'Pembeli Uji',
            'asset_ids' => [$items[0]->asset_id], 'total_value' => 1_400_000,
        ], $actor);
        $writeOff = $ledger->record('out', [
            'reason' => 'disposal', 'transacted_on' => '2026-12-05', 'asset_ids' => [$items[1]->asset_id], 'notes' => 'Rusak berat',
        ], $actor);

        $cash = $this->account('1110');
        $this->get(route('accounting.assets.disposals'))->assertOk()->assertSee($sale->number)->assertSee($writeOff->number)
            ->assertSee('Posting penjualan')->assertSee('Posting penghapusan')->assertDontSee('Catat penghapusan di Modul Aset');
        $this->get(route('accounting.assets.disposals', ['reason' => 'sale']))->assertOk()
            ->assertSee($sale->number)->assertDontSee($writeOff->number);
        $this->get(route('accounting.assets.disposals', ['reason' => 'disposal']))->assertOk()
            ->assertSee($writeOff->number)->assertDontSee($sale->number);
        $this->getJson(route('accounting.assets.disposals', ['reason' => 'repair']))->assertUnprocessable()
            ->assertJsonValidationErrors('reason');
        $this->get(route('accounting.assets.disposals.show', $sale))->assertOk()->assertSee('Rp 1.100.000')->assertSee('Rp 300.000');
        $this->post(route('accounting.assets.disposals.post', $sale), ['proceeds_account' => $cash])
            ->assertSessionHasErrors('asset_source');

        foreach ($items as $item) {
            $this->post(route('accounting.assets.post', $item), [
                'debit_account' => $this->account('1510'), 'credit_account' => $cash,
            ])->assertSessionHasNoErrors();
        }
        $this->post(route('accounting.assets.disposals.post', $sale), ['proceeds_account' => $cash])
            ->assertSessionHasErrors('asset_source');

        foreach ($run->lines as $line) {
            $this->post(route('accounting.assets.post', $line), [
                'debit_account' => $this->account('6121'), 'credit_account' => $this->account('1591'),
            ])->assertSessionHasNoErrors();
        }

        $this->post(route('accounting.assets.disposals.post', $sale), ['proceeds_account' => $cash])
            ->assertSessionHasNoErrors()->assertRedirect(route('accounting.assets.disposals.show', $sale));
        $this->post(route('accounting.assets.disposals.post', $sale), ['proceeds_account' => $cash])->assertSessionHasErrors('asset_source');
        $saleId = DB::table('accounting_asset_disposals')->where('asset_transaction_id', $sale->id)->value('journal_id');
        $this->assertDatabaseHas('accounting_journals', ['id' => $saleId, 'cash_flow' => 'investing']);
        $this->assertDatabaseHas('accounting_lines', ['journal_id' => $saleId, 'account_id' => $cash, 'debit' => 1_400_000]);
        $this->assertDatabaseHas('accounting_lines', ['journal_id' => $saleId, 'account_id' => $this->account('1510'), 'credit' => 1_200_000]);
        $this->assertDatabaseHas('accounting_lines', ['journal_id' => $saleId, 'account_id' => $this->account('1591'), 'debit' => 100_000]);
        $this->assertDatabaseHas('accounting_lines', ['journal_id' => $saleId, 'account_id' => $this->account('7120'), 'credit' => 300_000]);

        $this->post(route('accounting.assets.disposals.post', $writeOff))->assertSessionHasNoErrors();
        $writeOffId = DB::table('accounting_asset_disposals')->where('asset_transaction_id', $writeOff->id)->value('journal_id');
        $this->assertDatabaseHas('accounting_lines', ['journal_id' => $writeOffId, 'account_id' => $this->account('8110'), 'debit' => 1_100_000]);
        $this->assertDatabaseHas('accounting_journals', ['id' => $writeOffId, 'cash_flow' => null]);
        $this->post(route('accounting.assets.reverse', $run->lines->first()))->assertSessionHasErrors('asset_source');
        $this->assertDatabaseCount('accounting_asset_disposals', 2);
        $this->assertSame(DB::table('accounting_lines')->sum('debit'), DB::table('accounting_lines')->sum('credit'));
    }

    private function receive(int $quantity = 1): AssetTransaction
    {
        $category = AssetCategory::create(['code' => 'AXU', 'name' => 'Instalasi Uji', 'useful_life_months' => 12]);
        $item = AssetItem::create(['asset_category_id' => $category->id, 'code' => 'AXU-01', 'name' => 'Peralatan Uji']);
        $branch = AssetBranch::create(['code' => 'ACC-01', 'name' => 'Cabang Uji Accounting']);

        return app(AssetLedger::class)->record('in', [
            'reason' => 'purchase', 'transacted_on' => '2026-11-08',
            'asset_branch_id' => $branch->id, 'asset_item_id' => $item->id, 'quantity' => $quantity, 'unit_cost' => 1_200_000,
        ], auth()->user());
    }

    private function account(string $code): int
    {
        return DB::table('accounting_accounts')->where('code', $code)->value('id');
    }
}
