@php $canManage = \App\Services\InventoryAccess::can(auth()->user(), 'inventory.transactions.manage'); @endphp
<x-layouts.app title="Stock Adjustment">
    <x-page-head title="Stock Adjustment" meta="Koreksi selisih tambah atau kurang stok di gudang dengan catatan alasan audit yang jelas.">
        @if ($canManage)
            <button type="button" class="btn btn-primary" data-open="inv-adj"><x-icon name="plus" class="size-4" />Input adjustment</button>
        @endif
    </x-page-head>

    <section class="panel">
        <div class="panel-head">
            <h2 class="panel-title">Riwayat Stock Adjustment</h2>
            <span class="num text-[13px] text-muted">{{ $movements->total() }} koreksi</span>
        </div>
        <div class="table-wrap">
            <table class="table">
                <thead>
                    <tr>
                        <th>Dokumen</th>
                        <th>Barang</th>
                        <th>Gudang</th>
                        <th>Alasan</th>
                        <th class="text-right">Selisih</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($movements as $mov)
                        <tr>
                            <td class="whitespace-nowrap">
                                <b class="num font-mono text-xs">{{ $mov->document_number }}</b>
                                <span class="num block text-xs text-muted">{{ $mov->movement_date->format('d/m/Y') }}</span>
                            </td>
                            <td class="min-w-44"><b>{{ $mov->item?->name }}</b><span class="num block font-mono text-xs text-muted">{{ $mov->item?->code }}</span></td>
                            <td class="text-xs whitespace-nowrap">{{ $mov->warehouse?->name }}</td>
                            <td class="text-xs text-muted">{{ $mov->notes ?: '–' }}</td>
                            <td @class(['num text-right font-semibold whitespace-nowrap', 'text-ok' => $mov->signed_qty > 0, 'text-danger' => $mov->signed_qty < 0])>{{ $mov->signed_qty > 0 ? '+' : '' }}{{ number_format($mov->signed_qty, 2, ',', '.') }} {{ $mov->item?->baseUom?->code }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="py-12! text-center text-muted">Belum ada stock adjustment.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($movements->hasPages())<div class="border-t border-line-2 px-4 py-3">{{ $movements->links() }}</div>@endif
    </section>

    @if ($canManage)
        <dialog id="inv-adj" class="box max-w-xl" aria-label="Input Koreksi Stok" @if ($errors->any()) data-autoopen @endif>
            <form method="POST" action="{{ route('inventory.transactions.adjustment.store') }}" class="p-5">
                @csrf
                <h2 class="text-base font-bold">Input koreksi stok</h2>
                <div class="mt-4 grid gap-3">
                    <div class="grid gap-3 sm:grid-cols-2">
                        <x-field name="movement_date" label="Tanggal koreksi"><input id="movement_date" name="movement_date" type="date" class="input" value="{{ old('movement_date', today()->toDateString()) }}" required></x-field>
                        <x-field name="direction" label="Jenis penyesuaian">
                            <select id="direction" name="direction" class="input" required>
                                <option value="in" @selected(old('direction') === 'in')>Penambahan (+)</option>
                                <option value="out" @selected(old('direction') === 'out')>Pengurangan (−)</option>
                            </select>
                        </x-field>
                    </div>
                    <x-field name="item_id" label="Barang">
                        <select id="item_id" name="item_id" class="input" required>
                            @foreach ($items as $item)
                                <option value="{{ $item->id }}" @selected(old('item_id') == $item->id)>{{ $item->code }} — {{ $item->name }} ({{ $item->baseUom?->code }})</option>
                            @endforeach
                        </select>
                    </x-field>
                    <div class="grid gap-3 sm:grid-cols-2">
                        <x-field name="warehouse_id" label="Gudang">
                            <select id="warehouse_id" name="warehouse_id" class="input" required>
                                @foreach ($warehouses as $wh)
                                    <option value="{{ $wh->id }}" @selected(old('warehouse_id') == $wh->id)>{{ $wh->name }}</option>
                                @endforeach
                            </select>
                        </x-field>
                        <x-field name="location_id" label="Rak / Bin" optional>
                            <select id="location_id" name="location_id" class="input">
                                <option value="">— Umum Gudang —</option>
                                @foreach ($locations as $loc)
                                    <option value="{{ $loc->id }}" @selected(old('location_id') == $loc->id)>{{ $loc->warehouse?->code }} · {{ $loc->label() }}</option>
                                @endforeach
                            </select>
                        </x-field>
                    </div>
                    <div class="grid gap-3 sm:grid-cols-3">
                        <x-field name="quantity" label="Jumlah selisih"><input id="quantity" name="quantity" type="number" step="0.001" min="0.001" class="input num" value="{{ old('quantity') }}" required></x-field>
                        <x-field name="uom_id" label="Satuan" optional>
                            <select id="uom_id" name="uom_id" class="input">
                                <option value="">Satuan dasar</option>
                                @foreach ($uoms as $uom)
                                    <option value="{{ $uom->id }}" @selected(old('uom_id') == $uom->id)>{{ $uom->code }}</option>
                                @endforeach
                            </select>
                        </x-field>
                        <x-field name="unit_cost" label="Nilai satuan (+)" optional><input id="unit_cost" name="unit_cost" type="number" step="0.01" min="0" class="input num" value="{{ old('unit_cost') }}"></x-field>
                    </div>
                    <x-field name="notes" label="Alasan koreksi"><textarea id="notes" name="notes" rows="2" class="input" placeholder="Misal: selisih susut kabel / barang ditemukan saat cek rak" required>{{ old('notes') }}</textarea></x-field>
                </div>
                <div class="mt-4 flex justify-end gap-2"><button type="button" class="btn" data-close>Batal</button><button class="btn btn-primary">Posting adjustment</button></div>
            </form>
        </dialog>
    @endif
</x-layouts.app>
