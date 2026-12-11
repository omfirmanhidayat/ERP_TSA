@php $canManage = \App\Services\InventoryAccess::can(auth()->user(), 'inventory.transactions.manage'); @endphp
<x-layouts.app title="Transfer Antar Gudang">
    <x-page-head title="Transfer Antar Gudang" meta="Pindahkan stok antar gudang maupun antar rak/bin tanpa kehilangan jejak valuasi.">
        @if ($canManage)
            <button type="button" class="btn btn-primary" data-open="inv-transfer"><x-icon name="plus" class="size-4" />Transfer stok</button>
        @endif
    </x-page-head>

    <section class="panel">
        <div class="panel-head">
            <h2 class="panel-title">Riwayat Transfer Antar Gudang</h2>
            <span class="num text-[13px] text-muted">{{ $movements->total() }} mutasi</span>
        </div>
        <div class="table-wrap">
            <table class="table">
                <thead>
                    <tr>
                        <th>Dokumen</th>
                        <th>Arah</th>
                        <th>Barang</th>
                        <th>Gudang / Rak</th>
                        <th class="text-right">Qty</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($movements as $mov)
                        <tr>
                            <td class="whitespace-nowrap">
                                <b class="num font-mono text-xs">{{ $mov->document_number }}</b>
                                <span class="num block text-xs text-muted">{{ $mov->movement_date->format('d/m/Y') }}</span>
                            </td>
                            <td><span class="pill">{{ $mov->direction === 'out' ? 'Keluar Asal' : 'Masuk Tujuan' }}</span></td>
                            <td class="min-w-44"><b>{{ $mov->item?->name }}</b><span class="num block font-mono text-xs text-muted">{{ $mov->item?->code }}</span></td>
                            <td class="text-xs whitespace-nowrap">{{ $mov->warehouse?->name }}{{ $mov->location ? ' · '.$mov->location->code : '' }}</td>
                            <td @class(['num text-right font-semibold whitespace-nowrap', 'text-ok' => $mov->direction === 'in', 'text-danger' => $mov->direction === 'out'])>{{ $mov->signed_qty > 0 ? '+' : '' }}{{ number_format($mov->signed_qty, 2, ',', '.') }} {{ $mov->item?->baseUom?->code }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="py-12! text-center text-muted">Belum ada mutasi transfer gudang.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($movements->hasPages())<div class="border-t border-line-2 px-4 py-3">{{ $movements->links() }}</div>@endif
    </section>

    @if ($canManage)
        <dialog id="inv-transfer" class="box max-w-xl" aria-label="Transfer Antar Gudang" @if ($errors->any()) data-autoopen @endif>
            <form method="POST" action="{{ route('inventory.transactions.transfer.store') }}" class="p-5">
                @csrf
                <h2 class="text-base font-bold">Transfer stok antar gudang</h2>
                <div class="mt-4 grid gap-3">
                    <div class="grid gap-3 sm:grid-cols-2">
                        <x-field name="movement_date" label="Tanggal transfer"><input id="movement_date" name="movement_date" type="date" class="input" value="{{ old('movement_date', today()->toDateString()) }}" required></x-field>
                        <x-field name="item_id" label="Barang">
                            <select id="item_id" name="item_id" class="input" required>
                                @foreach ($items as $item)
                                    <option value="{{ $item->id }}" @selected(old('item_id') == $item->id)>{{ $item->code }} — {{ $item->name }} ({{ $item->baseUom?->code }})</option>
                                @endforeach
                            </select>
                        </x-field>
                    </div>
                    <div class="grid gap-3 sm:grid-cols-2">
                        <x-field name="from_warehouse_id" label="Dari gudang">
                            <select id="from_warehouse_id" name="from_warehouse_id" class="input" required>
                                @foreach ($warehouses as $wh)
                                    <option value="{{ $wh->id }}" @selected(old('from_warehouse_id') == $wh->id)>{{ $wh->name }}</option>
                                @endforeach
                            </select>
                        </x-field>
                        <x-field name="from_location_id" label="Rak asal" optional>
                            <select id="from_location_id" name="from_location_id" class="input">
                                <option value="">Semua lokasi asal</option>
                                @foreach ($locations as $loc)
                                    <option value="{{ $loc->id }}" @selected(old('from_location_id') == $loc->id)>{{ $loc->warehouse?->code }} · {{ $loc->label() }}</option>
                                @endforeach
                            </select>
                        </x-field>
                    </div>
                    <div class="grid gap-3 sm:grid-cols-2">
                        <x-field name="to_warehouse_id" label="Ke gudang">
                            <select id="to_warehouse_id" name="to_warehouse_id" class="input" required>
                                @foreach ($warehouses as $wh)
                                    <option value="{{ $wh->id }}" @selected(old('to_warehouse_id') == $wh->id)>{{ $wh->name }}</option>
                                @endforeach
                            </select>
                        </x-field>
                        <x-field name="to_location_id" label="Rak tujuan" optional>
                            <select id="to_location_id" name="to_location_id" class="input">
                                <option value="">Umum gudang tujuan</option>
                                @foreach ($locations as $loc)
                                    <option value="{{ $loc->id }}" @selected(old('to_location_id') == $loc->id)>{{ $loc->warehouse?->code }} · {{ $loc->label() }}</option>
                                @endforeach
                            </select>
                        </x-field>
                    </div>
                    <div class="grid gap-3 sm:grid-cols-2">
                        <x-field name="quantity" label="Jumlah"><input id="quantity" name="quantity" type="number" step="0.001" min="0.001" class="input num" value="{{ old('quantity') }}" required></x-field>
                        <x-field name="uom_id" label="Satuan (UoM)" optional>
                            <select id="uom_id" name="uom_id" class="input">
                                <option value="">Satuan dasar item</option>
                                @foreach ($uoms as $uom)
                                    <option value="{{ $uom->id }}" @selected(old('uom_id') == $uom->id)>{{ $uom->code }}</option>
                                @endforeach
                            </select>
                        </x-field>
                    </div>
                    <x-field name="notes" label="Catatan transfer" optional><input id="notes" name="notes" class="input" value="{{ old('notes') }}"></x-field>
                </div>
                <div class="mt-4 flex justify-end gap-2"><button type="button" class="btn" data-close>Batal</button><button class="btn btn-primary">Proses transfer</button></div>
            </form>
        </dialog>
    @endif
</x-layouts.app>
