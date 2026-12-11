<?php

namespace Database\Seeders;

use App\Models\Employee;
use App\Models\InventoryCategory;
use App\Models\InventoryItem;
use App\Models\InventoryLocation;
use App\Models\InventorySupplier;
use App\Models\InventoryUom;
use App\Models\InventoryUomConversion;
use App\Models\InventoryWarehouse;
use App\Models\Project;
use App\Models\ProjectClient;
use App\Models\User;
use App\Models\WorkSite;
use App\Services\InventorySettingsService;
use App\Services\InventoryStockService;
use App\Services\InventoryWorkflowService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;

/**
 * Realistic, idempotent dummy dataset for the Inventory module:
 * categories, sub-categories, UoM conversions, warehouses/racks/bins, suppliers,
 * 10 FTTH items, multi-month GRNs, issues to projects/technicians, transfers,
 * returns, adjustments, stock opname, POs, and Web/Mobile MR & PR approvals.
 */
class InventoryDemoSeeder extends Seeder
{
    public function run(
        InventoryStockService $stock,
        InventoryWorkflowService $workflow,
        InventorySettingsService $settings,
    ): void {
        if (InventoryItem::where('code', 'FBR-DC-1C')->exists()) {
            $this->command?->info('Data dummy Inventory sudah tersedia.');

            return;
        }

        $today = CarbonImmutable::today();
        $daysAgo = fn (int $days): string => $today->subDays($days)->toDateString();

        $superAdmin = User::role('Super Admin')->orderBy('id')->first();
        $warehouseUser = User::role('Warehouse')->orderBy('id')->first() ?? $superAdmin ?? User::orderBy('id')->firstOrFail();
        $supervisorUser = User::role('Atasan')->orderBy('id')->first() ?? $superAdmin ?? $warehouseUser;
        $financeUser = User::role('Finance')->orderBy('id')->first() ?? $superAdmin ?? $warehouseUser;
        $techUser = User::whereHas('employee')
            ->whereDoesntHave('roles', fn ($q) => $q->whereIn('name', ['Super Admin', 'Warehouse', 'Finance']))
            ->orderBy('id')
            ->first()
            ?? User::whereHas('employee')->orderBy('id')->first()
            ?? $warehouseUser;

        // If the approval roles can't decide due to custom permissions on a live DB, fallback to Super Admin.
        $l1Approver = $supervisorUser->can('inventory.requests.approve') ? $supervisorUser : ($superAdmin ?? $supervisorUser);
        $l2MrApprover = $warehouseUser->can('inventory.requests.approve') ? $warehouseUser : ($superAdmin ?? $warehouseUser);

        $employees = Employee::where('employment_status', 'active')->orderBy('id')->limit(3)->get();
        $techEmployee1 = $techUser->employee ?? $employees->first();
        $techEmployee2 = $employees->firstWhere('id', '!=', $techEmployee1?->id) ?? $techEmployee1;

        [$project1, $project2] = $this->resolveProjects($today);

        // Temporarily ensure historical dummy dates are not blocked by a future period lock.
        $previousLock = $settings->get('period_lock_date');
        if ($previousLock) {
            $settings->set('period_lock_date', '');
        }

        try {
            // 1. UoMs & Global Conversions
            $pcs = InventoryUom::firstOrCreate(['code' => 'PCS'], ['name' => 'Pieces', 'is_active' => true]);
            $unit = InventoryUom::firstOrCreate(['code' => 'UNIT'], ['name' => 'Unit', 'is_active' => true]);
            $box = InventoryUom::firstOrCreate(['code' => 'BOX'], ['name' => 'Box', 'is_active' => true]);
            $roll = InventoryUom::firstOrCreate(['code' => 'ROLL'], ['name' => 'Roll', 'is_active' => true]);
            $mtr = InventoryUom::firstOrCreate(['code' => 'MTR'], ['name' => 'Meter', 'is_active' => true]);
            $pack = InventoryUom::firstOrCreate(['code' => 'PACK'], ['name' => 'Pack', 'is_active' => true]);
            $drum = InventoryUom::firstOrCreate(['code' => 'DRUM'], ['name' => 'Drum', 'is_active' => true]);

            InventoryUomConversion::firstOrCreate(['item_id' => null, 'from_uom_id' => $roll->id, 'to_uom_id' => $mtr->id], ['factor' => 1000, 'is_active' => true]);
            InventoryUomConversion::firstOrCreate(['item_id' => null, 'from_uom_id' => $pack->id, 'to_uom_id' => $pcs->id], ['factor' => 10, 'is_active' => true]);
            InventoryUomConversion::firstOrCreate(['item_id' => null, 'from_uom_id' => $box->id, 'to_uom_id' => $pcs->id], ['factor' => 24, 'is_active' => true]);

            // 2. Categories & Sub-categories
            $catFiber = InventoryCategory::firstOrCreate(['code' => 'FBR'], ['name' => 'Fiber Optic', 'is_active' => true]);
            $subKabel = InventoryCategory::firstOrCreate(['code' => 'FBR-KBL'], ['parent_id' => $catFiber->id, 'name' => 'Kabel Fiber', 'is_active' => true]);
            $subPasif = InventoryCategory::firstOrCreate(['code' => 'FBR-PSF'], ['parent_id' => $catFiber->id, 'name' => 'Aksesoris Pasif Optik', 'is_active' => true]);

            $catDevice = InventoryCategory::firstOrCreate(['code' => 'DEV'], ['name' => 'Perangkat Aktif', 'is_active' => true]);
            $subOnt = InventoryCategory::firstOrCreate(['code' => 'DEV-ONT'], ['parent_id' => $catDevice->id, 'name' => 'ONT & Router', 'is_active' => true]);

            $catInstall = InventoryCategory::firstOrCreate(['code' => 'ACC'], ['name' => 'Material Instalasi', 'is_active' => true]);
            $subClamp = InventoryCategory::firstOrCreate(['code' => 'ACC-CLM'], ['parent_id' => $catInstall->id, 'name' => 'Klem & Pengikat', 'is_active' => true]);

            $catTools = InventoryCategory::firstOrCreate(['code' => 'TLS'], ['name' => 'Consumable & Tools', 'is_active' => true]);
            $subSplicing = InventoryCategory::firstOrCreate(['code' => 'TLS-SPL'], ['parent_id' => $catTools->id, 'name' => 'Consumable Splicing', 'is_active' => true]);

            // 3. Warehouses (linked to HRIS WorkSites when present) & Locations
            $sitesByCode = WorkSite::whereIn('code', ['HI', 'PKY', 'TGR'])->pluck('id', 'code');
            $whPusat = InventoryWarehouse::firstOrCreate(['code' => 'WH-PUSAT'], ['work_site_id' => $sitesByCode['HI'] ?? null, 'name' => 'Gudang Utama Harapan Indah', 'address' => 'Bekasi Barat', 'pic_employee_id' => $warehouseUser->employee?->id, 'is_active' => true]);
            $whPky = InventoryWarehouse::firstOrCreate(['code' => 'WH-PKY'], ['work_site_id' => $sitesByCode['PKY'] ?? null, 'name' => 'Gudang Cabang Pekayon', 'address' => 'Bekasi Selatan', 'is_active' => true]);
            $whTgr = InventoryWarehouse::firstOrCreate(['code' => 'WH-TGR'], ['work_site_id' => $sitesByCode['TGR'] ?? null, 'name' => 'Gudang Cabang Tangerang', 'address' => 'Kota Tangerang', 'is_active' => true]);

            $locKabel = InventoryLocation::firstOrCreate(['warehouse_id' => $whPusat->id, 'code' => 'R1-B1'], ['rack' => 'R1', 'bin' => 'B1', 'name' => 'Rak Kabel Fiber', 'is_active' => true]);
            $locDevice = InventoryLocation::firstOrCreate(['warehouse_id' => $whPusat->id, 'code' => 'R1-B2'], ['rack' => 'R1', 'bin' => 'B2', 'name' => 'Rak Perangkat Aktif', 'is_active' => true]);
            $locAcc = InventoryLocation::firstOrCreate(['warehouse_id' => $whPusat->id, 'code' => 'R2-B1'], ['rack' => 'R2', 'bin' => 'B1', 'name' => 'Rak Aksesoris & Consumable', 'is_active' => true]);
            $locPky = InventoryLocation::firstOrCreate(['warehouse_id' => $whPky->id, 'code' => 'PKY-R1'], ['rack' => 'R1', 'bin' => 'A1', 'name' => 'Rak Utama Pekayon', 'is_active' => true]);
            $locTgr = InventoryLocation::firstOrCreate(['warehouse_id' => $whTgr->id, 'code' => 'TGR-R1'], ['rack' => 'R1', 'bin' => 'T1', 'name' => 'Rak Utama Tangerang', 'is_active' => true]);

            // 4. Suppliers
            $supFiber = InventorySupplier::firstOrCreate(['code' => 'SUP-FBR'], ['name' => 'PT Fiberindo Nusantara', 'contact_name' => 'Budi Santoso', 'phone' => '021-8890-1122', 'payment_terms' => 'NET 30', 'is_active' => true]);
            $supOnt = InventorySupplier::firstOrCreate(['code' => 'SUP-ONT'], ['name' => 'PT Global Telkom Device', 'contact_name' => 'Dian Pratiwi', 'phone' => '021-5512-3344', 'payment_terms' => 'NET 14', 'is_active' => true]);
            $supAcc = InventorySupplier::firstOrCreate(['code' => 'SUP-ACC'], ['name' => 'CV Mitra Instalasi Mandiri', 'contact_name' => 'Hendra Wijaya', 'phone' => '021-7766-9900', 'payment_terms' => 'COD', 'is_active' => true]);

            // 5. 10 Items + Item-specific Conversions
            $dropcore = InventoryItem::create(['code' => 'FBR-DC-1C', 'name' => 'Kabel Dropcore 1 Core 3 Seling', 'category_id' => $catFiber->id, 'sub_category_id' => $subKabel->id, 'base_uom_id' => $mtr->id, 'default_supplier_id' => $supFiber->id, 'min_stock' => 1500, 'standard_price' => 1250, 'avg_cost' => 1250]);
            $adss = InventoryItem::create(['code' => 'FBR-ADSS-24C', 'name' => 'Kabel ADSS 24 Core Span 100m', 'category_id' => $catFiber->id, 'sub_category_id' => $subKabel->id, 'base_uom_id' => $mtr->id, 'default_supplier_id' => $supFiber->id, 'min_stock' => 1000, 'standard_price' => 8500, 'avg_cost' => 8500]);
            $ont = InventoryItem::create(['code' => 'DEV-ONT-ZTE', 'name' => 'ONT Dual Band ZTE F670L', 'category_id' => $catDevice->id, 'sub_category_id' => $subOnt->id, 'base_uom_id' => $unit->id, 'default_supplier_id' => $supOnt->id, 'min_stock' => 25, 'standard_price' => 265000, 'avg_cost' => 265000]);
            $odp = InventoryItem::create(['code' => 'FBR-ODP-8P', 'name' => 'ODP Wall Mounted 8 Port + Adapter', 'category_id' => $catFiber->id, 'sub_category_id' => $subPasif->id, 'base_uom_id' => $unit->id, 'default_supplier_id' => $supFiber->id, 'min_stock' => 15, 'standard_price' => 185000, 'avg_cost' => 185000]);
            $splitter = InventoryItem::create(['code' => 'FBR-SPL-18', 'name' => 'Passive Splitter PLC 1:8 SC/UPC', 'category_id' => $catFiber->id, 'sub_category_id' => $subPasif->id, 'base_uom_id' => $pcs->id, 'default_supplier_id' => $supFiber->id, 'min_stock' => 30, 'standard_price' => 58000, 'avg_cost' => 58000]);
            $patchcord = InventoryItem::create(['code' => 'FBR-PC-SC', 'name' => 'Patchcord Fiber SC/UPC-SC/UPC 3m', 'category_id' => $catFiber->id, 'sub_category_id' => $subPasif->id, 'base_uom_id' => $pcs->id, 'default_supplier_id' => $supFiber->id, 'min_stock' => 50, 'standard_price' => 14500, 'avg_cost' => 14500]);
            $sclamp = InventoryItem::create(['code' => 'ACC-SCLAMP', 'name' => 'S-Clamp / Suspension Clamp Dropcore', 'category_id' => $catInstall->id, 'sub_category_id' => $subClamp->id, 'base_uom_id' => $pcs->id, 'default_supplier_id' => $supAcc->id, 'min_stock' => 120, 'standard_price' => 3200, 'avg_cost' => 3200]);
            $sleeve = InventoryItem::create(['code' => 'TLS-SLV-60', 'name' => 'Protection Sleeve 60mm', 'category_id' => $catTools->id, 'sub_category_id' => $subSplicing->id, 'base_uom_id' => $pcs->id, 'default_supplier_id' => $supAcc->id, 'min_stock' => 200, 'standard_price' => 750, 'avg_cost' => 750]);
            $roset = InventoryItem::create(['code' => 'FBR-ROS-2P', 'name' => 'Roset Optik 2 Port Indoor', 'category_id' => $catFiber->id, 'sub_category_id' => $subPasif->id, 'base_uom_id' => $pcs->id, 'default_supplier_id' => $supAcc->id, 'min_stock' => 40, 'standard_price' => 11500, 'avg_cost' => 11500]);
            $ties = InventoryItem::create(['code' => 'ACC-TIES-30', 'name' => 'Cable Ties Outdoor UV 30cm', 'category_id' => $catInstall->id, 'sub_category_id' => $subClamp->id, 'base_uom_id' => $pack->id, 'default_supplier_id' => $supAcc->id, 'min_stock' => 20, 'standard_price' => 28000, 'avg_cost' => 28000]);

            InventoryUomConversion::firstOrCreate(['item_id' => $adss->id, 'from_uom_id' => $drum->id, 'to_uom_id' => $mtr->id], ['factor' => 2000, 'is_active' => true]);
            InventoryUomConversion::firstOrCreate(['item_id' => $ont->id, 'from_uom_id' => $box->id, 'to_uom_id' => $unit->id], ['factor' => 10, 'is_active' => true]);

            // 6. Multi-month GRNs & PO 1 (Received)
            $stock->recordIn(['item_id' => $dropcore->id, 'warehouse_id' => $whPusat->id, 'location_id' => $locKabel->id, 'uom_id' => $roll->id, 'quantity' => 4, 'unit_cost' => 1150000, 'date' => $daysAgo(115), 'supplier_id' => $supFiber->id, 'notes' => 'Stok awal dropcore batch Q3'], $warehouseUser);
            $stock->recordIn(['item_id' => $roset->id, 'warehouse_id' => $whPusat->id, 'location_id' => $locAcc->id, 'uom_id' => $pcs->id, 'quantity' => 80, 'unit_cost' => 11000, 'date' => $daysAgo(105), 'supplier_id' => $supAcc->id, 'notes' => 'Stok roset optik indoor'], $warehouseUser);
            $stock->recordIn(['item_id' => $adss->id, 'warehouse_id' => $whPusat->id, 'location_id' => $locKabel->id, 'uom_id' => $drum->id, 'quantity' => 2, 'unit_cost' => 16400000, 'date' => $daysAgo(80), 'supplier_id' => $supFiber->id, 'notes' => 'Pengadaan kabel ADSS backbone'], $warehouseUser);
            $stock->recordIn(['item_id' => $ties->id, 'warehouse_id' => $whTgr->id, 'location_id' => $locTgr->id, 'uom_id' => $pack->id, 'quantity' => 35, 'unit_cost' => 27500, 'date' => $daysAgo(72), 'supplier_id' => $supAcc->id, 'notes' => 'Stok cable ties Tangerang'], $warehouseUser);
            $stock->recordIn(['item_id' => $sleeve->id, 'warehouse_id' => $whPusat->id, 'location_id' => $locAcc->id, 'uom_id' => $pcs->id, 'quantity' => 300, 'unit_cost' => 720, 'date' => $daysAgo(65), 'supplier_id' => $supAcc->id, 'notes' => 'Stok sleeve splicing'], $warehouseUser);

            // PO #1: ONT + Splitter -> Approved -> Received via GRN PO (-55d)
            $po1 = $workflow->createPurchaseOrder([
                'order_date' => $daysAgo(58),
                'expected_date' => $daysAgo(54),
                'supplier_id' => $supOnt->id,
                'warehouse_id' => $whPusat->id,
                'project_id' => $project1->id,
                'notes' => 'Pengadaan ONT dan Splitter cluster FTTH',
                'items' => [
                    ['item_id' => $ont->id, 'uom_id' => $box->id, 'quantity' => 4, 'unit_price' => 2550000],
                    ['item_id' => $splitter->id, 'uom_id' => $pcs->id, 'quantity' => 40, 'unit_price' => 56000],
                ],
            ], $warehouseUser);
            $workflow->approvePurchaseOrder($po1, $financeUser);
            $po1->load('items');
            $stock->receiveFromPo($po1, [
                ['po_item_id' => $po1->items[0]->id, 'receive_qty' => 4, 'location_id' => $locDevice->id],
                ['po_item_id' => $po1->items[1]->id, 'receive_qty' => 40, 'location_id' => $locAcc->id],
            ], ['date' => $daysAgo(55), 'notes' => 'Penerimaan penuh '.$po1->document_number], $warehouseUser);

            $stock->recordIn(['item_id' => $odp->id, 'warehouse_id' => $whPusat->id, 'location_id' => $locDevice->id, 'uom_id' => $unit->id, 'quantity' => 30, 'unit_cost' => 180000, 'date' => $daysAgo(50), 'supplier_id' => $supFiber->id, 'notes' => 'Penerimaan ODP batch 1'], $warehouseUser);
            $stock->recordIn(['item_id' => $dropcore->id, 'warehouse_id' => $whPusat->id, 'location_id' => $locKabel->id, 'uom_id' => $roll->id, 'quantity' => 2, 'unit_cost' => 1300000, 'date' => $daysAgo(42), 'supplier_id' => $supFiber->id, 'notes' => 'Restock dropcore harga terbaru'], $warehouseUser);
            $stock->recordIn(['item_id' => $sclamp->id, 'warehouse_id' => $whPusat->id, 'location_id' => $locAcc->id, 'uom_id' => $box->id, 'quantity' => 10, 'unit_cost' => 74400, 'date' => $daysAgo(28), 'supplier_id' => $supAcc->id, 'notes' => 'Stok S-Clamp instalasi'], $warehouseUser);
            $stock->recordIn(['item_id' => $patchcord->id, 'warehouse_id' => $whPusat->id, 'location_id' => $locAcc->id, 'uom_id' => $pack->id, 'quantity' => 5, 'unit_cost' => 140000, 'date' => $daysAgo(25), 'supplier_id' => $supFiber->id, 'notes' => 'Patchcord SC/UPC Pusat'], $warehouseUser);
            $stock->recordIn(['item_id' => $adss->id, 'warehouse_id' => $whPusat->id, 'location_id' => $locKabel->id, 'uom_id' => $drum->id, 'quantity' => 1, 'unit_cost' => 17600000, 'date' => $daysAgo(18), 'supplier_id' => $supFiber->id, 'notes' => 'Restock ADSS 24 Core'], $warehouseUser);
            $stock->recordIn(['item_id' => $odp->id, 'warehouse_id' => $whPusat->id, 'location_id' => $locDevice->id, 'uom_id' => $unit->id, 'quantity' => 20, 'unit_cost' => 192000, 'date' => $daysAgo(15), 'supplier_id' => $supFiber->id, 'notes' => 'Penerimaan ODP batch 2'], $warehouseUser);
            $stock->recordIn(['item_id' => $patchcord->id, 'warehouse_id' => $whTgr->id, 'location_id' => $locTgr->id, 'uom_id' => $pack->id, 'quantity' => 5, 'unit_cost' => 150000, 'date' => $daysAgo(5), 'supplier_id' => $supFiber->id, 'notes' => 'Pengiriman langsung ke Tangerang'], $warehouseUser);

            // 7. Issues to Projects & Technicians, Transfers, Returns, Adjustment & Opname
            $stock->recordOut(['item_id' => $dropcore->id, 'warehouse_id' => $whPusat->id, 'location_id' => $locKabel->id, 'uom_id' => $mtr->id, 'quantity' => 1500, 'date' => $daysAgo(35), 'project_id' => $project1->id, 'employee_id' => $techEmployee1?->id, 'project_client_id' => $project1->project_client_id, 'notes' => 'Penarikan kabel cluster tahap 1'], $warehouseUser);
            $stock->recordOut(['item_id' => $ont->id, 'warehouse_id' => $whPusat->id, 'location_id' => $locDevice->id, 'uom_id' => $unit->id, 'quantity' => 14, 'date' => $daysAgo(22), 'project_id' => $project1->id, 'employee_id' => $techEmployee1?->id, 'project_client_id' => $project1->project_client_id, 'notes' => 'Aktivasi pelanggan baru Blok A'], $warehouseUser);
            $stock->recordOut(['item_id' => $sleeve->id, 'warehouse_id' => $whPusat->id, 'location_id' => $locAcc->id, 'uom_id' => $pcs->id, 'quantity' => 160, 'date' => $daysAgo(20), 'project_id' => $project2->id, 'employee_id' => $techEmployee2?->id, 'project_client_id' => $project2->project_client_id, 'notes' => 'Jointing & splicing backbone'], $warehouseUser);
            $stock->recordOut(['item_id' => $splitter->id, 'warehouse_id' => $whPusat->id, 'location_id' => $locAcc->id, 'uom_id' => $pcs->id, 'quantity' => 20, 'date' => $daysAgo(19), 'project_id' => $project1->id, 'employee_id' => $techEmployee1?->id, 'project_client_id' => $project1->project_client_id, 'notes' => 'Pemasangan ODP cluster'], $warehouseUser);

            // Transfers across branch warehouses
            $stock->transfer(['item_id' => $dropcore->id, 'from_warehouse_id' => $whPusat->id, 'from_location_id' => $locKabel->id, 'to_warehouse_id' => $whPky->id, 'to_location_id' => $locPky->id, 'uom_id' => $roll->id, 'quantity' => 1, 'date' => $daysAgo(14), 'notes' => 'Distribusi stok ke Gudang Pekayon'], $warehouseUser);
            $stock->transfer(['item_id' => $sclamp->id, 'from_warehouse_id' => $whPusat->id, 'from_location_id' => $locAcc->id, 'to_warehouse_id' => $whPky->id, 'to_location_id' => $locPky->id, 'uom_id' => $box->id, 'quantity' => 3, 'date' => $daysAgo(11), 'notes' => 'Distribusi S-Clamp Pekayon'], $warehouseUser);
            $stock->transfer(['item_id' => $ont->id, 'from_warehouse_id' => $whPusat->id, 'from_location_id' => $locDevice->id, 'to_warehouse_id' => $whPky->id, 'to_location_id' => $locPky->id, 'uom_id' => $unit->id, 'quantity' => 6, 'date' => $daysAgo(8), 'notes' => 'Buffer ONT tim Pekayon'], $warehouseUser);
            $stock->transfer(['item_id' => $odp->id, 'from_warehouse_id' => $whPusat->id, 'from_location_id' => $locDevice->id, 'to_warehouse_id' => $whPky->id, 'to_location_id' => $locPky->id, 'uom_id' => $unit->id, 'quantity' => 8, 'date' => $daysAgo(7), 'notes' => 'Distribusi ODP Pekayon'], $warehouseUser);
            $stock->transfer(['item_id' => $adss->id, 'from_warehouse_id' => $whPusat->id, 'from_location_id' => $locKabel->id, 'to_warehouse_id' => $whTgr->id, 'to_location_id' => $locTgr->id, 'uom_id' => $mtr->id, 'quantity' => 1000, 'date' => $daysAgo(4), 'notes' => 'Pengiriman kabel ADSS Tangerang'], $warehouseUser);

            // Returns, Additional Issues & Adjustments
            $stock->returnFromField(['item_id' => $splitter->id, 'warehouse_id' => $whPusat->id, 'location_id' => $locAcc->id, 'uom_id' => $pcs->id, 'quantity' => 2, 'date' => $daysAgo(12), 'project_id' => $project1->id, 'employee_id' => $techEmployee1?->id, 'notes' => 'Sisa splitter tidak terpakai di lapangan'], $warehouseUser);
            $stock->recordOut(['item_id' => $adss->id, 'warehouse_id' => $whPusat->id, 'location_id' => $locKabel->id, 'uom_id' => $mtr->id, 'quantity' => 1200, 'date' => $daysAgo(10), 'project_id' => $project1->id, 'employee_id' => $techEmployee1?->id, 'project_client_id' => $project1->project_client_id, 'notes' => 'Stringing kabel feeder ADSS'], $warehouseUser);
            $stock->recordOut(['item_id' => $odp->id, 'warehouse_id' => $whPusat->id, 'location_id' => $locDevice->id, 'uom_id' => $unit->id, 'quantity' => 12, 'date' => $daysAgo(9), 'project_id' => $project2->id, 'employee_id' => $techEmployee2?->id, 'project_client_id' => $project2->project_client_id, 'notes' => 'Instalasi ODP ekspansi'], $warehouseUser);
            $stock->recordOut(['item_id' => $dropcore->id, 'warehouse_id' => $whPusat->id, 'location_id' => $locKabel->id, 'uom_id' => $mtr->id, 'quantity' => 800, 'date' => $daysAgo(6), 'project_id' => $project2->id, 'employee_id' => $techEmployee2?->id, 'project_client_id' => $project2->project_client_id, 'notes' => 'Sambungan rumah baru'], $warehouseUser);
            $stock->returnToSupplier(['item_id' => $ont->id, 'warehouse_id' => $whPusat->id, 'location_id' => $locDevice->id, 'uom_id' => $unit->id, 'quantity' => 2, 'date' => $daysAgo(5), 'supplier_id' => $supOnt->id, 'notes' => 'Retur RMA ONT port WAN mati'], $warehouseUser);
            $stock->recordOut(['item_id' => $patchcord->id, 'warehouse_id' => $whPusat->id, 'location_id' => $locAcc->id, 'uom_id' => $pcs->id, 'quantity' => 20, 'date' => $daysAgo(3), 'project_id' => $project1->id, 'employee_id' => $techEmployee1?->id, 'project_client_id' => $project1->project_client_id, 'notes' => 'Patchcord OLT & pelanggan'], $warehouseUser);
            $stock->adjust(['item_id' => $splitter->id, 'warehouse_id' => $whPusat->id, 'location_id' => $locAcc->id, 'uom_id' => $pcs->id, 'direction' => 'out', 'quantity' => 2, 'date' => $daysAgo(2), 'notes' => 'Koreksi fisik splitter redaman tinggi'], $warehouseUser);

            // Stock Opname on Gudang Pekayon (posted)
            $opname = $stock->createOpname($whPky->id, $daysAgo(4), 'Stock opname bulanan Gudang Cabang Pekayon', $warehouseUser);
            $opname->load('items');
            $opnameCounts = [];
            foreach ($opname->items as $opItem) {
                $physical = (float) $opItem->system_qty;
                if ($opItem->item_id === $sclamp->id && $physical >= 2) {
                    $physical -= 2;
                }
                $opnameCounts[$opItem->id] = [
                    'physical_qty' => $physical,
                    'notes' => $opItem->item_id === $sclamp->id ? 'Selisih 2 pcs terpakai darurat' : 'Sesuai sistem',
                ];
            }
            $stock->postOpname($opname, $opnameCounts, $warehouseUser);

            // 8. Open PO #2 (Approved, ready for partial/full GRN)
            $po2 = $workflow->createPurchaseOrder([
                'order_date' => $daysAgo(3),
                'expected_date' => $today->addDays(4)->toDateString(),
                'supplier_id' => $supOnt->id,
                'warehouse_id' => $whPusat->id,
                'project_id' => $project1->id,
                'notes' => 'Restock ONT & Splitter di bawah stok minimum',
                'items' => [
                    ['item_id' => $ont->id, 'uom_id' => $box->id, 'quantity' => 3, 'unit_price' => 2600000],
                    ['item_id' => $splitter->id, 'uom_id' => $pcs->id, 'quantity' => 50, 'unit_price' => 57500],
                ],
            ], $warehouseUser);
            $workflow->approvePurchaseOrder($po2, $financeUser);

            // 9. Material Requests (Web & Mobile) & Purchase Request
            // A) Web MR -> Approved L1 & L2 -> Fulfilled (issues 6 ONT from Pusat, leaving ONT below min_stock!)
            $mrWeb = $workflow->createRequest('mr', [
                'request_date' => $daysAgo(6),
                'needed_date' => $daysAgo(4),
                'warehouse_id' => $whPusat->id,
                'project_id' => $project2->id,
                'employee_id' => $techEmployee2?->id,
                'notes' => 'Permintaan ONT untuk aktivasi blok C',
                'items' => [
                    ['item_id' => $ont->id, 'uom_id' => $unit->id, 'quantity' => 6],
                ],
            ], $techUser, 'web');
            $workflow->decideApproval($mrWeb, 'approve', $l1Approver, 'Disetujui atasan lapangan');
            $workflow->decideApproval($mrWeb->fresh(), 'approve', $l2MrApprover, 'Stok disiapkan gudang');
            $workflow->fulfillMaterialRequest($mrWeb->fresh(), $whPusat->id, [], $locDevice->id, $daysAgo(4), 'Diserahkan ke teknisi di gudang pusat', $warehouseUser);

            // B) Mobile MR -> Approved L1 & L2 -> Ready for Warehouse Issue
            $mrMobileReady = $workflow->createRequest('mr', [
                'request_date' => $daysAgo(2),
                'needed_date' => $today->toDateString(),
                'warehouse_id' => $whPusat->id,
                'project_id' => $project1->id,
                'employee_id' => $techEmployee1?->id,
                'notes' => 'Permintaan via aplikasi trivo untuk pasang baru hari ini',
                'items' => [
                    ['item_id' => $dropcore->id, 'uom_id' => $mtr->id, 'quantity' => 250],
                    ['item_id' => $patchcord->id, 'uom_id' => $pcs->id, 'quantity' => 6],
                ],
            ], $techUser, 'mobile');
            $workflow->decideApproval($mrMobileReady, 'approve', $l1Approver, 'Acc mobile L1');
            $workflow->decideApproval($mrMobileReady->fresh(), 'approve', $l2MrApprover, 'Silakan ambil di loket gudang');

            // C) Mobile MR -> Pending L1 (for reviewer queue & mobile badge)
            $workflow->createRequest('mr', [
                'request_date' => $today->toDateString(),
                'needed_date' => $today->addDays(1)->toDateString(),
                'warehouse_id' => $whPky->id,
                'project_id' => $project1->id,
                'employee_id' => $techEmployee1?->id,
                'notes' => 'Butuh S-Clamp & Patchcord untuk perbaikan ODP Blok D (dari mobile app)',
                'items' => [
                    ['item_id' => $sclamp->id, 'uom_id' => $pcs->id, 'quantity' => 24],
                    ['item_id' => $patchcord->id, 'uom_id' => $pcs->id, 'quantity' => 4],
                ],
            ], $techUser, 'mobile');

            // D) Web PR -> Pending L2 (L1 approved, waiting Finance)
            $prPending = $workflow->createRequest('pr', [
                'request_date' => $daysAgo(1),
                'needed_date' => $today->addDays(5)->toDateString(),
                'warehouse_id' => $whPusat->id,
                'project_id' => $project1->id,
                'notes' => 'Pengisian ulang Protection Sleeve & ONT yang mendekati stok kritis',
                'items' => [
                    ['item_id' => $sleeve->id, 'uom_id' => $pcs->id, 'quantity' => 500, 'estimated_price' => 750],
                    ['item_id' => $ont->id, 'uom_id' => $unit->id, 'quantity' => 20, 'estimated_price' => 265000],
                ],
            ], $warehouseUser, 'web');
            $workflow->decideApproval($prPending, 'approve', $l1Approver, 'Setuju pengajuan pembelian');
        } finally {
            if ($previousLock) {
                $settings->set('period_lock_date', $previousLock);
            }
        }

        $this->command?->info('Data dummy Inventory berhasil dibuat (10 SKU, 3 gudang, mutasi 4 bulan, opname, PO, dan MR web/mobile).');
    }

    /** @return array{0: Project, 1: Project} */
    private function resolveProjects(CarbonImmutable $today): array
    {
        $projects = Project::orderBy('id')->limit(2)->get();
        if ($projects->count() >= 2) {
            return [$projects[0], $projects[1]];
        }

        $client = ProjectClient::firstOrCreate(
            ['code' => 'CLI-INV'],
            ['name' => 'PT Akses Fiber Nusantara']
        );

        $first = $projects->first() ?? Project::create([
            'code' => 'PRJ-INV-01',
            'name' => 'Rollout FTTH Harapan Indah',
            'client' => $client->name,
            'project_client_id' => $client->id,
            'status' => 'active',
            'starts_on' => $today->subMonths(3)->toDateString(),
        ]);

        $second = Project::create([
            'code' => 'PRJ-INV-02',
            'name' => 'Ekspansi ODP Pekayon & Bekasi',
            'client' => $client->name,
            'project_client_id' => $client->id,
            'status' => 'active',
            'starts_on' => $today->subMonths(2)->toDateString(),
        ]);

        return [$first, $second];
    }
}
