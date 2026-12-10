@php
    $canEdit = auth()->user()->can('asset.items.manage');
    $rupiah = fn ($value) => $value === null ? '–' : 'Rp '.number_format((float) $value, 0, ',', '.');
    $blank = ['asset_category_id' => '', 'code' => '', 'name' => '', 'brand' => '', 'model' => '', 'unit' => 'unit', 'specification' => '', 'min_stock' => 0, 'default_cost' => '', 'is_requestable' => true, 'is_active' => true, 'heading' => 'Tambah item'];
    $editing = old('item_id');
@endphp
<x-layouts.app title="Item aset">
    <x-page-head title="Item aset" meta="Item adalah jenis barang, misalnya satu model laptop. Setiap unit yang dibeli menjadi aset sendiri dengan nomornya.">
        @if ($canEdit)<button type="button" class="btn btn-primary" data-open="item" data-action="{{ route('asset.items.store') }}" data-fill="{{ json_encode(['_method' => 'POST', 'item_id' => ''] + $blank) }}"><x-icon name="plus" class="size-4" />Tambah item</button>@endif
    </x-page-head>

    <div class="panel">
        <form method="GET" data-filter class="flex flex-wrap items-center gap-2 border-b border-line-2 px-4 py-3">
            <select name="category" aria-label="Kategori" class="input input-sm w-auto">
                <option value="">Semua kategori</option>
                @foreach ($categories as $category)<option value="{{ $category->id }}" @selected((string) request('category') === (string) $category->id)>{{ $category->name }}</option>@endforeach
            </select>
            <span class="num text-[13px] text-muted sm:ml-auto">{{ $items->count() }} item</span>
        </form>
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>Item</th><th>Kategori</th><th>Merek dan model</th><th class="text-right">Tersedia</th><th class="text-right">Dimiliki</th><th class="text-right">Harga standar</th><th>Bisa diminta</th><th><span class="sr-only">Tindakan</span></th></tr></thead>
                <tbody>
                    @forelse ($items as $item)
                        @php $short = $item->min_stock > 0 && $item->available_count < $item->min_stock; @endphp
                        <tr @class(['text-muted' => ! $item->is_active])>
                            <td class="min-w-52"><b>{{ $item->name }}</b><span class="block text-xs text-muted"><span class="num">{{ $item->code }}</span>, per {{ $item->unit }}{{ $item->is_active ? '' : ', tidak dipakai' }}</span></td>
                            <td class="whitespace-nowrap">{{ $item->category->name }}</td>
                            <td class="min-w-36">{{ trim($item->brand.' '.$item->model) ?: '–' }}</td>
                            <td class="num text-right whitespace-nowrap"><a href="{{ route('asset.assets.index', ['item' => $item->id, 'status' => 'available']) }}" @class(['link', 'font-bold text-amber-ink!' => $short])>{{ $item->available_count }}</a>@if ($item->min_stock > 0)<span class="block text-xs text-muted">minimal {{ $item->min_stock }}</span>@endif</td>
                            <td class="num text-right"><a class="link" href="{{ route('asset.assets.index', ['item' => $item->id, 'status' => 'held']) }}">{{ $item->held_count }}</a></td>
                            <td class="num text-right whitespace-nowrap">{{ $rupiah($item->default_cost) }}</td>
                            <td>{{ $item->is_requestable ? 'Ya' : 'Tidak' }}</td>
                            <td class="text-right">
                                @if ($canEdit)<button type="button" class="btn" data-open="item" data-action="{{ route('asset.items.update', $item) }}" data-fill="{{ json_encode(['_method' => 'PUT', 'item_id' => $item->id, 'heading' => 'Ubah '.$item->name, 'default_cost' => $item->default_cost === null ? '' : (int) $item->default_cost] + $item->only(['asset_category_id', 'code', 'name', 'brand', 'model', 'unit', 'specification', 'min_stock', 'is_requestable', 'is_active'])) }}">Ubah</button>@endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="py-12! text-center text-muted">Belum ada item{{ request('category') ? ' di kategori ini' : '' }}.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    @if ($canEdit)
        <dialog id="item" class="box max-w-xl" aria-label="Item aset" @if ($errors->any()) data-autoopen @endif>
            <form method="POST" action="{{ $editing ? route('asset.items.update', $editing) : route('asset.items.store') }}" class="p-4">
                @csrf
                <input type="hidden" name="_method" value="{{ $editing ? 'PUT' : 'POST' }}">
                <input type="hidden" name="item_id" value="{{ $editing }}">
                <h2 class="text-base font-bold" data-text="heading">{{ $editing ? 'Ubah item' : 'Tambah item' }}</h2>
                <div class="mt-4 grid grid-cols-2 gap-4">
                    <x-field name="name" label="Nama item" class="col-span-2"><x-input name="name" required placeholder="Laptop kerja 14 inci" /></x-field>
                    <x-field name="asset_category_id" label="Kategori"><x-select name="asset_category_id" :options="$categories->pluck('name', 'id')->all()" empty="Pilih kategori" required /></x-field>
                    <x-field name="code" label="Kode item"><x-input name="code" required maxlength="30" class="uppercase" /></x-field>
                    <x-field name="brand" label="Merek" optional><x-input name="brand" /></x-field>
                    <x-field name="model" label="Model" optional><x-input name="model" /></x-field>
                    <x-field name="unit" label="Satuan"><x-input name="unit" required value="unit" maxlength="20" /></x-field>
                    <x-field name="min_stock" label="Stok minimal di gudang" hint="0 berarti tidak dipantau."><x-input name="min_stock" type="number" min="0" value="0" required /></x-field>
                    <x-field name="default_cost" label="Harga standar" optional class="col-span-2"><x-money name="default_cost" /></x-field>
                    <x-field name="specification" label="Spesifikasi" optional class="col-span-2"><textarea id="specification" name="specification" rows="2" maxlength="2000" class="input">{{ old('specification') }}</textarea></x-field>
                    <label class="col-span-2 flex items-center gap-2.5 text-[13px]"><input type="checkbox" class="check" name="is_requestable" value="1" @checked(old('_token') ? old('is_requestable') : true)> Karyawan boleh mengajukan permintaan item ini</label>
                    <label class="col-span-2 flex items-center gap-2.5 text-[13px]"><input type="checkbox" class="check" name="is_active" value="1" @checked(old('_token') ? old('is_active') : true)> Item masih dipakai</label>
                </div>
                <div class="mt-4 flex justify-end gap-2"><button type="button" class="btn" data-close>Batal</button><button class="btn btn-primary">Simpan item</button></div>
            </form>
        </dialog>
    @endif
</x-layouts.app>
