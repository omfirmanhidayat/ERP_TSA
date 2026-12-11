<?php

namespace Tests\Feature;

use App\Models\Asset;
use App\Models\AssetBranch;
use App\Models\AssetItem;
use App\Models\AssetTransaction;
use App\Models\Employee;
use App\Models\User;
use App\Services\AssetLedger;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AssetTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->travelTo('2026-12-05 10:00:00');
        $this->seed(DemoSeeder::class);
    }

    public function test_the_demo_shows_every_asset_page_to_the_warehouse(): void
    {
        $this->actingAs($this->login('warehouse.demo'));
        $asset = Asset::where('status', 'assigned')->first();
        $document = AssetTransaction::where('type', 'assignment')->first();

        foreach ([
            route('asset.index'), route('asset.mine'), route('asset.requests'), route('asset.assets.index'), route('asset.assets.index', ['status' => 'held']),
            route('asset.assets.show', $asset), route('asset.depreciation'), route('asset.categories'), route('asset.items'), route('asset.branches'),
            route('asset.transactions.show', $document),
        ] as $url) {
            $this->get($url)->assertOk();
        }
        foreach (array_keys(array_diff_key(AssetLedger::TYPES, ['depreciation' => 1])) as $type) {
            $this->get(route('asset.transactions.index', $type))->assertOk();
            foreach (array_keys(AssetLedger::TYPES[$type][2]) as $reason) {
                $this->get(route('asset.transactions.create', ['type' => $type, 'reason' => $reason]))->assertOk();
            }
        }
        $this->get(route('asset.assets.export'))->assertOk()->assertDownload();

        $this->get(route('asset.index'))->assertSee('Aset per cabang')->assertSee('Basecamp Timur')->assertSee('Stok di bawah minimum');
        $this->assertSame(1, Asset::where('status', 'lost')->count());
        $this->assertSame(1, Asset::where('status', 'in_transit')->count());
        $this->assertSame(12, AssetTransaction::where('type', 'depreciation')->count());
        $this->assertSame(['approved' => 1, 'fulfilled' => 1, 'pending' => 2, 'rejected' => 1], DB::table('asset_requests')->pluck('status')->countBy()->sortKeys()->all());
    }

    public function test_asset_permissions_scope_team_requests_and_allow_independent_transaction_actions(): void
    {
        $manager = $this->login('atasan.demo');
        $member = $this->login('karyawan.demo');
        $outside = Employee::whereNotNull('user_id')->whereNotIn('id', [$manager->employee->id, $member->employee->id])->firstOrFail();
        $member->employee->update(['manager_id' => $manager->employee->id]);
        $outside->update(['manager_id' => null]);
        $form = ['asset_item_id' => AssetItem::firstWhere('code', 'SPL-CLV')->id, 'quantity' => 1];
        $this->actingAs($member)->post(route('asset.mine.store'), $form + ['reason' => 'Permintaan alat khusus anggota'])->assertRedirect(route('asset.mine'));
        $this->actingAs($outside->user)->post(route('asset.mine.store'), $form + ['reason' => 'Permintaan alat khusus luar tim'])->assertRedirect(route('asset.mine'));
        $mine = DB::table('asset_requests')->where('employee_id', $member->employee->id)->latest('id')->first()->request_number;
        $other = DB::table('asset_requests')->where('employee_id', $outside->id)->latest('id')->first()->request_number;

        $this->actingAs($manager)->get(route('asset.requests'))->assertOk()->assertSee($mine)->assertDontSee($other);
        $this->get(route('asset.assets.index'))->assertForbidden();
        $manager->givePermissionTo('asset.transactions.in.record');
        $this->get(route('asset.transactions.index', 'in'))->assertOk();
        $this->get(route('asset.transactions.create', 'in'))->assertOk();
        $this->post(route('asset.transactions.store', 'out'))->assertForbidden();
        $this->get(route('asset.assets.export'))->assertForbidden();

        $warehouse = $this->login('warehouse.demo');
        $this->actingAs($warehouse)->get(route('asset.requests'))->assertOk()->assertSee($other);
        $warehouse->roles->first()->revokePermissionTo('asset.requests.approve');
        $approvalId = DB::table('approval_requests')->where('request_type', 'asset')->where('request_id', DB::table('asset_requests')->where('request_number', $mine)->value('id'))->value('id');
        $this->actingAs($warehouse->fresh())->post(route('hris.approvals.decide', $approvalId), ['action' => 'approved'])->assertForbidden();
    }

    public function test_an_employee_sees_only_their_own_assets(): void
    {
        $this->actingAs($this->login('karyawan.demo'));

        $this->get(route('asset.mine'))->assertOk()->assertSee('Motor operasional')->assertSee('Ponsel operasional');
        $this->get(route('asset.index'))->assertForbidden();
        $this->get(route('asset.assets.index'))->assertForbidden();
        $this->get(route('asset.transactions.create', 'in'))->assertForbidden();
        $this->get(route('hris.me'))->assertOk()->assertSee(route('asset.mine'), false);
    }

    public function test_a_purchase_creates_tagged_units_that_can_be_handed_over_and_returned(): void
    {
        $this->actingAs($this->login('warehouse.demo'));
        $item = AssetItem::firstWhere('code', 'LPT-14');
        $warehouse = AssetBranch::firstWhere('code', 'GDG');
        $employee = Employee::firstWhere('employee_number', 'TSA-0006');

        $this->post(route('asset.transactions.store', 'in'), [
            'reason' => 'purchase', 'transacted_on' => '2026-12-04', 'asset_branch_id' => $warehouse->id, 'asset_item_id' => $item->id,
            'quantity' => 2, 'unit_cost' => 12_000_000, 'serial_numbers' => "PF-111\nPF-222", 'condition' => 'good', 'counterparty' => 'PT Datascrip',
        ])->assertSessionHasNoErrors();
        $units = Asset::where('serial_number', 'like', 'PF-%')->orderBy('serial_number')->get();
        $this->assertCount(2, $units);
        $this->assertMatchesRegularExpression('/^LPT-26\d{4}$/', $units[0]->asset_tag);
        $this->assertSame(['available', 48, 12_000_000.0], [$units[0]->status, $units[0]->useful_life_months, $units[0]->acquisition_cost]);

        $this->post(route('asset.transactions.store', 'assignment'), [
            'reason' => 'assign', 'transacted_on' => '2026-12-05', 'asset_branch_id' => $warehouse->id, 'employee_id' => $employee->id,
            'condition' => 'good', 'asset_ids' => [$units[0]->id],
        ])->assertSessionHasNoErrors();
        $this->assertSame(['assigned', $employee->id], [$units[0]->fresh()->status, $units[0]->fresh()->assigned_employee_id]);
        $document = AssetTransaction::where('type', 'assignment')->latest('id')->first();
        $this->get(route('asset.transactions.show', $document))->assertOk()->assertSee('Berita acara serah terima aset')->assertSee($employee->full_name);

        $this->post(route('asset.transactions.store', 'assignment'), [
            'reason' => 'assign', 'transacted_on' => '2026-12-05', 'asset_branch_id' => $warehouse->id, 'employee_id' => $employee->id,
            'condition' => 'good', 'asset_ids' => [$units[0]->id],
        ])->assertSessionHasErrors('asset_ids');

        $this->post(route('asset.transactions.store', 'assignment'), [
            'reason' => 'return', 'transacted_on' => '2026-12-05', 'asset_branch_id' => $warehouse->id, 'condition' => 'minor_damage', 'asset_ids' => [$units[0]->id],
        ])->assertSessionHasNoErrors();
        $this->assertSame(['available', null, 'minor_damage'], [$units[0]->fresh()->status, $units[0]->fresh()->assigned_employee_id, $units[0]->fresh()->condition]);
        $this->assertSame(3, $units[0]->lines()->count());

        $returned = AssetTransaction::where('type', 'assignment')->where('reason', 'return')->latest('id')->first();
        $this->assertSame($employee->id, $returned->employee_id);
        $this->get(route('asset.transactions.show', $returned))->assertOk()
            ->assertSee('Berita acara pengembalian aset')->assertSee($employee->full_name)->assertSee('Kondisi rusak ringan');

        $returned->update(['employee_id' => null]);
        $this->get(route('asset.transactions.show', $returned))->assertOk()->assertSee($employee->full_name);
    }

    public function test_return_pickers_filter_the_holder_and_allow_recovering_an_asset_without_a_holder(): void
    {
        $this->actingAs($this->login('warehouse.demo'));
        $asset = Asset::where('status', 'assigned')->whereNotNull('assigned_employee_id')->firstOrFail();
        $another = Asset::where('status', 'assigned')->where('assigned_employee_id', '!=', $asset->assigned_employee_id)->firstOrFail();
        $path = route('asset.transactions.create', [
            'type' => 'assignment', 'reason' => 'return', 'holder' => $asset->assigned_employee_id,
        ]);
        $this->get(route('asset.transactions.index', 'assignment'))->assertOk()->assertSee($path);
        $this->get($path)->assertOk()->assertSee($asset->asset_tag)->assertDontSee($another->asset_tag);

        $payload = ['reason' => 'return', 'transacted_on' => '2026-12-05', 'asset_branch_id' => $asset->asset_branch_id, 'condition' => 'good'];
        $this->post(route('asset.transactions.store', 'assignment'), $payload + ['asset_ids' => [$asset->id, $another->id]])
            ->assertSessionHasErrors('asset_ids');
        $this->assertSame('assigned', $asset->fresh()->status);

        $asset->update(['assigned_employee_id' => null]);
        $this->get(route('asset.transactions.index', 'assignment'))->assertOk()->assertSee('tanpa pemakai tercatat');
        $this->get(route('asset.transactions.create', ['type' => 'assignment', 'reason' => 'return', 'holder' => 'unassigned']))
            ->assertOk()->assertSee($asset->asset_tag)->assertDontSee($another->asset_tag);
        $this->post(route('asset.transactions.store', 'assignment'), $payload + ['asset_ids' => [$asset->id]])->assertSessionHasNoErrors();
        $this->assertSame('available', $asset->fresh()->status);
    }

    public function test_sending_out_needs_the_details_each_reason_requires(): void
    {
        $this->actingAs($this->login('warehouse.demo'));
        $asset = Asset::where('status', 'available')->whereHas('branch', fn ($query) => $query->where('code', 'GDG'))->first();
        $warehouse = $asset->asset_branch_id;
        $east = AssetBranch::firstWhere('code', 'BT')->id;

        $this->post(route('asset.transactions.store', 'out'), ['reason' => 'service', 'transacted_on' => '2026-12-05', 'asset_ids' => [$asset->id]])->assertSessionHasErrors('counterparty');
        $this->post(route('asset.transactions.store', 'out'), ['reason' => 'disposal', 'transacted_on' => '2026-12-05', 'asset_ids' => [$asset->id]])->assertSessionHasErrors('notes');
        $this->post(route('asset.transactions.store', 'out'), [
            'reason' => 'transfer', 'transacted_on' => '2026-12-05', 'asset_ids' => [$asset->id], 'asset_branch_id' => $warehouse, 'destination_branch_id' => $warehouse,
        ])->assertSessionHasErrors('destination_branch_id');

        $this->post(route('asset.transactions.store', 'out'), [
            'reason' => 'transfer', 'transacted_on' => '2026-12-05', 'asset_ids' => [$asset->id], 'asset_branch_id' => $warehouse, 'destination_branch_id' => $east,
        ])->assertSessionHasNoErrors();
        $this->assertSame(['in_transit', $warehouse, $east], [$asset->fresh()->status, $asset->fresh()->asset_branch_id, $asset->fresh()->destination_branch_id]);
        $this->get(route('asset.transactions.create', ['type' => 'in', 'reason' => 'transfer_in', 'branch' => $east]))->assertSee($asset->asset_tag);

        $this->post(route('asset.transactions.store', 'in'), ['reason' => 'transfer_in', 'transacted_on' => '2026-12-05', 'asset_ids' => [$asset->id], 'asset_branch_id' => $east, 'condition' => 'good'])
            ->assertSessionHasNoErrors();
        $this->assertSame(['available', $east, null], [$asset->fresh()->status, $asset->fresh()->asset_branch_id, $asset->fresh()->destination_branch_id]);
    }

    public function test_an_employee_request_needs_the_warehouse_and_is_closed_by_the_hand_over(): void
    {
        $employeeUser = $this->login('karyawan.demo');
        $item = AssetItem::firstWhere('code', 'SPL-CLV');

        $this->actingAs($employeeUser)->post(route('asset.mine.store'), ['asset_item_id' => $item->id, 'quantity' => 1, 'reason' => 'Cleaver lama tumpul dan sering gagal potong.'])
            ->assertSessionHasNoErrors();
        $request = DB::table('asset_requests')->where('employee_id', $employeeUser->employee->id)->latest('id')->first();
        $this->assertSame('pending', $request->status);
        $this->get(route('asset.mine'))->assertSee('Fiber cleaver')->assertSee('Menunggu');

        $approval = DB::table('approval_requests')->where('request_type', 'asset')->where('request_id', $request->id)->first();
        $this->actingAs($this->login('atasan.demo'))->post(route('hris.approvals.decide', $approval->id), ['action' => 'approved'])->assertForbidden();

        $this->actingAs($this->login('warehouse.demo'));
        $this->get(route('asset.requests'))->assertOk()->assertSee($request->request_number)->assertSee('Setujui');
        $this->post(route('hris.approvals.decide', $approval->id), ['action' => 'approved'])->assertSessionHasNoErrors();
        $this->assertSame('approved', DB::table('asset_requests')->find($request->id)->status);

        $this->get(route('asset.transactions.create', ['type' => 'assignment', 'reason' => 'assign', 'request' => $request->id]))->assertOk()->assertSee($request->request_number);
        $unit = Asset::where('asset_item_id', $item->id)->where('status', 'available')->first() ?? $this->buy($item);
        $wrongItem = $this->buy(AssetItem::firstWhere('code', 'LPT-14'));
        $this->post(route('asset.transactions.store', 'assignment'), [
            'reason' => 'assign', 'transacted_on' => '2026-12-05', 'asset_branch_id' => $wrongItem->asset_branch_id,
            'employee_id' => $employeeUser->employee->id, 'condition' => 'good', 'asset_ids' => [$wrongItem->id], 'asset_request_id' => $request->id,
        ])->assertSessionHasErrors('asset_ids');
        $this->assertSame('approved', DB::table('asset_requests')->find($request->id)->status);
        $this->assertSame('available', $wrongItem->fresh()->status);
        $this->post(route('asset.transactions.store', 'assignment'), [
            'reason' => 'assign', 'transacted_on' => '2026-12-05', 'asset_branch_id' => $unit->asset_branch_id, 'employee_id' => $employeeUser->employee->id,
            'condition' => 'good', 'asset_ids' => [$unit->id], 'asset_request_id' => $request->id,
        ])->assertSessionHasNoErrors();

        $this->assertSame('fulfilled', DB::table('asset_requests')->find($request->id)->status);
        $this->assertSame($employeeUser->employee->id, $unit->fresh()->assigned_employee_id);
        $this->actingAs($employeeUser)->get(route('asset.mine'))->assertSee('Diserahkan')->assertSee($unit->asset_tag);
    }

    public function test_depreciation_posts_one_month_at_a_time_and_only_finance_may_post_it(): void
    {
        $ledger = app(AssetLedger::class);
        $asset = $this->buy(AssetItem::firstWhere('code', 'LPT-14'), '2026-11-10', 4_800_000);
        $this->assertEquals(200_000, $ledger->expectedAccumulated($asset, CarbonImmutable::parse('2026-12-31')));
        $opm = $this->buy(AssetItem::firstWhere('code', 'ALU-OPM'), '2026-11-10', 960_000);
        $this->assertEquals(20_000, $ledger->expectedAccumulated($opm, CarbonImmutable::parse('2026-11-30')));
        $this->assertEquals(39_583.33, $ledger->expectedAccumulated($opm, CarbonImmutable::parse('2026-12-31')));

        $this->actingAs($this->login('warehouse.demo'))->post(route('asset.depreciation.store'), ['month' => '2026-12'])->assertForbidden();
        $this->actingAs($this->login('finance.demo'));
        $this->post(route('asset.depreciation.store'), ['month' => '2027-01'])->assertSessionHasErrors('month');
        $this->post(route('asset.depreciation.store'), ['month' => '2026-10'])->assertSessionHasErrors('month');
        $this->post(route('asset.depreciation.store'), ['month' => '2026-12'])->assertSessionHasNoErrors();

        $run = AssetTransaction::where('type', 'depreciation')->where('period_code', '2026-12')->first();
        $this->assertEquals(200_000, $asset->fresh()->accumulated_depreciation);
        $this->assertEquals(4_600_000, $asset->fresh()->bookValue());
        $this->assertEquals($run->lines()->sum('amount'), $run->total_value);

        $this->delete(route('asset.depreciation.destroy', $run))->assertSessionHasNoErrors();
        $this->assertEquals(0, $asset->fresh()->accumulated_depreciation);
        $this->assertNull($asset->fresh()->depreciated_until);
    }

    public function test_a_lost_asset_leaves_the_books_and_can_be_found_again(): void
    {
        $this->actingAs($this->login('warehouse.demo'));
        $asset = Asset::where('status', 'assigned')->first();
        $holder = $asset->assigned_employee_id;

        $this->post(route('asset.transactions.store', 'lost'), ['reason' => 'theft', 'transacted_on' => '2026-12-05', 'asset_ids' => [$asset->id], 'notes' => 'Singkat'])->assertSessionHasErrors('notes');
        $this->post(route('asset.transactions.store', 'lost'), [
            'reason' => 'theft', 'transacted_on' => '2026-12-05', 'asset_ids' => [$asset->id], 'employee_id' => $holder, 'notes' => 'Hilang di parkiran basecamp malam hari.',
        ])->assertSessionHasNoErrors();
        $this->assertSame(['lost', null], [$asset->fresh()->status, $asset->fresh()->assigned_employee_id]);
        $this->get(route('asset.transactions.show', AssetTransaction::where('type', 'lost')->latest('id')->first()))->assertSee('Berita acara kehilangan aset');

        $this->post(route('asset.transactions.store', 'adjustment'), [
            'reason' => 'found', 'transacted_on' => '2026-12-05', 'asset_ids' => [$asset->id], 'asset_branch_id' => AssetBranch::firstWhere('code', 'GDG')->id, 'condition' => 'good',
        ])->assertSessionHasNoErrors();
        $this->assertSame('available', $asset->fresh()->status);
    }

    public function test_multi_asset_handover_by_item_quantities_assigns_multiple_types_in_one_document(): void
    {
        $this->actingAs($this->login('warehouse.demo'));
        $branch = AssetBranch::firstWhere('code', 'GDG');
        $opmItem = AssetItem::firstWhere('code', 'ALU-OPM');
        $laptopItem = AssetItem::firstWhere('code', 'LPT-14');
        $employee = Employee::where('employment_status', 'active')->firstOrFail();

        $opm = $this->buy($opmItem, '2026-12-01', 900_000);
        $lap1 = $this->buy($laptopItem, '2026-12-01', 5_000_000);
        $lap2 = $this->buy($laptopItem, '2026-12-01', 5_000_000);

        // Requesting more than available stock fails validation
        $this->post(route('asset.transactions.store', 'assignment'), [
            'reason' => 'assign',
            'transacted_on' => '2026-12-05',
            'asset_branch_id' => $branch->id,
            'employee_id' => $employee->id,
            'condition' => 'good',
            'item_quantities' => [$opmItem->id => 99],
        ])->assertSessionHasErrors('item_quantities');

        // Assign 1 OPM + 2 Laptop in a single handover document via item_quantities
        $this->post(route('asset.transactions.store', 'assignment'), [
            'reason' => 'assign',
            'transacted_on' => '2026-12-05',
            'asset_branch_id' => $branch->id,
            'employee_id' => $employee->id,
            'condition' => 'good',
            'item_quantities' => [
                $opmItem->id => 1,
                $laptopItem->id => 2,
            ],
        ])->assertSessionHasNoErrors();

        $handover = AssetTransaction::with('lines.asset')->where('type', 'assignment')->where('reason', 'assign')->latest('id')->firstOrFail();
        $this->assertSame(3, $handover->lines->count());
        $this->assertSame(1, $handover->lines->where('asset.asset_item_id', $opmItem->id)->count());
        $this->assertSame(2, $handover->lines->where('asset.asset_item_id', $laptopItem->id)->count());
        $this->assertSame($employee->id, $handover->lines->first()->asset->fresh()->assigned_employee_id);
        $this->assertSame('assigned', $handover->lines->last()->asset->fresh()->status);

        $this->get(route('asset.transactions.show', $handover))
            ->assertOk()
            ->assertSee('Ringkasan per jenis aset:')
            ->assertSee($opmItem->name)
            ->assertSee($laptopItem->name);

        $this->get(route('asset.transactions.index', 'assignment'))
            ->assertOk()
            ->assertSee($employee->full_name)
            ->assertSee('&times; 2', false);
    }

    private function buy(AssetItem $item, string $date = '2026-12-01', int $cost = 1_000_000): Asset
    {
        $transaction = app(AssetLedger::class)->record('in', [
            'reason' => 'purchase', 'transacted_on' => $date, 'asset_branch_id' => AssetBranch::firstWhere('code', 'GDG')->id, 'asset_item_id' => $item->id,
            'quantity' => 1, 'unit_cost' => $cost, 'condition' => 'good',
        ], $this->login('warehouse.demo'));

        return $transaction->lines()->first()->asset;
    }

    private function login(string $username): User
    {
        return User::firstWhere('username', $username);
    }
}
