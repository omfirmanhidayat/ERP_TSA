<?php

namespace Tests\Feature;

use App\Models\Project;
use App\Models\User;
use App\Services\ModuleConnections;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ProjectFinanceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->travelTo('2026-12-09 10:00:00');
        $this->seed(RoleSeeder::class);
    }

    public function test_a_payment_term_is_invoiced_once_in_accounting_and_its_payment_shows_on_the_project(): void
    {
        $this->actingAs(User::factory()->create()->assignRole('Super Admin'));
        $project = Project::factory()->create(['contract_value' => 100_000_000, 'client' => 'PT Telko']);
        $other = Project::factory()->create();
        $this->post(route('project.terms.store', $project), ['name' => 'Termin 1', 'percent' => 30, 'retention_percent' => 5])->assertSessionHasNoErrors();
        $term = DB::table('project_payment_terms')->value('id');

        $this->get(route('project.show', [$project, 'tab' => 'contract', 'section' => 'terms']))->assertOk()->assertSee('Buat invoice')
            ->assertSee(route('accounting.create', ['invoicing', 'term' => $term]), false);
        $this->get(route('accounting.create', ['invoicing', 'term' => $term]))->assertOk()
            ->assertSee('name="project_payment_term_id" value="'.$term.'"', false)->assertSee('PT Telko')->assertSee('value="28500000"', false)->assertSee('retensi 5% ditahan');

        $revenue = DB::table('accounting_accounts')->where('code', '4100')->value('id');
        $invoice = ['kind' => 'invoice', 'number' => 'INV-001', 'party' => 'PT Telko', 'description' => 'Termin 1', 'date' => '2026-12-09', 'due_date' => '2027-01-08',
            'account_id' => $revenue, 'amount' => '28.500.000', 'project_payment_term_id' => $term];
        $this->post(route('accounting.documents.store'), $invoice + ['project_id' => $other->id])->assertSessionHasErrors('project_id');
        $this->post(route('accounting.documents.store'), array_replace($invoice, ['kind' => 'bill']) + ['project_id' => $project->id])->assertSessionHasErrors('project_payment_term_id');
        $this->post(route('accounting.documents.store'), $invoice + ['project_id' => $project->id])->assertSessionHasNoErrors();
        $this->post(route('accounting.documents.store'), array_replace($invoice, ['number' => 'INV-002']) + ['project_id' => $project->id])->assertSessionHasErrors('number');

        $document = DB::table('accounting_documents')->where('number', 'INV-001')->first();
        $this->assertSame($term, (int) $document->project_payment_term_id);
        $this->get(route('project.show', [$project, 'tab' => 'contract', 'section' => 'terms']))->assertOk()->assertSee('INV-001')->assertSee('Draf')->assertDontSee('Buat invoice');

        $this->post(route('accounting.documents.post', $document->id))->assertSessionHasNoErrors();
        $bank = DB::table('accounting_accounts')->where('code', '1110')->value('id');
        $this->post(route('accounting.documents.settle', $document->id), ['date' => '2026-12-09', 'account_id' => $bank, 'amount' => '10.000.000'])->assertSessionHasNoErrors();
        $this->get(route('project.show', [$project, 'tab' => 'contract', 'section' => 'terms']))->assertOk()->assertSee('Dibayar sebagian')->assertSee('sisa Rp 18.500.000');

        app(ModuleConnections::class)->save([], array_values(array_diff(array_keys(ModuleConnections::LINKS), ['accounting_project'])));
        $this->get(route('project.show', [$project, 'tab' => 'contract', 'section' => 'terms']))->assertOk()->assertDontSee('INV-001')->assertDontSee('Buat invoice');
    }

    public function test_subcontract_bills_come_from_accounts_payable(): void
    {
        $this->actingAs(User::factory()->create()->assignRole('Super Admin'));
        $project = Project::factory()->create();
        $subcontract = ['number' => 'SUB-01', 'vendor' => 'CV Mitra Fiber', 'scope' => 'Tarik kabel feeder', 'signed_on' => '2026-12-01', 'value' => '20.000.000', 'retention_percent' => 5, 'status' => 'active'];
        $this->post(route('project.subcontracts.store', $project), $subcontract)->assertRedirect(route('project.show', [$project, 'tab' => 'contract', 'section' => 'subcontracts']));
        $this->post(route('project.subcontracts.store', $project), $subcontract)->assertSessionHasErrors('number');
        $id = DB::table('project_subcontracts')->value('id');
        $this->assertSame(20_000_000, (int) DB::table('project_subcontracts')->value('value'));

        $this->get(route('accounting.create', ['payables', 'subcontract' => $id]))->assertOk()->assertSee('CV Mitra Fiber')->assertSee('name="project_subcontract_id"', false);
        $this->post(route('accounting.documents.store'), [
            'kind' => 'bill', 'number' => 'TAG-01', 'party' => 'CV Mitra Fiber', 'description' => 'Progres 1', 'date' => '2026-12-09', 'due_date' => '2026-12-30',
            'account_id' => DB::table('accounting_accounts')->where('code', '6100')->value('id'), 'amount' => '8.000.000', 'project_id' => $project->id, 'project_subcontract_id' => $id,
        ])->assertSessionHasNoErrors();
        DB::table('accounting_documents')->where('number', 'TAG-01')->update(['posted_at' => now(), 'paid' => 3_000_000]);

        $this->get(route('project.show', [$project, 'tab' => 'contract', 'section' => 'subcontracts']))->assertOk()
            ->assertSee('CV Mitra Fiber')->assertSee('Rp 8.000.000')->assertSee('Utang Rp 5.000.000')->assertSee('Rp 12.000.000');
        $this->delete(route('project.subcontracts.destroy', [$project, $id]))->assertSessionHasErrors('subcontract');
    }

    public function test_fund_requests_are_approved_by_another_manager_and_disbursed_by_accounting(): void
    {
        $requester = User::factory()->create()->assignRole('CTO');
        $project = Project::factory()->create(['budget' => 50_000_000]);
        $this->actingAs($requester)->post(route('project.funds.store', $project), ['category' => 'equipment', 'purpose' => 'Sewa crane', 'amount' => '2.500.000'])
            ->assertRedirect(route('project.show', [$project, 'tab' => 'funds']));
        $fund = DB::table('project_fund_requests')->first();
        $this->assertSame(['DANA-0001', 'submitted', 2_500_000], [$fund->number, $fund->status, (int) $fund->amount]);
        $this->put(route('project.funds.decide', [$project, $fund->id]), ['decision' => 'approved'])->assertSessionHasErrors('fund');

        $manager = User::factory()->create()->assignRole('CEO');
        $this->actingAs($manager)->put(route('project.funds.decide', [$project, $fund->id]), ['decision' => 'rejected'])->assertSessionHasErrors('decision_note');
        $this->put(route('project.funds.decide', [$project, $fund->id]), ['decision' => 'approved'])->assertSessionHasNoErrors();
        $this->put(route('project.funds.decide', [$project, $fund->id]), ['decision' => 'approved'])->assertSessionHasErrors('fund');

        $accounting = User::factory()->create()->assignRole('Super Admin');
        $this->actingAs($accounting)->get(route('project.show', [$project, 'tab' => 'funds']))->assertOk()->assertSee('Cairkan')->assertSee('Sewa crane');
        $cash = DB::table('accounting_accounts')->where('code', '1100')->value('id');
        $expense = DB::table('accounting_accounts')->where('code', '6100')->value('id');
        $this->put(route('project.funds.disburse', [$project, $fund->id]), ['disbursed_on' => '2026-12-09', 'cash_account_id' => $expense, 'debit_account_id' => $expense])
            ->assertSessionHasErrors('cash_account_id');
        $this->put(route('project.funds.disburse', [$project, $fund->id]), ['disbursed_on' => '2026-12-09', 'cash_account_id' => $cash, 'debit_account_id' => $expense])->assertSessionHasNoErrors();

        $fund = DB::table('project_fund_requests')->find($fund->id);
        $this->assertSame('disbursed', $fund->status);
        $journal = DB::table('accounting_journals')->find($fund->journal_id);
        $this->assertSame([$project->id, 'project_fund', 'operating'], [(int) $journal->project_id, $journal->source, $journal->cash_flow]);
        $this->assertSame(2_500_000, (int) DB::table('accounting_lines')->where('journal_id', $journal->id)->where('account_id', $expense)->value('debit'));
        $this->put(route('project.funds.disburse', [$project, $fund->id]), ['disbursed_on' => '2026-12-09', 'cash_account_id' => $cash, 'debit_account_id' => $expense])->assertSessionHasErrors('fund');

        $this->get(route('project.show', [$project, 'tab' => 'finance']))->assertOk()
            ->assertViewHas('costCategories', fn ($rows) => $rows->firstWhere('key', 'other')['actual'] === 2_500_000);
        $this->actingAs(User::factory()->create()->assignRole('HR Admin'))->post(route('project.funds.store', $project), ['category' => 'other', 'purpose' => 'x', 'amount' => 1])->assertForbidden();
    }
}
