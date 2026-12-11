@php $canManage = \App\Services\InventoryAccess::can(auth()->user(), 'inventory.master.manage'); @endphp
<x-layouts.app title="Barang / Item">
    <x-page-head title="Master Barang / Item" meta="Kode, nama, kategori & sub-kategori, satuan dasar (UoM), minimum stok, dan harga standar." />

    <div class="grid gap-3 lg:grid-cols-[minmax(0,1fr)_minmax(0,1.6fr)]">
        @if ($canManage)
            <form method="POST" action="{{ route('inventory.master.items.store') }}" class="panel h-fit">
                @csrf
                <div class="panel-head"><h2 class="panel-title">Tambah Barang Baru</h2></div>
                <div class="grid gap-3 p-5">
                    <div class="grid gap-3 sm:grid-cols-2">
                        <x-field name="code" label="Kode Item"><input id="code" name="code" class="input font-mono uppercase" value="{{ old('code') }}" placeholder="ONT-ZTE-01" required></x-field>
                        <x-field name="base_uom_id" label="Satuan Dasar (UoM)">
                            <select id="base_uom_id" name="base_uom_id" class="input" required>
                                @foreach ($uoms as $uom)
                                    <option value="{{ $uom->id }}" @selected(old('base_uom_id') == $uom->id)>{{ $uom->code }} — {{ $uom->name }}</option>
                                @endforeach
                            </select>
                        </x-field>
                    </div>
                    <x-field name="name" label="Nama Barang"><input id="name" name="name" class="input" value="{{ old('name') }}" placeholder="Kabel Dropcore 1 Core 1000m" required></x-field>
                    <div class="grid gap-3 sm:grid-cols-2">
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
                    </div>
                    <div class="grid gap-3 sm:grid-cols-2">
                        <x-field name="min_stock" label="Minimum Stok"><input id="min_stock" name="min_stock" type="number" step="0.001" min="0" class="input num" value="{{ old('min_stock', 0) }}" required></x-field>
                        <x-field name="standard_price" label="Harga Standar (Rp)"><input id="standard_price" name="standard_price" type="number" step="0.01" min="0" class="input num" value="{{ old('standard_price', 0) }}" required></x-field>
                    </div>
                    <x-field name="default_supplier_id" label="Supplier Utama" optional>
                        <select id="default_supplier_id" name="default_supplier_id" class="input">
                            <option value="">Pilih supplier</option>
                            @foreach ($suppliers as $sup)
                                <option value="{{ $sup->id }}" @selected(old('default_supplier_id') == $sup->id)>{{ $sup->code }} — {{ $sup->name }}</option>
                            @endforeach
                        </select>
                    </x-field>
                    <x-field name="description" label="Spesifikasi / Keterangan" optional><textarea id="description" name="description" rows="2" class="input">{{ old('description') }}</textarea></x-field>
                </div>
                <div class="flex justify-end border-t border-line-2 px-5 py-3"><button class="btn btn-primary"><x-icon name="plus" class="size-4" />Simpan Barang</button></div>
            </form>
        @endif

        <section class="panel">
            <div class="panel-head">
                <h2 class="panel-title">Daftar Barang ({{ $items->total() }})</h2>
                <form method="GET" class="flex flex-wrap gap-2">
                    <input name="q" value="{{ $search }}" placeholder="Cari kode / nama…" class="input w-40 sm:w-52">
                    <select name="category_id" class="input w-36" onchange="this.form.submit()">
                        <option value="">Semua kategori</option>
                        @foreach ($categories as $cat)
                            <option value="{{ $cat->id }}" @selected($categoryId === $cat->id)>{{ $cat->name }}</option>
                        @endforeach
                    </select>
                </form>
            </div>
            <div class="table-wrap">
                <table class="table">
                    <thead><tr><th>Kode</th><th>Nama & Kategori</th><th>UoM</th><th class="text-right">Stok</th><th class="text-right">Min</th><th class="text-right">Avg Cost</th><th></th></tr></thead>
                    <tbody>
                        @forelse ($items as $item)
                            @php $qty = (float) ($item->total_stock ?? 0); @endphp
                            <tr>
                                <td class="font-mono text-xs">{{ $item->code }}</td>
                                <td>
                                    <p class="font-medium">{{ $item->name }}</p>
                                    <p class="text-xs text-muted">{{ collect([$item->category?->name, $item->subCategory?->name, $item->defaultSupplier?->name])->filter()->implode(' · ') ?: '—' }}</p>
                                </td>
                                <td><span class="pill">{{ $item->baseUom?->code }}</span></td>
                                <td @class(['num text-right font-semibold', 'text-danger' => $item->min_stock > 0 && $qty <= $item->min_stock])>{{ number_format($qty, 2, ',', '.') }}</td>
                                <td class="num text-right text-muted">{{ number_format($item->min_stock, 2, ',', '.') }}</td>
                                <td class="num text-right">Rp {{ number_format($item->avg_cost, 0, ',', '.') }}</td>
                                <td class="text-right">
                                    @if ($canManage)
                                        <details class="inline-block text-left">
                                            <summary class="btn cursor-pointer text-xs">Ubah</summary>
                                            <form method="POST" action="{{ route('inventory.master.items.update', $item) }}" class="mt-2 grid w-64 gap-2 rounded-lg border border-line bg-surface p-3 shadow-md">
                                                @csrf @method('PUT')
                                                <input name="name" class="input text-xs" value="{{ $item->name }}" required>
                                                <select name="base_uom_id" class="input text-xs">
                                                    @foreach ($uoms as $uom)
                                                        <option value="{{ $uom->id }}" @selected($item->base_uom_id === $uom->id)>{{ $uom->code }}</option>
                                                    @endforeach
                                                </select>
                                                <div class="grid grid-cols-2 gap-2">
                                                    <input name="min_stock" type="number" step="0.001" class="input num text-xs" value="{{ $item->min_stock }}" placeholder="Min">
                                                    <input name="standard_price" type="number" step="0.01" class="input num text-xs" value="{{ $item->standard_price }}" placeholder="Harga">
                                                </div>
                                                <label class="flex items-center gap-2 text-xs"><input type="checkbox" name="is_active" value="1" @checked($item->is_active)> Aktif</label>
                                                <button class="btn btn-primary text-xs">Simpan</button>
                                            </form>
                                        </details>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="7" class="text-center text-muted">Belum ada data barang.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if ($items->hasPages())<div class="border-t border-line-2 px-4 py-3">{{ $items->links() }}</div>@endif
        </section>
    </div>
</x-layouts.app>
