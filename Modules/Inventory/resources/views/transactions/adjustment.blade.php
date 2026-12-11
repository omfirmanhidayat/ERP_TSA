@php $canManage = \App\Services\InventoryAccess::can(auth()->user(), 'inventory.transactions.manage'); @endphp
<x-layouts.app title="Stock Adjustment">
    <x-page-head title="Stock Adjustment" meta="Koreksi selisih tambah atau kurang stok di gudang dengan catatan alasan audit yang jelas." />

    <div class="grid gap-3 lg:grid-cols-[minmax(0,1fr)_minmax(0,1.5fr)]">
        @if ($canManage)
            <form method="POST" action="{{ route('inventory.transactions.adjustment.store') }}" class="panel h-fit">
                @csrf
                <div class="panel-head"><h2 class="panel-title">Input Koreksi Stok</h2></div>
                <div class="grid gap-3 p-5">
                    <div class="grid gap-3 sm:grid-cols-2">
                        <x-field name="movement_date" label="Tanggal Koreksi"><input id="movement_date" name="movement_date" type="date" class="input" value="{{ today()->toDateString() }}" required></x-field>
                        <x-field name="direction" label="Jenis Penyesuaian">
                            <select id="direction" name="direction" class="input" required>
                                <option value="in">Penambahan (+)</option>
                                <option value="out">Pengurangan (−)</option>
                            </select>
                        </x-field>
                    </div>
                    <x-field name="item_id" label="Barang">
                        <select id="item_id" name="item_id" class="input" required>
                            @foreach ($items as $item)
                                <option value="{{ $item->id }}">{{ $item->code }} — {{ $item->name }} ({{ $item->baseUom?->code }})</option>
                            @endforeach
                        </select>
                    </x-field>
                    <div class="grid gap-3 sm:grid-cols-2">
                        <x-field name="warehouse_id" label="Gudang">
                            <select id="warehouse_id" name="warehouse_id" class="input" required>
                                @foreach ($warehouses as $wh)
                                    <option value="{{ $wh->id }}">{{ $wh->name }}</option>
                                @endforeach
                            </select>
                        </x-field>
                        <x-field name="location_id" label="Rak / Bin" optional>
                            <select id="location_id" name="location_id" class="input">
                                <option value="">— Umum Gudang —</option>
                                @foreach ($locations as $loc)
                                    <option value="{{ $loc->id }}">{{ $loc->warehouse?->code }} · {{ $loc->label() }}</option>
                                @endforeach
                            </select>
                        </x-field>
                    </div>
                    <div class="grid gap-3 sm:grid-cols-3">
                        <x-field name="quantity" label="Jumlah Selisih"><input id="quantity" name="quantity" type="number" step="0.001" min="0.001" class="input num" required></x-field>
                        <x-field name="uom_id" label="Satuan" optional>
                            <select id="uom_id" name="uom_id" class="input">
                                <option value="">Satuan dasar</option>
                                @foreach ($uoms as $uom)
                                    <option value="{{ $uom->id }}">{{ $uom->code }}</option>
                                @endforeach
                            </select>
                        </x-field>
                        <x-field name="unit_cost" label="Nilai Satuan (+)" optional><input id="unit_cost" name="unit_cost" type="number" step="0.01" min="0" class="input num"></x-field>
                    </div>
                    <x-field name="notes" label="Alasan Koreksi"><textarea id="notes" name="notes" rows="2" class="input" placeholder="Misal: selisih susut kabel / barang ditemukan saat cek rak" required></textarea></x-field>
                </div>
                <div class="flex justify-end border-t border-line-2 px-5 py-3"><button class="btn btn-primary"><x-icon name="sliders" class="size-4" />Posting Adjustment</button></div>
            </form>
        @endif

        <section class="panel">
            <div class="panel-head"><h2 class="panel-title">Riwayat Stock Adjustment</h2></div>
            <div class="table-wrap">
                <table class="table">
                    <thead><tr><th>Tanggal</th><th>Dokumen</th><th>Barang</th><th>Gudang</th><th>Alasan</th><th class="text-right">Selisih</th></tr></thead>
                    <tbody>
                        @forelse ($movements as $mov)
                            <tr>
                                <td>{{ $mov->movement_date->format('d/m/Y') }}</td>
                                <td class="font-mono text-xs">{{ $mov->document_number }}</td>
                                <td>{{ $mov->item?->name }}</td>
                                <td class="text-xs">{{ $mov->warehouse?->name }}</td>
                                <td class="text-xs text-muted">{{ $mov->notes }}</td>
                                <td @class(['num text-right font-semibold', 'text-ok' => $mov->signed_qty > 0, 'text-danger' => $mov->signed_qty < 0])>{{ $mov->signed_qty > 0 ? '+' : '' }}{{ number_format($mov->signed_qty, 2, ',', '.') }} {{ $mov->item?->baseUom?->code }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="text-center text-muted">Belum ada stock adjustment.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if ($movements->hasPages())<div class="border-t border-line-2 px-4 py-3">{{ $movements->links() }}</div>@endif
        </section>
    </div>
</x-layouts.app>
