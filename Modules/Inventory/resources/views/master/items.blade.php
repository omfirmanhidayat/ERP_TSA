@php
    $canManage = \App\Services\InventoryAccess::can(auth()->user(), 'inventory.master.manage');
    $editing = old('item_id');
    $rupiah = fn ($v) => 'Rp '.number_format((float) $v, 0, ',', '.');
    $blank = [
        '_method' => 'POST',
        'item_id' => '',
        'heading' => 'Tambah barang baru',
        'code' => '',
        'barcode' => '',
        'name' => '',
        'base_uom_id' => $uoms->first()?->id ?? '',
        'category_id' => '',
        'sub_category_id' => '',
        'min_stock' => 0,
        'standard_price' => 0,
        'default_supplier_id' => '',
        'description' => '',
        'uses_barcode_scanner' => false,
        'is_active' => true,
    ];
@endphp
<x-layouts.app title="Barang / Item">
    <x-page-head title="Barang / Item" meta="Master data SKU, kategori & sub-kategori, satuan dasar (UoM), minimum stok, dan harga standar.">
        @if ($canManage)
            <button type="button" class="btn btn-primary" data-open="inv-item" data-action="{{ route('inventory.master.items.store') }}" data-fill="{{ json_encode($blank) }}">
                <x-icon name="plus" class="size-4" />Tambah barang
            </button>
        @endif
    </x-page-head>

    <div class="panel">
        <form method="GET" data-filter class="flex flex-wrap items-center gap-2 border-b border-line-2 px-4 py-3">
            <x-input name="q" type="search" :value="$search" placeholder="Cari kode atau nama…" aria-label="Cari barang" class="input-sm w-48 sm:w-60" />
            <select name="category_id" aria-label="Kategori" class="input input-sm w-auto">
                <option value="">Semua kategori</option>
                @foreach ($categories as $cat)
                    <option value="{{ $cat->id }}" @selected($categoryId === $cat->id)>{{ $cat->name }}</option>
                @endforeach
            </select>
            <button class="btn" type="submit">Cari</button>
            @if ($search !== '' || $categoryId !== null)
                <a href="{{ route('inventory.master.items') }}" class="btn">Atur ulang</a>
            @endif
            <span class="num text-[13px] text-muted sm:ml-auto">{{ $items->total() }} barang</span>
        </form>

        <div class="table-wrap">
            <table class="table">
                <thead>
                    <tr>
                        <th>Barang</th>
                        <th>Kategori</th>
                        <th>UoM</th>
                        <th class="text-right">Stok</th>
                        <th class="text-right">Min</th>
                        <th class="text-right">Avg Cost</th>
                        <th><span class="sr-only">Tindakan</span></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($items as $item)
                        @php
                            $qty = (float) ($item->total_stock ?? 0);
                            $short = $item->min_stock > 0 && $qty <= $item->min_stock;
                            $fill = [
                                '_method' => 'PUT',
                                'item_id' => $item->id,
                                'heading' => 'Ubah '.$item->name,
                                'code' => $item->code,
                                'barcode' => $item->barcode ?? '',
                                'name' => $item->name,
                                'base_uom_id' => $item->base_uom_id,
                                'category_id' => $item->category_id ?? '',
                                'sub_category_id' => $item->sub_category_id ?? '',
                                'min_stock' => (float) $item->min_stock,
                                'standard_price' => (float) $item->standard_price,
                                'default_supplier_id' => $item->default_supplier_id ?? '',
                                'description' => $item->description ?? '',
                                'uses_barcode_scanner' => (bool) $item->uses_barcode_scanner,
                                'is_active' => (bool) $item->is_active,
                            ];
                        @endphp
                        <tr @class(['text-muted' => ! $item->is_active])>
                            <td class="min-w-52">
                                <div class="flex flex-wrap items-center gap-1.5">
                                    <b>{{ $item->name }}</b>
                                    @if ($item->uses_barcode_scanner)<span class="pill pill-info">Scanner</span>@endif
                                </div>
                                <span class="block text-xs text-muted"><span class="num font-mono">{{ $item->code }}</span>{{ $item->barcode ? ' · BC: '.$item->barcode : '' }}{{ $item->defaultSupplier ? ' · '.$item->defaultSupplier->name : '' }}{{ $item->is_active ? '' : ' · Nonaktif' }}</span>
                            </td>
                            <td class="whitespace-nowrap">
                                {{ $item->category?->name ?? '–' }}
                                @if ($item->subCategory)<span class="block text-xs text-muted">{{ $item->subCategory->name }}</span>@endif
                            </td>
                            <td><span class="pill">{{ $item->baseUom?->code }}</span></td>
                            <td @class(['num text-right font-semibold whitespace-nowrap', 'text-danger' => $short])>{{ number_format($qty, 2, ',', '.') }}</td>
                            <td class="num text-right text-muted whitespace-nowrap">{{ number_format($item->min_stock, 2, ',', '.') }}</td>
                            <td class="num text-right whitespace-nowrap">{{ $rupiah($item->avg_cost) }}</td>
                            <td class="text-right whitespace-nowrap">
                                @if ($canManage)
                                    <button type="button" class="btn" data-open="inv-item" data-action="{{ route('inventory.master.items.update', $item) }}" data-fill="{{ json_encode($fill) }}">Ubah</button>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="py-12! text-center text-muted">Belum ada data barang.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($items->hasPages())<div class="border-t border-line-2 px-4 py-3">{{ $items->links() }}</div>@endif
    </div>

    @if ($canManage)
        <dialog id="inv-item" class="box max-w-xl" aria-label="Barang Inventory" @if ($errors->any()) data-autoopen @endif>
            <form method="POST" action="{{ $editing ? route('inventory.master.items.update', $editing) : route('inventory.master.items.store') }}" class="p-5">
                @csrf
                <input type="hidden" name="_method" value="{{ $editing ? 'PUT' : 'POST' }}">
                <input type="hidden" name="item_id" value="{{ $editing }}">
                <h2 class="text-base font-bold" data-text="heading">{{ $editing ? 'Ubah barang' : 'Tambah barang baru' }}</h2>
                <div class="mt-4 grid gap-3 sm:grid-cols-2">
                    <x-field name="code" label="Kode item"><input id="code" name="code" class="input font-mono uppercase" value="{{ old('code') }}" placeholder="ONT-ZTE-01" required></x-field>
                    <x-field name="barcode" label="Barcode produk" optional><input id="barcode" name="barcode" class="input font-mono uppercase" value="{{ old('barcode') }}" placeholder="8991234567890"></x-field>
                    <x-field name="base_uom_id" label="Satuan dasar (UoM)" class="sm:col-span-2">
                        <select id="base_uom_id" name="base_uom_id" class="input" required>
                            @foreach ($uoms as $uom)
                                <option value="{{ $uom->id }}" @selected(old('base_uom_id') == $uom->id)>{{ $uom->code }} — {{ $uom->name }}</option>
                            @endforeach
                        </select>
                    </x-field>
                    <x-field name="name" label="Nama barang" class="sm:col-span-2"><input id="name" name="name" class="input" value="{{ old('name') }}" placeholder="Kabel Dropcore 1 Core" required></x-field>
                    <x-field name="category_id" label="Kategori" optional>
                        <select id="category_id" name="category_id" class="input">
                            <option value="">Pilih kategori</option>
                            @foreach ($categories as $cat)
                                <option value="{{ $cat->id }}" @selected(old('category_id') == $cat->id)>{{ $cat->name }}</option>
                            @endforeach
                        </select>
                    </x-field>
                    <x-field name="sub_category_id" label="Sub-kategori" optional>
                        <select id="sub_category_id" name="sub_category_id" class="input">
                            <option value="">Pilih sub-kategori</option>
                            @foreach ($subCategories as $sub)
                                <option value="{{ $sub->id }}" @selected(old('sub_category_id') == $sub->id)>{{ $sub->name }}</option>
                            @endforeach
                        </select>
                    </x-field>
                    <x-field name="min_stock" label="Minimum stok"><input id="min_stock" name="min_stock" type="number" step="0.001" min="0" class="input num" value="{{ old('min_stock', 0) }}" required></x-field>
                    <x-field name="standard_price" label="Harga standar (Rp)"><input id="standard_price" name="standard_price" type="number" step="0.01" min="0" class="input num" value="{{ old('standard_price', 0) }}" required></x-field>
                    <x-field name="default_supplier_id" label="Supplier utama" optional class="sm:col-span-2">
                        <select id="default_supplier_id" name="default_supplier_id" class="input">
                            <option value="">Pilih supplier</option>
                            @foreach ($suppliers as $sup)
                                <option value="{{ $sup->id }}" @selected(old('default_supplier_id') == $sup->id)>{{ $sup->code }} — {{ $sup->name }}</option>
                            @endforeach
                        </select>
                    </x-field>
                    <x-field name="description" label="Spesifikasi / Keterangan" optional class="sm:col-span-2"><textarea id="description" name="description" rows="2" class="input">{{ old('description') }}</textarea></x-field>
                    <label class="sm:col-span-2 flex items-center gap-2 text-[13px]"><input type="checkbox" class="check" name="uses_barcode_scanner" value="1" @checked(old('_token') ? old('uses_barcode_scanner') : false)> Bisa scan barcode / SN (otomatis tambah baris saat Barang Masuk)</label>
                    <label class="sm:col-span-2 flex items-center gap-2 text-[13px]"><input type="checkbox" class="check" name="is_active" value="1" @checked(old('_token') ? old('is_active') : true)> Barang masih aktif dipakai</label>
                </div>
                <div class="mt-4 flex justify-end gap-2"><button type="button" class="btn" data-close>Batal</button><button class="btn btn-primary">Simpan barang</button></div>
            </form>
        </dialog>
    @endif
</x-layouts.app>
