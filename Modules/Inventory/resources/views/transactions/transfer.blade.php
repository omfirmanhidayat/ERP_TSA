@php $canManage = \App\Services\InventoryAccess::can(auth()->user(), 'inventory.transactions.manage'); @endphp
<x-layouts.app title="Transfer Antar Gudang">
    <x-page-head title="Transfer Antar Gudang" meta="Pindahkan stok antar gudang maupun antar rak/bin tanpa kehilangan jejak valuasi." />

    <div class="grid gap-3 lg:grid-cols-[minmax(0,1fr)_minmax(0,1.5fr)]">
        @if ($canManage)
            <form method="POST" action="{{ route('inventory.transactions.transfer.store') }}" class="panel h-fit">
                @csrf
                <div class="panel-head"><h2 class="panel-title">Transfer Stok</h2></div>
                <div class="grid gap-3 p-5">
                    <x-field name="movement_date" label="Tanggal Transfer"><input id="movement_date" name="movement_date" type="date" class="input" value="{{ today()->toDateString() }}" required></x-field>
                    <x-field name="item_id" label="Barang">
                        <select id="item_id" name="item_id" class="input" required>
                            @foreach ($items as $item)
                                <option value="{{ $item->id }}">{{ $item->code }} — {{ $item->name }} ({{ $item->baseUom?->code }})</option>
                            @endforeach
                        </select>
                    </x-field>
                    <div class="grid gap-3 sm:grid-cols-2">
                        <x-field name="from_warehouse_id" label="Dari Gudang">
                            <select id="from_warehouse_id" name="from_warehouse_id" class="input" required>
                                @foreach ($warehouses as $wh)
                                    <option value="{{ $wh->id }}">{{ $wh->name }}</option>
                                @endforeach
                            </select>
                        </x-field>
                        <x-field name="from_location_id" label="Rak Asal" optional>
                            <select id="from_location_id" name="from_location_id" class="input">
                                <option value="">Semua lokasi asal</option>
                                @foreach ($locations as $loc)
                                    <option value="{{ $loc->id }}">{{ $loc->warehouse?->code }} · {{ $loc->label() }}</option>
                                @endforeach
                            </select>
                        </x-field>
                    </div>
                    <div class="grid gap-3 sm:grid-cols-2">
                        <x-field name="to_warehouse_id" label="Ke Gudang">
                            <select id="to_warehouse_id" name="to_warehouse_id" class="input" required>
                                @foreach ($warehouses as $wh)
                                    <option value="{{ $wh->id }}">{{ $wh->name }}</option>
                                @endforeach
                            </select>
                        </x-field>
                        <x-field name="to_location_id" label="Rak Tujuan" optional>
                            <select id="to_location_id" name="to_location_id" class="input">
                                <option value="">Umum gudang tujuan</option>
                                @foreach ($locations as $loc)
                                    <option value="{{ $loc->id }}">{{ $loc->warehouse?->code }} · {{ $loc->label() }}</option>
                                @endforeach
                            </select>
                        </x-field>
                    </div>
                    <div class="grid gap-3 sm:grid-cols-2">
                        <x-field name="quantity" label="Jumlah"><input id="quantity" name="quantity" type="number" step="0.001" min="0.001" class="input num" required></x-field>
                        <x-field name="uom_id" label="Satuan (UoM)" optional>
                            <select id="uom_id" name="uom_id" class="input">
                                <option value="">Satuan dasar item</option>
                                @foreach ($uoms as $uom)
                                    <option value="{{ $uom->id }}">{{ $uom->code }}</option>
                                @endforeach
                            </select>
                        </x-field>
                    </div>
                    <x-field name="notes" label="Catatan Transfer" optional><input id="notes" name="notes" class="input"></x-field>
                </div>
                <div class="flex justify-end border-t border-line-2 px-5 py-3"><button class="btn btn-primary"><x-icon name="route" class="size-4" />Proses Transfer</button></div>
            </form>
        @endif

        <section class="panel">
            <div class="panel-head"><h2 class="panel-title">Riwayat Transfer Antar Gudang</h2></div>
            <div class="table-wrap">
                <table class="table">
                    <thead><tr><th>Tanggal</th><th>Dokumen</th><th>Arah</th><th>Barang</th><th>Gudang</th><th class="text-right">Qty</th></tr></thead>
                    <tbody>
                        @forelse ($movements as $mov)
                            <tr>
                                <td>{{ $mov->movement_date->format('d/m/Y') }}</td>
                                <td class="font-mono text-xs">{{ $mov->document_number }}</td>
                                <td><span class="pill">{{ $mov->direction === 'out' ? 'Keluar Asal' : 'Masuk Tujuan' }}</span></td>
                                <td>{{ $mov->item?->name }}</td>
                                <td class="text-xs">{{ $mov->warehouse?->name }}{{ $mov->location ? ' · '.$mov->location->code : '' }}</td>
                                <td @class(['num text-right font-semibold', 'text-ok' => $mov->direction === 'in', 'text-danger' => $mov->direction === 'out'])>{{ $mov->signed_qty > 0 ? '+' : '' }}{{ number_format($mov->signed_qty, 2, ',', '.') }} {{ $mov->item?->baseUom?->code }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="text-center text-muted">Belum ada mutasi transfer gudang.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if ($movements->hasPages())<div class="border-t border-line-2 px-4 py-3">{{ $movements->links() }}</div>@endif
        </section>
    </div>
</x-layouts.app>
