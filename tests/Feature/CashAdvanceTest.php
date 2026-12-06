<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\User;
use App\Services\CashAdvancePolicy;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CashAdvanceTest extends TestCase
{
    use RefreshDatabase;

    /** A one-pixel PNG, as the signature box sends it. */
    public const SIGNATURE = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->travelTo('2026-12-05 10:00:00');
        $this->seed(DemoSeeder::class);
    }

    public function test_the_cap_follows_the_days_worked_this_month_or_the_whole_basic_salary(): void
    {
        $policy = app(CashAdvancePolicy::class);
        $quote = $policy->quote($this->person('TSA-0012'));

        $this->assertGreaterThan(0, $quote['paid_days']);
        $this->assertEqualsWithDelta(5_900_000 * $quote['paid_days'] / $quote['full_days'], $quote['base'], 1);
        $this->assertSame(500_000.0, $quote['outstanding']);
        $this->assertEquals(floor(($quote['base'] - 500_000) / 1000) * 1000, $quote['available']);

        DB::table('cash_advance_settings')->update(['limit_basis' => 'basic_salary', 'limit_percent' => 50]);
        $this->assertEquals(5_900_000 * 0.5 - 500_000, $policy->quote($this->person('TSA-0012'))['available']);
    }

    public function test_hr_records_a_signed_advance_and_the_fee_comes_off_at_once(): void
    {
        $this->actingAs(User::firstWhere('username', 'hr.demo'));
        $employee = $this->person('TSA-0009');
        $available = $this->getJson(route('hris.cash-advances.quote', $employee))->assertOk()->json('available');
        $form = ['employee_id' => $employee->id, 'reason' => 'Biaya sekolah', 'terms_accepted' => '1', 'signature_data' => self::SIGNATURE];

        $this->post(route('hris.cash-advances.store'), $form + ['amount' => $available + 1000])->assertSessionHasErrors('amount');
        $this->post(route('hris.cash-advances.store'), ['amount' => 500_000] + array_diff_key($form, ['signature_data' => 1, 'terms_accepted' => 1]))
            ->assertSessionHasErrors(['signature_data', 'terms_accepted']);
        $this->post(route('hris.cash-advances.store'), $form + ['amount' => 500_000])->assertSessionHasNoErrors();

        $row = DB::table('cash_advance_requests')->where('employee_id', $employee->id)->latest('id')->first();
        $this->assertEquals([500_000, 10, 50_000, 450_000, 1], [$row->amount, $row->admin_fee_percent, $row->admin_fee, $row->disbursed_amount, $row->repayment_installments]);
        $this->assertSame('prorated', $row->limit_basis);
        $this->assertNotNull($row->terms_accepted_at);
        Storage::disk('local')->assertExists($row->signature_path);
        $this->get(route('hris.cash-advances.index'))->assertOk()->assertSee($row->request_number)->assertSee('Rp 450.000');
    }

    public function test_approved_advances_print_for_finance_and_their_owner_only(): void
    {
        $approved = DB::table('cash_advance_requests')->where('employee_id', $this->person('TSA-0012')->id)->where('status', 'approved')->latest('created_at')->first();
        $pending = DB::table('cash_advance_requests')->where('status', 'pending')->first();

        $this->actingAs(User::firstWhere('username', 'finance.demo'));
        $this->get(route('hris.cash-advances.print', $approved->id))->assertOk()->assertSee($approved->request_number)->assertSee('Diterima')->assertSee('data:image/png;base64', false);
        $this->get(route('hris.cash-advances.print', $pending->id))->assertNotFound();
        $this->get(route('hris.cash-advances.index'))->assertOk();
        $this->assertSame(200, $this->get(route('hris.cash-advances.export'))->getStatusCode());
        $this->get(route('hris.cash-advances.settings'))->assertForbidden();

        $this->actingAs(User::firstWhere('username', 'karyawan.demo'));
        $this->get(route('hris.cash-advances.print', $approved->id))->assertOk();
        $this->get(route('hris.cash-advances.index'))->assertForbidden();

        $other = DB::table('cash_advance_requests')->where('employee_id', $this->person('TSA-0009')->id)->where('status', 'approved')->value('id');
        $this->get(route('hris.cash-advances.print', $other))->assertForbidden();
    }

    public function test_hr_can_allow_instalments(): void
    {
        $this->actingAs(User::firstWhere('username', 'hr.demo'));
        $settings = ['limit_basis' => 'basic_salary', 'limit_percent' => 100, 'admin_fee_percent' => 5, 'minimum_amount' => 100_000, 'terms' => CashAdvancePolicy::DEFAULT_TERMS];

        $this->put(route('hris.cash-advances.settings.save'), $settings + ['allow_installments' => '1'])->assertSessionHasErrors('max_installments');
        $this->put(route('hris.cash-advances.settings.save'), $settings + ['allow_installments' => '1', 'max_installments' => 3])->assertSessionHasNoErrors();

        $employee = $this->person('TSA-0013');
        $this->post(route('hris.cash-advances.store'), [
            'employee_id' => $employee->id, 'amount' => 900_000, 'repayment_installments' => 4, 'reason' => 'Servis motor', 'terms_accepted' => '1', 'signature_data' => self::SIGNATURE,
        ])->assertSessionHasErrors('repayment_installments');
        $this->post(route('hris.cash-advances.store'), [
            'employee_id' => $employee->id, 'amount' => 900_000, 'repayment_installments' => 3, 'reason' => 'Servis motor', 'terms_accepted' => '1', 'signature_data' => self::SIGNATURE,
        ])->assertSessionHasNoErrors();
        $row = DB::table('cash_advance_requests')->where('employee_id', $employee->id)->latest('id')->first();
        $this->assertEquals([3, 45_000, 855_000], [$row->repayment_installments, $row->admin_fee, $row->disbursed_amount]);
    }

    private function person(string $number): Employee
    {
        return Employee::where('employee_number', $number)->firstOrFail();
    }
}
