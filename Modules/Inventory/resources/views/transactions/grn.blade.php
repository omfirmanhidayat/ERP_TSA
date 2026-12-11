@php $canManage = \App\Services\InventoryAccess::can(auth()->user(), 'inventory.transactions.manage'); @endphp
<x-layouts.app title="Barang Masuk (GRN)">
    <x-page-head title="Barang Masuk (GRN)" meta="Catat penerimaan barang dari Purchase Order yang sudah disetujui maupun penerimaan manual ke gudang." />

    @if ($canManage)
        <div class="grid gap-3 lg:grid-cols-2">
            <form method="POST" action="{{ route('inventory.transactions.grn.store') }}" class="panel">
                @csrf
                <div class="panel-head"><h2 class="panel-title">GRN Manual</h2></div>
                <div class="grid gap-3 p-5">
                    <div class="grid gap-3 sm:grid-cols-2">
                        <x-field name="movement_date" label="Tanggal Masuk"><input id="movement_date" name="movement_date" type="date" class="input" value="{{ old('movement_date', today()->toDateString()) }}" required></x-field>
                        <x-field name="supplier_id" label="Supplier" optional>
                            <select id="supplier_id" name="supplier_id" class="input">
                                <option value="">— Tanpa Supplier —</option>
                                @foreach ($suppliers as $sup)
                                    <option value="{{ $sup->id }}">{{ $sup->name }}</option>
                                @endforeach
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
                        <x-field name="warehouse_id" label="Gudang Tujuan">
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
                        <x-field name="quantity" label="Jumlah"><input id="quantity" name="quantity" type="number" step="0.001" min="0.001" class="input num" required></x-field>
                        <x-field name="uom_id" label="Satuan (UoM)" optional>
                            <select id="uom_id" name="uom_id" class="input">
                                <option value="">Satuan dasar item</option>
                                @foreach ($uoms as $uom)
                                    <option value="{{ $uom->id }}">{{ $uom->code }}</option>
                                @endforeach
                            </select>
                        </x-field>
                        <x-field name="unit_cost" label="Harga Beli / Satuan" optional><input id="unit_cost" name="unit_cost" type="number" step="0.01" min="0" class="input num"></x-field>
                    </div>
                    <x-field name="notes" label="Catatan / No. Surat Jalan" optional><input id="notes" name="notes" class="input"></x-field>
                </div>
                <div class="flex justify-end border-t border-line-2 px-5 py-3"><button class="btn btn-primary"><x-icon name="arrow-in" class="size-4" />Posting Barang Masuk</button></div>
            </form>

            <section class="panel">
                <div class="panel-head"><h2 class="panel-title">Penerimaan dari Purchase Order (PO)</h2></div>
                <div class="grid gap-3 p-5">
                    @forelse ($openPos as $po)
                        <form method="POST" action="{{ route('inventory.transactions.grn.po', $po) }}" class="grid gap-2 rounded-lg border border-line-2 p-3">
                            @csrf
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <div>
                                    <p class="font-mono text-xs font-semibold">{{ $po->document_number }} · <span class="pill">{{ \App\Models\InventoryPurchaseOrder::STATUSES[$po->status] ?? $po->status }}</span></p>
                                    <p class="text-xs text-muted">{{ $po->supplier?->name }} → {{ $po->warehouse?->name }}</p>
                                </div>
                                <input name="movement_date" type="date" class="input w-36 text-xs" value="{{ today()->toDateString() }}" required>
                            </div>
                            <div class="grid gap-2">
                                @foreach ($po->items as $idx => $poItem)
                                    @php $remainingBase = max(0, $poItem->base_quantity - $poItem->received_base_quantity); @endphp
                                    @if ($remainingBase > 0)
                                        <div class="grid items-center gap-2 sm:grid-cols-[1fr_7rem_8rem]">
                                            <span class="text-xs">{{ $poItem->item?->name }} (Sisa: {{ number_format($remainingBase, 2, ',', '.') }} {{ $poItem->item?->baseUom?->code }})</span>
                                            <input type="hidden" name="lines[{{ $idx }}][po_item_id]" value="{{ $poItem->id }}">
                                            <input type="number" step="0.001" min="0" name="lines[{{ $idx }}][receive_qty]" class="input num text-xs" value="{{ round($poItem->quantity - ($poItem->received_base_quantity / max(1, ($poItem->base_quantity / max(0.001, $poItem->quantity)))), 3) }}">
                                            <select name="lines[{{ $idx }}][location_id]" class="input text-xs">
                                                <option value="">Rak/Bin (opsional)</option>
                                                @foreach ($locations->where('warehouse_id', $po->warehouse_id) as $loc)
                                                    <option value="{{ $loc->id }}">{{ $loc->code }}</option>
                                                @endforeach
                                            </select>
                                        </div>
                                    @endif
                                @endforeach
                            </div>
                            <div class="flex justify-end"><button class="btn btn-primary text-xs">Terima Barang PO</button></div>
                        </form>
                    @empty
                        <p class="text-sm text-muted">Belum ada PO disetujui yang menunggu penerimaan barang.</p>
                    @endforelse
                </div>
            </section>
        </div>
    @endif

    <section class="panel mt-3">
        <div class="panel-head"><h2 class="panel-title">Riwayat Barang Masuk (GRN)</h2></div>
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>Tanggal</th><th>Dokumen</th><th>Barang</th><th>Gudang / Rak</th><th>Supplier</th><th class="text-right">Qty Input</th><th class="text-right">Qty Dasar</th><th class="text-right">Nilai Total</th></tr></thead>
                <tbody>
                    @forelse ($movements as $mov)
                        <tr>
                            <td class="whitespace-nowrap">{{ $mov->movement_date->format('d/m/Y') }}</td>
                            <td class="font-mono text-xs">{{ $mov->document_number }}</td>
                            <td>{{ $mov->item?->name }}</td>
                            <td class="text-xs">{{ $mov->warehouse?->name }}{{ $mov->location ? ' · '.$mov->location->code : '' }}</td>
                            <td class="text-xs text-muted">{{ $mov->supplier?->name ?? 'Manual' }}</td>
                            <td class="num text-right">{{ number_format($mov->input_qty, 2, ',', '.') }} {{ $mov->uom?->code ?? $mov->item?->baseUom?->code }}</td>
                            <td class="num text-right font-semibold text-ok">+{{ number_format($mov->base_qty, 2, ',', '.') }} {{ $mov->item?->baseUom?->code }}</td>
                            <td class="num text-right">Rp {{ number_format($mov->total_cost, 0, ',', '.') }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="text-center text-muted">Belum ada riwayat barang masuk.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($movements->hasPages())<div class="border-t border-line-2 px-4 py-3">{{ $movements->links() }}</div>@endif
    </section>
</x-layouts.app>
