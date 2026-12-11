<?php

namespace App\Http\Controllers;

use App\Models\Employee;
use App\Models\InventoryCategory;
use App\Models\InventoryItem;
use App\Models\InventoryLocation;
use App\Models\InventorySupplier;
use App\Models\InventoryUom;
use App\Models\InventoryUomConversion;
use App\Models\InventoryWarehouse;
use App\Models\WorkSite;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class InventoryMasterController extends Controller
{
    public function items(Request $request): View
    {
        $search = trim((string) $request->query('q'));
        $categoryId = $request->filled('category_id') ? (int) $request->query('category_id') : null;

        $items = InventoryItem::with(['category', 'subCategory', 'baseUom', 'defaultSupplier'])
            ->withSum('stocks as total_stock', 'quantity')
            ->when($search !== '', fn ($q) => $q->where(fn ($iq) => $iq->where('code', 'like', "%{$search}%")->orWhere('barcode', 'like', "%{$search}%")->orWhere('name', 'like', "%{$search}%")))
            ->when($categoryId !== null, fn ($q) => $q->where('category_id', $categoryId))
            ->orderBy('code')
            ->paginate(20)
            ->withQueryString();

        return view('inventory::master.items', [
            'items' => $items,
            'categories' => InventoryCategory::with('children')->whereNull('parent_id')->where('is_active', true)->orderBy('name')->get(),
            'subCategories' => InventoryCategory::whereNotNull('parent_id')->where('is_active', true)->orderBy('name')->get(),
            'uoms' => InventoryUom::where('is_active', true)->orderBy('code')->get(),
            'suppliers' => InventorySupplier::where('is_active', true)->orderBy('name')->get(),
            'search' => $search,
            'categoryId' => $categoryId,
        ]);
    }

    public function storeItem(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:40', Rule::unique('inventory_items', 'code')],
            'barcode' => ['nullable', 'string', 'max:80', Rule::unique('inventory_items', 'barcode')],
            'name' => ['required', 'string', 'max:160'],
            'category_id' => ['nullable', 'exists:inventory_categories,id'],
            'sub_category_id' => ['nullable', 'exists:inventory_categories,id'],
            'base_uom_id' => ['required', 'exists:inventory_uoms,id'],
            'default_supplier_id' => ['nullable', 'exists:inventory_suppliers,id'],
            'min_stock' => ['required', 'numeric', 'min:0'],
            'standard_price' => ['required', 'numeric', 'min:0'],
            'description' => ['nullable', 'string', 'max:500'],
            'uses_barcode_scanner' => ['nullable', 'boolean'],
        ]);

        InventoryItem::create([
            ...$data,
            'code' => strtoupper(trim($data['code'])),
            'barcode' => filled($data['barcode'] ?? null) ? strtoupper(trim((string) $data['barcode'])) : null,
            'avg_cost' => (float) $data['standard_price'],
            'is_active' => true,
            'uses_barcode_scanner' => $request->boolean('uses_barcode_scanner'),
        ]);

        return back()->with('status', 'Barang Inventory berhasil ditambahkan.');
    }

    public function updateItem(Request $request, InventoryItem $item): RedirectResponse
    {
        $data = $request->validate([
            'barcode' => ['nullable', 'string', 'max:80', Rule::unique('inventory_items', 'barcode')->ignore($item->id)],
            'name' => ['required', 'string', 'max:160'],
            'category_id' => ['nullable', 'exists:inventory_categories,id'],
            'sub_category_id' => ['nullable', 'exists:inventory_categories,id'],
            'base_uom_id' => ['required', 'exists:inventory_uoms,id'],
            'default_supplier_id' => ['nullable', 'exists:inventory_suppliers,id'],
            'min_stock' => ['required', 'numeric', 'min:0'],
            'standard_price' => ['required', 'numeric', 'min:0'],
            'description' => ['nullable', 'string', 'max:500'],
            'is_active' => ['nullable', 'boolean'],
            'uses_barcode_scanner' => ['nullable', 'boolean'],
        ]);

        $item->update([
            ...$data,
            'barcode' => filled($data['barcode'] ?? null) ? strtoupper(trim((string) $data['barcode'])) : null,
            'is_active' => $request->boolean('is_active', true),
            'uses_barcode_scanner' => $request->boolean('uses_barcode_scanner'),
        ]);

        return back()->with('status', 'Data barang diperbarui.');
    }

    public function categories(): View
    {
        return view('inventory::master.categories', [
            'parents' => InventoryCategory::whereNull('parent_id')->with(['children' => fn ($q) => $q->withCount('items')])->withCount('items')->orderBy('code')->get(),
            'allCategories' => InventoryCategory::with('parent')->withCount('items')->orderBy('code')->get(),
        ]);
    }

    public function storeCategory(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:32', Rule::unique('inventory_categories', 'code')],
            'name' => ['required', 'string', 'max:120'],
            'parent_id' => ['nullable', 'exists:inventory_categories,id'],
            'description' => ['nullable', 'string', 'max:255'],
        ]);

        InventoryCategory::create([
            ...$data,
            'code' => strtoupper(trim($data['code'])),
            'is_active' => true,
        ]);

        return back()->with('status', 'Kategori Inventory berhasil ditambahkan.');
    }

    public function updateCategory(Request $request, InventoryCategory $category): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'parent_id' => ['nullable', 'exists:inventory_categories,id'],
            'description' => ['nullable', 'string', 'max:255'],
            'is_active' => ['nullable', 'boolean'],
        ]);
        if (($data['parent_id'] ?? null) == $category->id) {
            $data['parent_id'] = null;
        }
        $category->update([...$data, 'is_active' => $request->boolean('is_active', true)]);

        return back()->with('status', 'Kategori diperbarui.');
    }

    public function uoms(): View
    {
        return view('inventory::master.uoms', [
            'uoms' => InventoryUom::orderBy('code')->get(),
            'conversions' => InventoryUomConversion::with(['item', 'fromUom', 'toUom'])->latest('id')->get(),
            'items' => InventoryItem::where('is_active', true)->orderBy('code')->get(),
        ]);
    }

    public function storeUom(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:24', Rule::unique('inventory_uoms', 'code')],
            'name' => ['required', 'string', 'max:80'],
        ]);

        InventoryUom::create(['code' => strtoupper(trim($data['code'])), 'name' => trim($data['name']), 'is_active' => true]);

        return back()->with('status', 'Satuan (UoM) ditambahkan.');
    }

    public function storeConversion(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'item_id' => ['nullable', 'exists:inventory_items,id'],
            'from_uom_id' => ['required', 'exists:inventory_uoms,id', 'different:to_uom_id'],
            'to_uom_id' => ['required', 'exists:inventory_uoms,id'],
            'factor' => ['required', 'numeric', 'gt:0'],
        ]);

        InventoryUomConversion::create([...$data, 'is_active' => true]);

        return back()->with('status', 'Konversi satuan disimpan.');
    }

    public function warehouses(): View
    {
        return view('inventory::master.warehouses', [
            'warehouses' => InventoryWarehouse::with(['pic', 'locations', 'workSite'])->orderBy('code')->get(),
            'workSites' => WorkSite::where('is_active', true)->orderBy('name')->get(),
            'employees' => Employee::where('employment_status', 'active')->orderBy('full_name')->get(),
        ]);
    }

    public function storeWarehouse(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'work_site_id' => ['nullable', 'exists:work_sites,id'],
            'code' => ['required_without:work_site_id', 'nullable', 'string', 'max:32'],
            'name' => ['required_without:work_site_id', 'nullable', 'string', 'max:120'],
            'address' => ['nullable', 'string', 'max:255'],
            'pic_employee_id' => ['nullable', 'exists:employees,id'],
        ]);

        $site = ! empty($data['work_site_id']) ? WorkSite::find($data['work_site_id']) : null;
        $code = strtoupper(trim((string) ($data['code'] ?: ($site ? 'WH-'.$site->code : ''))));
        $name = trim((string) ($data['name'] ?: ($site ? 'Gudang '.$site->name : '')));
        $address = trim((string) ($data['address'] ?? '')) ?: $site?->address;

        if ($code === '' || InventoryWarehouse::where('code', $code)->exists()) {
            return back()->withInput()->withErrors([
                'code' => $code === '' ? 'Kode gudang wajib diisi.' : "Kode gudang {$code} sudah terdaftar.",
            ]);
        }

        InventoryWarehouse::create([
            'work_site_id' => $site?->id,
            'code' => $code,
            'name' => $name,
            'address' => $address,
            'pic_employee_id' => $data['pic_employee_id'] ?? null,
            'is_active' => true,
        ]);

        return back()->with('status', 'Gudang berhasil ditambahkan.');
    }

    public function updateWarehouse(Request $request, InventoryWarehouse $warehouse): RedirectResponse
    {
        $data = $request->validate([
            'work_site_id' => ['nullable', 'exists:work_sites,id'],
            'name' => ['required', 'string', 'max:120'],
            'address' => ['nullable', 'string', 'max:255'],
            'pic_employee_id' => ['nullable', 'exists:employees,id'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $site = ! empty($data['work_site_id']) ? WorkSite::find($data['work_site_id']) : null;
        $address = trim((string) ($data['address'] ?? '')) ?: $site?->address;

        $warehouse->update([
            'work_site_id' => $site?->id,
            'name' => trim($data['name']),
            'address' => $address,
            'pic_employee_id' => $data['pic_employee_id'] ?? null,
            'is_active' => $request->boolean('is_active', true),
        ]);

        return back()->with('status', 'Data gudang diperbarui.');
    }

    public function syncWarehousesFromWorkSites(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'work_site_ids' => ['required', 'array', 'min:1'],
            'work_site_ids.*' => ['integer', 'exists:work_sites,id'],
        ], [
            'work_site_ids.required' => 'Pilih minimal satu lokasi kerja untuk dijadikan gudang.',
        ]);

        $sites = WorkSite::whereIn('id', $data['work_site_ids'])->orderBy('code')->get();
        $created = 0;
        $linked = 0;

        foreach ($sites as $site) {
            $canonical = 'WH-'.strtoupper($site->code);
            $existing = InventoryWarehouse::query()
                ->where('work_site_id', $site->id)
                ->orWhereIn('code', [$canonical, strtoupper($site->code)])
                ->first();

            if ($existing) {
                $existing->update([
                    'work_site_id' => $site->id,
                    'address' => $existing->address ?: $site->address,
                ]);
                $linked++;
            } else {
                InventoryWarehouse::create([
                    'work_site_id' => $site->id,
                    'code' => $canonical,
                    'name' => 'Gudang '.$site->name,
                    'address' => $site->address,
                    'is_active' => true,
                ]);
                $created++;
            }
        }

        return back()->with('status', "Sinkronisasi Lokasi Kerja selesai: {$created} gudang baru dibuat, {$linked} gudang disesuaikan.");
    }

    public function storeLocation(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'warehouse_id' => ['required', 'exists:inventory_warehouses,id'],
            'code' => ['required', 'string', 'max:40', Rule::unique('inventory_locations', 'code')->where('warehouse_id', $request->input('warehouse_id'))],
            'rack' => ['nullable', 'string', 'max:60'],
            'bin' => ['nullable', 'string', 'max:60'],
            'name' => ['required', 'string', 'max:120'],
        ]);

        InventoryLocation::create([...$data, 'code' => strtoupper(trim($data['code'])), 'is_active' => true]);

        return back()->with('status', 'Lokasi rak/bin ditambahkan.');
    }

    public function suppliers(): View
    {
        return view('inventory::master.suppliers', [
            'suppliers' => InventorySupplier::orderBy('code')->get(),
        ]);
    }

    public function storeSupplier(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:32', Rule::unique('inventory_suppliers', 'code')],
            'name' => ['required', 'string', 'max:140'],
            'contact_name' => ['nullable', 'string', 'max:120'],
            'phone' => ['nullable', 'string', 'max:40'],
            'email' => ['nullable', 'email', 'max:120'],
            'address' => ['nullable', 'string', 'max:255'],
            'npwp' => ['nullable', 'string', 'max:40'],
            'payment_terms' => ['nullable', 'string', 'max:80'],
        ]);

        InventorySupplier::create([...$data, 'code' => strtoupper(trim($data['code'])), 'is_active' => true]);

        return back()->with('status', 'Supplier ditambahkan.');
    }

    public function updateSupplier(Request $request, InventorySupplier $supplier): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:140'],
            'contact_name' => ['nullable', 'string', 'max:120'],
            'phone' => ['nullable', 'string', 'max:40'],
            'email' => ['nullable', 'email', 'max:120'],
            'address' => ['nullable', 'string', 'max:255'],
            'payment_terms' => ['nullable', 'string', 'max:80'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $supplier->update([...$data, 'is_active' => $request->boolean('is_active', true)]);

        return back()->with('status', 'Data supplier diperbarui.');
    }
}
