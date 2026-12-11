<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\InventoryCategory;
use App\Models\InventoryItem;
use App\Models\InventoryLocation;
use App\Models\InventoryMovement;
use App\Models\InventoryOpname;
use App\Models\InventoryPurchaseOrder;
use App\Models\InventoryRequest;
use App\Models\InventorySupplier;
use App\Models\InventoryUom;
use App\Models\InventoryWarehouse;
use App\Models\Project;
use App\Models\ProjectClient;
use App\Models\User;
use App\Models\WorkSite;
use App\Services\Branding;
use App\Services\InventoryReportService;
use Database\Seeders\DemoSeeder;
use Database\Seeders\InventoryDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InventoryTest extends TestCase
{
    use RefreshDatabase;

    private User $warehouse;

    private User $supervisor;

    private User $finance;

    private User $technician;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed(DemoSeeder::class);

        $this->warehouse = User::where('username', 'warehouse.demo')->firstOrFail();
        $this->supervisor = User::where('username', 'atasan.demo')->firstOrFail();
        $this->finance = User::where('username', 'finance.demo')->firstOrFail();
        $this->technician = User::where('username', 'karyawan.demo')->firstOrFail();
    }

    public function test_master_data_transactions_valuation_reports_settings_and_audit_work(): void
    {
        $this->actingAs($this->warehouse);

        $this->get(route('inventory.index'))->assertOk()->assertSee('Inventory');
        $this->get(route('inventory.guide'))->assertOk()->assertSee('Alur Permintaan Barang Teknisi');

        // Master Data: Category + Sub-category, UoM & Conversion, Warehouse + Rack/Bin, Supplier, Item
        $this->post(route('inventory.master.categories.store'), ['code' => 'FBR', 'name' => 'Fiber Optic'])->assertSessionHasNoErrors();
        $parentCat = InventoryCategory::where('code', 'FBR')->firstOrFail();
        $this->post(route('inventory.master.categories.store'), ['code' => 'FBR-KBL', 'name' => 'Kabel', 'parent_id' => $parentCat->id])->assertSessionHasNoErrors();
        $subCat = InventoryCategory::where('code', 'FBR-KBL')->firstOrFail();

        $this->post(route('inventory.master.uoms.store'), ['code' => 'DRUM', 'name' => 'Drum'])->assertSessionHasNoErrors();
        $mtr = InventoryUom::where('code', 'MTR')->firstOrFail();
        $drum = InventoryUom::where('code', 'DRUM')->firstOrFail();

        $this->post(route('inventory.master.warehouses.store'), ['code' => 'WH-JKT', 'name' => 'Gudang Jakarta'])->assertSessionHasNoErrors();
        $this->post(route('inventory.master.warehouses.store'), ['code' => 'WH-BDG', 'name' => 'Gudang Bandung'])->assertSessionHasNoErrors();
        $whJkt = InventoryWarehouse::where('code', 'WH-JKT')->firstOrFail();
        $whBdg = InventoryWarehouse::where('code', 'WH-BDG')->firstOrFail();

        $this->post(route('inventory.master.locations.store'), [
            'warehouse_id' => $whJkt->id,
            'code' => 'R1-B1',
            'rack' => 'R1',
            'bin' => 'B1',
            'name' => 'Rak 1 Bin 1',
        ])->assertSessionHasNoErrors();
        $locJkt = InventoryLocation::where('code', 'R1-B1')->firstOrFail();

        $this->post(route('inventory.master.suppliers.store'), [
            'code' => 'SUP-NET',
            'name' => 'PT Kabel Sentosa',
            'payment_terms' => 'NET 30',
        ])->assertSessionHasNoErrors();
        $supplier = InventorySupplier::where('code', 'SUP-NET')->firstOrFail();

        $this->post(route('inventory.master.items.store'), [
            'code' => 'DC-1C',
            'name' => 'Kabel Dropcore 1 Core',
            'category_id' => $parentCat->id,
            'sub_category_id' => $subCat->id,
            'base_uom_id' => $mtr->id,
            'default_supplier_id' => $supplier->id,
            'min_stock' => 250,
            'standard_price' => 1200,
        ])->assertSessionHasNoErrors();
        $item = InventoryItem::where('code', 'DC-1C')->firstOrFail();

        // Conversion: 1 DRUM = 100 MTR for DC-1C
        $this->post(route('inventory.master.uom-conversions.store'), [
            'item_id' => $item->id,
            'from_uom_id' => $drum->id,
            'to_uom_id' => $mtr->id,
            'factor' => 100,
        ])->assertSessionHasNoErrors();

        $client = ProjectClient::create(['code' => 'CLI-01', 'name' => 'PT Klien Uji']);
        $project = Project::create(['code' => 'PRJ-01', 'name' => 'Rollout FTTH', 'client' => $client->name, 'project_client_id' => $client->id, 'status' => 'active', 'starts_on' => '2026-12-01']);
        $techEmployee = $this->technician->employee()->firstOrFail();

        // GRN Batch 1: 2 DRUM = 200 MTR at Rp 100.000/DRUM => Rp 1.000/MTR
        $this->post(route('inventory.transactions.grn.store'), [
            'movement_date' => '2026-12-01',
            'item_id' => $item->id,
            'warehouse_id' => $whJkt->id,
            'location_id' => $locJkt->id,
            'uom_id' => $drum->id,
            'quantity' => 2,
            'unit_cost' => 100000,
            'supplier_id' => $supplier->id,
        ])->assertSessionHasNoErrors();

        // GRN Batch 2: 100 MTR at Rp 1.500/MTR => total 300 MTR, weighted avg = (200*1000 + 100*1500)/300 = 1166.67
        $this->post(route('inventory.transactions.grn.store'), [
            'movement_date' => '2026-12-02',
            'item_id' => $item->id,
            'warehouse_id' => $whJkt->id,
            'location_id' => $locJkt->id,
            'uom_id' => $mtr->id,
            'quantity' => 100,
            'unit_cost' => 1500,
            'supplier_id' => $supplier->id,
        ])->assertSessionHasNoErrors();

        $this->assertEquals(300.0, (float) $item->stocks()->sum('quantity'));
        $this->assertEqualsWithDelta(1166.67, (float) $item->fresh()->avg_cost, 0.5);

        // Switch valuation method to FIFO and issue 150 MTR to Project & Technician (consumes oldest 1000/MTR batch)
        $this->put(route('inventory.settings.update'), [
            'valuation_method' => 'fifo',
            'number_reset' => 'monthly',
            'prefix_grn' => 'GRN',
            'prefix_out' => 'OUT',
            'prefix_trf' => 'TRF',
            'prefix_ret' => 'RET',
            'prefix_adj' => 'ADJ',
            'prefix_opn' => 'OPN',
            'prefix_mr' => 'MR',
            'prefix_pr' => 'PR',
            'prefix_po' => 'PO',
            'mr_approval_l1_role' => 'Atasan',
            'mr_approval_l2_role' => 'Warehouse',
            'pr_approval_l1_role' => 'Atasan',
            'pr_approval_l2_role' => 'Finance',
        ])->assertSessionHasNoErrors();

        $this->post(route('inventory.transactions.issue.store'), [
            'movement_date' => '2026-12-03',
            'item_id' => $item->id,
            'warehouse_id' => $whJkt->id,
            'location_id' => $locJkt->id,
            'uom_id' => $mtr->id,
            'quantity' => 150,
            'project_id' => $project->id,
            'employee_id' => $techEmployee->id,
            'project_client_id' => $client->id,
        ])->assertSessionHasNoErrors();

        // Remaining FIFO layers: 50 * 1000 + 100 * 1500 = 200,000; qty = 150 (< min_stock 250)
        $this->assertEquals(150.0, (float) $item->stocks()->sum('quantity'));

        // Transfer 20 MTR to Bandung
        $this->post(route('inventory.transactions.transfer.store'), [
            'movement_date' => '2026-12-04',
            'item_id' => $item->id,
            'from_warehouse_id' => $whJkt->id,
            'from_location_id' => $locJkt->id,
            'to_warehouse_id' => $whBdg->id,
            'quantity' => 20,
        ])->assertSessionHasNoErrors();
        $this->assertEquals(130.0, (float) $item->stocks()->where('warehouse_id', $whJkt->id)->sum('quantity'));
        $this->assertEquals(20.0, (float) $item->stocks()->where('warehouse_id', $whBdg->id)->sum('quantity'));

        // Field Return +10 MTR to Jakarta, Supplier Return -5 MTR from Jakarta, Adjustment +5 MTR to Jakarta
        $this->post(route('inventory.transactions.return.store'), [
            'return_kind' => 'field',
            'movement_date' => '2026-12-05',
            'item_id' => $item->id,
            'warehouse_id' => $whJkt->id,
            'location_id' => $locJkt->id,
            'quantity' => 10,
            'project_id' => $project->id,
            'employee_id' => $techEmployee->id,
        ])->assertSessionHasNoErrors();

        $this->post(route('inventory.transactions.return.store'), [
            'return_kind' => 'supplier',
            'movement_date' => '2026-12-05',
            'item_id' => $item->id,
            'warehouse_id' => $whJkt->id,
            'location_id' => $locJkt->id,
            'quantity' => 5,
            'supplier_id' => $supplier->id,
        ])->assertSessionHasNoErrors();

        $this->post(route('inventory.transactions.adjustment.store'), [
            'movement_date' => '2026-12-06',
            'item_id' => $item->id,
            'warehouse_id' => $whJkt->id,
            'location_id' => $locJkt->id,
            'direction' => 'in',
            'quantity' => 5,
            'notes' => 'Koreksi fisik kabel lebih 5 meter',
        ])->assertRedirect()->assertSessionHasNoErrors();
        // WH-JKT = 130 + 10 - 5 + 5 = 140
        $this->assertEquals(140.0, (float) $item->stocks()->where('warehouse_id', $whJkt->id)->sum('quantity'));

        // Stock Opname: create draft in WH-BDG and post physical 18 (-2 diff)
        $this->post(route('inventory.transactions.opname.store'), [
            'opname_date' => '2026-12-07',
            'warehouse_id' => $whBdg->id,
            'notes' => 'Opname awal',
        ])->assertSessionHasNoErrors();
        $opname = InventoryOpname::latest('id')->firstOrFail();
        $line = $opname->items()->firstOrFail();
        $this->post(route('inventory.transactions.opname.post', $opname), [
            'counts' => [$line->id => ['physical_qty' => 18, 'notes' => 'Selisih potong']],
        ])->assertSessionHasNoErrors();
        $this->assertSame('posted', $opname->fresh()->status);
        $this->assertEquals(18.0, (float) $item->stocks()->where('warehouse_id', $whBdg->id)->sum('quantity'));

        // All 7 Report pages load cleanly
        $this->get(route('inventory.reports.current-stock'))->assertOk()->assertSee('DC-1C');
        $this->get(route('inventory.reports.stock-card', ['item_id' => $item->id]))->assertOk()->assertSee('GRN-202612-0001');
        $this->get(route('inventory.reports.reorder-alerts'))->assertOk()->assertSee('Kabel Dropcore 1 Core');
        $this->get(route('inventory.reports.mutations'))->assertOk()->assertSee('DC-1C');
        $this->get(route('inventory.reports.valuation'))->assertOk()->assertSee('FIFO');
        $this->get(route('inventory.reports.usage'))->assertOk()->assertSee('Rollout FTTH');
        $this->get(route('inventory.reports.aging'))->assertOk()->assertSee('DC-1C');

        // Period lock blocks earlier date
        $this->put(route('inventory.settings.update'), [
            'valuation_method' => 'fifo',
            'period_lock_date' => '2026-12-08',
            'number_reset' => 'monthly',
            'prefix_grn' => 'GRN', 'prefix_out' => 'OUT', 'prefix_trf' => 'TRF', 'prefix_ret' => 'RET',
            'prefix_adj' => 'ADJ', 'prefix_opn' => 'OPN', 'prefix_mr' => 'MR', 'prefix_pr' => 'PR', 'prefix_po' => 'PO',
            'mr_approval_l1_role' => 'Atasan', 'mr_approval_l2_role' => 'Warehouse',
            'pr_approval_l1_role' => 'Atasan', 'pr_approval_l2_role' => 'Finance',
        ])->assertSessionHasNoErrors();

        $this->post(route('inventory.transactions.issue.store'), [
            'movement_date' => '2026-12-05',
            'item_id' => $item->id,
            'warehouse_id' => $whJkt->id,
            'quantity' => 5,
        ])->assertSessionHasErrors('date');

        // PR -> Approval L1 -> L2 -> PO -> Approve PO -> GRN from PO
        $this->post(route('inventory.requests.store'), [
            'type' => 'pr',
            'request_date' => '2026-12-09',
            'warehouse_id' => $whJkt->id,
            'project_id' => $project->id,
            'items' => [['item_id' => $item->id, 'uom_id' => $drum->id, 'quantity' => 1]],
        ])->assertSessionHasNoErrors();
        $pr = InventoryRequest::where('type', 'pr')->latest('id')->firstOrFail();

        $this->actingAs($this->supervisor)->post(route('inventory.requests.decide', $pr), ['decision' => 'approve'])->assertSessionHasNoErrors();
        $this->actingAs($this->finance)->post(route('inventory.requests.decide', $pr), ['decision' => 'approve'])->assertSessionHasNoErrors();
        $this->assertSame('approved', $pr->fresh()->status);

        $this->actingAs($this->warehouse)->post(route('inventory.purchase-orders.store'), [
            'request_id' => $pr->id,
            'order_date' => '2026-12-09',
            'supplier_id' => $supplier->id,
            'warehouse_id' => $whJkt->id,
            'items' => [['item_id' => $item->id, 'uom_id' => $drum->id, 'quantity' => 1, 'unit_price' => 120000]],
        ])->assertSessionHasNoErrors();
        $po = InventoryPurchaseOrder::latest('id')->firstOrFail();
        $this->assertSame('converted', $pr->fresh()->status);

        $this->post(route('inventory.purchase-orders.approve', $po))->assertSessionHasNoErrors();
        $poLine = $po->items()->firstOrFail();
        $this->post(route('inventory.transactions.grn.po', $po), [
            'movement_date' => '2026-12-10',
            'lines' => [['po_item_id' => $poLine->id, 'receive_qty' => 1, 'location_id' => $locJkt->id]],
        ])->assertSessionHasNoErrors();
        $this->assertSame('received', $po->fresh()->status);
        $this->assertEquals(240.0, (float) $item->stocks()->where('warehouse_id', $whJkt->id)->sum('quantity'));

        // Settings & Audit trail
        $this->get(route('inventory.settings.index'))->assertOk()->assertSee('FIFO');
        $this->get(route('inventory.activity'))->assertOk();
        $this->assertTrue(ActivityLog::where('module', 'inventory')->exists());
    }

    public function test_mobile_technician_material_request_and_multilevel_approval_flow(): void
    {
        $uom = InventoryUom::where('code', 'PCS')->firstOrFail();
        $wh = InventoryWarehouse::create(['code' => 'WH-MAIN', 'name' => 'Gudang Utama']);
        $item = InventoryItem::create([
            'code' => 'ONT-01',
            'name' => 'ONT Dual Band',
            'base_uom_id' => $uom->id,
            'min_stock' => 5,
            'standard_price' => 250000,
            'avg_cost' => 250000,
        ]);

        // Seed stock in warehouse as Warehouse user
        $this->actingAs($this->warehouse)->post(route('inventory.transactions.grn.store'), [
            'movement_date' => today()->toDateString(),
            'item_id' => $item->id,
            'warehouse_id' => $wh->id,
            'quantity' => 20,
            'unit_cost' => 250000,
        ])->assertSessionHasNoErrors();
        auth()->logout();

        $project = Project::create(['code' => 'PRJ-MOB', 'name' => 'Pasang Baru Cluster A', 'client' => 'Internal', 'status' => 'active', 'starts_on' => today()->toDateString()]);

        // Technician logs in on Android mobile app
        $techToken = $this->postJson('/api/mobile/login', [
            'username' => 'karyawan.demo',
            'password' => DemoSeeder::PASSWORD,
            'device_name' => 'trivo Android',
        ])->assertOk()->json('access_token');
        $techHeaders = ['Authorization' => 'Bearer '.$techToken];

        $this->getJson('/api/mobile/me', $techHeaders)
            ->assertOk()
            ->assertJsonPath('data.sees_inventory_requests', true)
            ->assertJsonPath('data.creates_inventory_requests', true);

        $this->getJson('/api/mobile/inventory/reference', $techHeaders)
            ->assertOk()
            ->assertJsonFragment(['code' => 'ONT-01']);

        // Technician submits Material Request directly from Android app
        $mrResp = $this->postJson('/api/mobile/inventory/requests', [
            'warehouse_id' => $wh->id,
            'project_id' => $project->id,
            'notes' => 'Butuh 3 ONT untuk instalasi pelanggan',
            'items' => [['item_id' => $item->id, 'uom_id' => $uom->id, 'quantity' => 3]],
        ], $techHeaders)->assertCreated();

        $mrId = $mrResp->json('data.id');
        $mr = InventoryRequest::findOrFail($mrId);
        $this->assertSame('mobile', $mr->source);
        $this->assertSame('pending', $mr->status);
        $this->assertSame(1, $mr->current_level);

        // Technician sees it in their mobile list, cannot approve
        $this->getJson('/api/mobile/inventory/requests', $techHeaders)
            ->assertOk()
            ->assertJsonPath('data.mine.0.document_number', $mr->document_number);
        $this->postJson("/api/mobile/inventory/requests/{$mrId}/approve", ['decision' => 'approve'], $techHeaders)
            ->assertForbidden();

        // L1 Supervisor approves from Mobile API
        $supToken = $this->postJson('/api/mobile/login', [
            'username' => 'atasan.demo',
            'password' => DemoSeeder::PASSWORD,
            'device_name' => 'trivo Supervisor',
        ])->assertOk()->json('access_token');
        $supHeaders = ['Authorization' => 'Bearer '.$supToken];

        $this->postJson("/api/mobile/inventory/requests/{$mrId}/approve", ['decision' => 'approve', 'notes' => 'Acc lapangan'], $supHeaders)
            ->assertOk()
            ->assertJsonPath('data.current_level', 2)
            ->assertJsonPath('data.status', 'pending');

        // L2 Warehouse approves from Mobile API -> status becomes approved
        $whToken = $this->postJson('/api/mobile/login', [
            'username' => 'warehouse.demo',
            'password' => DemoSeeder::PASSWORD,
            'device_name' => 'trivo Warehouse',
        ])->assertOk()->json('access_token');
        $whHeaders = ['Authorization' => 'Bearer '.$whToken];

        $this->postJson("/api/mobile/inventory/requests/{$mrId}/approve", ['decision' => 'approve'], $whHeaders)
            ->assertOk()
            ->assertJsonPath('data.status', 'approved');

        // Warehouse fulfills on Web -> stock drops from 20 to 17 & MR becomes fulfilled
        $mrItem = $mr->items()->firstOrFail();
        $this->actingAs($this->warehouse)->post(route('inventory.requests.fulfill', $mr), [
            'warehouse_id' => $wh->id,
            'movement_date' => today()->toDateString(),
            'quantities' => [$mrItem->id => 3],
        ])->assertSessionHasNoErrors();

        $this->assertSame('fulfilled', $mr->fresh()->status);
        $this->assertEquals(17.0, (float) $item->stocks()->sum('quantity'));
        $this->assertTrue($this->technician->notifications()->where('data->target', 'inventory_requests')->exists());

        // Switching module off closes both web & mobile inventory endpoints
        app(Branding::class)->save(['modules_disabled' => 'inventory']);
        $this->actingAs($this->warehouse)->get(route('inventory.index'))->assertForbidden();
        $this->getJson('/api/mobile/inventory/requests', $techHeaders)->assertForbidden();
    }

    public function test_role_and_access_portal_shows_inventory_permissions_and_enforces_boundaries(): void
    {
        $super = User::where('username', 'admin.demo')->firstOrFail();
        $this->actingAs($super)->get(route('access.index', ['module' => 'inventory']))
            ->assertOk()
            ->assertSee('Inventory: master data')
            ->assertSee('Inventory: transaksi stok')
            ->assertSee('Inventory: permintaan &amp; pembelian', false)
            ->assertSee('Inventory: laporan &amp; pengaturan', false);

        // Karyawan can open requests & guide, but cannot open Master Items, GRN, or Inventory Settings
        $this->actingAs($this->technician)->get(route('inventory.requests.index'))->assertOk();
        $this->actingAs($this->technician)->get(route('inventory.guide'))->assertOk();
        $this->actingAs($this->technician)->get(route('inventory.master.items'))->assertForbidden();
        $this->actingAs($this->technician)->get(route('inventory.transactions.grn'))->assertForbidden();
        $this->actingAs($this->technician)->get(route('inventory.settings.index'))->assertForbidden();

        // Inventory module removes "Role & Akses Portal" links and removes the Overview "Alur proses" button
        $overviewResponse = $this->actingAs($super)->get(route('inventory.index'))
            ->assertOk()
            ->assertDontSee('Role &amp; Akses Portal', false)
            ->assertDontSee('Role & Akses Portal')
            ->assertSee('Arus nilai masuk &amp; keluar (6 bulan)', false)
            ->assertSee('Valuasi per kategori')
            ->assertSee('Stok &amp; nilai per gudang', false);

        $guideUrl = route('inventory.guide');
        $this->assertStringNotContainsString(
            '<a href="'.$guideUrl.'" class="btn">',
            $overviewResponse->getContent(),
        );

        $this->actingAs($super)->get(route('inventory.settings.index'))
            ->assertOk()
            ->assertDontSee('Role &amp; Akses Portal', false)
            ->assertDontSee('Role & Akses Portal');

        // Guide renders uniform HRIS/Asset layout with all 3 process tabs & auto-sort body attribute
        $this->actingAs($super)->get(route('inventory.guide'))
            ->assertOk()
            ->assertSee('data-module="inventory"', false)
            ->assertSee('Permintaan teknisi')
            ->assertSee('Pengadaan &amp; GRN', false)
            ->assertSee('Alur Permintaan Barang Teknisi');

        // WorkSite sync creates and adjusts Inventory warehouses from HRIS WorkSites
        $site = WorkSite::where('code', 'HI')->firstOrFail();
        $this->actingAs($this->warehouse)->post(route('inventory.master.warehouses.sync-work-sites'), [
            'work_site_ids' => [$site->id],
        ])->assertSessionHasNoErrors();

        $syncedWh = InventoryWarehouse::where('work_site_id', $site->id)->firstOrFail();
        $this->assertSame('WH-HI', $syncedWh->code);

        $this->put(route('inventory.master.warehouses.update', $syncedWh), [
            'work_site_id' => $site->id,
            'name' => 'Gudang Harapan Indah Disesuaikan',
            'is_active' => true,
        ])->assertSessionHasNoErrors();
        $this->assertSame('Gudang Harapan Indah Disesuaikan', $syncedWh->fresh()->name);
    }

    public function test_inventory_demo_seeder_populates_realistic_data_and_is_idempotent(): void
    {
        $this->seed(InventoryDemoSeeder::class);

        $firstItems = InventoryItem::count();
        $firstMovements = InventoryMovement::count();

        // Re-running must be idempotent without duplicating items or movements
        $this->seed(InventoryDemoSeeder::class);

        $this->assertSame($firstItems, InventoryItem::count());
        $this->assertSame($firstMovements, InventoryMovement::count());
        $this->assertGreaterThanOrEqual(10, $firstItems);
        $this->assertGreaterThanOrEqual(3, InventoryWarehouse::count());
        $this->assertGreaterThanOrEqual(15, $firstMovements);
        $this->assertTrue(InventoryRequest::where('source', 'mobile')->exists());

        $overview = app(InventoryReportService::class)->overview();
        $this->assertGreaterThanOrEqual(3, $overview['low_stock_count']);
        $this->assertGreaterThanOrEqual(2, $overview['slow_moving_count']);
        $this->assertGreaterThan(0, $overview['valuation_total']);

        $super = User::where('username', 'admin.demo')->firstOrFail();
        $this->actingAs($super);

        $this->get(route('inventory.index'))->assertOk()->assertSee('Gudang Utama Harapan Indah');
        $this->get(route('inventory.reports.current-stock'))->assertOk()->assertSee('FBR-DC-1C');
        $this->get(route('inventory.reports.stock-card'))->assertOk()->assertSee('FBR-DC-1C');
        $this->get(route('inventory.reports.reorder-alerts'))->assertOk()->assertSee('DEV-ONT-ZTE');
        $this->get(route('inventory.reports.mutations'))->assertOk()->assertSee('FBR-DC-1C');
        $this->get(route('inventory.reports.valuation'))->assertOk()->assertSee('FBR-DC-1C');
        $this->get(route('inventory.reports.usage'))->assertOk();
        $this->get(route('inventory.reports.aging'))->assertOk()->assertSee('FBR-ROS-2P');
    }
}
