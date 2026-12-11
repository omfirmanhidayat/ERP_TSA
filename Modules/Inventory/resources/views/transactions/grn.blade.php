@php
    $canManage = \App\Services\InventoryAccess::can(auth()->user(), 'inventory.transactions.manage');
    $rupiah = fn ($v) => 'Rp '.number_format((float) $v, 0, ',', '.');
@endphp
<x-layouts.app title="Barang Masuk (GRN)">
    <x-page-head title="Barang Masuk (GRN)" meta="Catat penerimaan barang dari Purchase Order yang sudah disetujui maupun penerimaan manual ke gudang.">
        @if ($canManage)
            <button type="button" class="btn btn-primary" data-open="inv-grn"><x-icon name="plus" class="size-4" />Catat GRN manual</button>
        @endif
    </x-page-head>

    @if ($canManage && $openPos->isNotEmpty())
        <section class="panel mb-3">
            <div class="panel-head">
                <h2 class="panel-title">Purchase Order siap diterima</h2>
                <span class="num text-[13px] text-muted">{{ $openPos->count() }} PO aktif</span>
            </div>
            <div class="table-wrap">
                <table class="table">
                    <thead>
                        <tr>
                            <th>Dokumen PO</th>
                            <th>Supplier &amp; Gudang</th>
                            <th>Sisa Barang</th>
                            <th>Status</th>
                            <th><span class="sr-only">Tindakan</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($openPos as $po)
                            <tr>
                                <td class="whitespace-nowrap">
                                    <b class="num font-mono">{{ $po->document_number }}</b>
                                    <span class="num block text-xs text-muted">{{ $po->order_date?->translatedFormat('j M Y') }}</span>
                                </td>
                                <td class="min-w-48">
                                    <b>{{ $po->supplier?->name }}</b>
                                    <span class="block text-xs text-muted">Tujuan: {{ $po->warehouse?->name }}</span>
                                </td>
                                <td class="text-xs">
                                    @foreach ($po->items as $poItem)
                                        @php $remainingBase = max(0, $poItem->base_quantity - $poItem->received_base_quantity); @endphp
                                        @if ($remainingBase > 0)
                                            <span class="block">{{ $poItem->item?->name }}: <b class="num">{{ number_format($remainingBase, 2, ',', '.') }} {{ $poItem->item?->baseUom?->code }}</b></span>
                                        @endif
                                    @endforeach
                                </td>
                                <td><span class="pill">{{ \App\Models\InventoryPurchaseOrder::STATUSES[$po->status] ?? $po->status }}</span></td>
                                <td class="text-right whitespace-nowrap">
                                    <button type="button" class="btn btn-primary" data-open="po-receive-{{ $po->id }}"><x-icon name="arrow-in" class="size-4" />Terima barang</button>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>
    @endif

    <section class="panel">
        <div class="panel-head">
            <h2 class="panel-title">Riwayat Barang Masuk (GRN)</h2>
            <span class="num text-[13px] text-muted">{{ $movements->total() }} mutasi</span>
        </div>
        <div class="table-wrap">
            <table class="table">
                <thead>
                    <tr>
                        <th>Dokumen</th>
                        <th>Barang</th>
                        <th>Gudang / Rak</th>
                        <th>Supplier</th>
                        <th class="text-right">Qty Input</th>
                        <th class="text-right">Qty Dasar</th>
                        <th class="text-right">Nilai Total</th>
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
                            <td class="text-xs whitespace-nowrap">{{ $mov->warehouse?->name }}{{ $mov->location ? ' · '.$mov->location->code : '' }}</td>
                            <td class="text-xs text-muted">{{ $mov->supplier?->name ?? 'Manual' }}</td>
                            <td class="num text-right whitespace-nowrap">{{ number_format($mov->input_qty, 2, ',', '.') }} {{ $mov->uom?->code ?? $mov->item?->baseUom?->code }}</td>
                            <td class="num text-right font-semibold text-ok whitespace-nowrap">+{{ number_format($mov->base_qty, 2, ',', '.') }} {{ $mov->item?->baseUom?->code }}</td>
                            <td class="num text-right whitespace-nowrap">{{ $rupiah($mov->total_cost) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="py-12! text-center text-muted">Belum ada riwayat barang masuk.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($movements->hasPages())<div class="border-t border-line-2 px-4 py-3">{{ $movements->links() }}</div>@endif
    </section>

    @if ($canManage)
        @php
            $oldGrnRows = old('items');
            if (! is_array($oldGrnRows) || $oldGrnRows === []) {
                $oldGrnRows = [[
                    'item_id' => $items->first()?->id ?? '',
                    'serial_number' => '',
                    'quantity' => '1',
                    'uom_id' => '',
                    'unit_cost' => '',
                ]];
            }
        @endphp
        <dialog id="inv-grn" class="box max-w-4xl" aria-label="Catat GRN Manual" @if ($errors->any()) data-autoopen @endif>
            <form method="POST" action="{{ route('inventory.transactions.grn.store') }}" class="p-5" data-inv-batch="grn" data-max-rows="50" data-serial-check-url="{{ route('inventory.scanner.check') }}">
                @csrf
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div>
                        <h2 class="text-base font-bold">Catat GRN manual (hingga 50 baris)</h2>
                        <p class="mt-0.5 text-xs text-muted">Untuk barang bertanda <b>[Scanner]</b>, arahkan kursor ke kolom Barcode / SN — tiap hasil scan + Enter otomatis menambah baris baru di bawahnya.</p>
                    </div>
                    <span class="pill num" data-row-counter>{{ count($oldGrnRows) }} / 50 baris</span>
                </div>

                <div class="mt-4 grid gap-3 sm:grid-cols-4">
                    <x-field name="movement_date" label="Tanggal masuk"><input id="movement_date" name="movement_date" type="date" class="input" value="{{ old('movement_date', today()->toDateString()) }}" required></x-field>
                    <x-field name="supplier_id" label="Supplier" optional>
                        <select id="supplier_id" name="supplier_id" class="input">
                            <option value="">— Tanpa Supplier —</option>
                            @foreach ($suppliers as $sup)
                                <option value="{{ $sup->id }}" @selected(old('supplier_id') == $sup->id)>{{ $sup->name }}</option>
                            @endforeach
                        </select>
                    </x-field>
                    <x-field name="warehouse_id" label="Gudang tujuan">
                        <select id="warehouse_id" name="warehouse_id" class="input" required>
                            @foreach ($warehouses as $wh)
                                <option value="{{ $wh->id }}" @selected(old('warehouse_id') == $wh->id)>{{ $wh->name }}</option>
                            @endforeach
                        </select>
                    </x-field>
                    <x-field name="location_id" label="Rak / Bin default" optional>
                        <select id="location_id" name="location_id" class="input">
                            <option value="">— Umum Gudang —</option>
                            @foreach ($locations as $loc)
                                <option value="{{ $loc->id }}" @selected(old('location_id') == $loc->id)>{{ $loc->warehouse?->code }} · {{ $loc->label() }}</option>
                            @endforeach
                        </select>
                    </x-field>
                </div>

                <div class="notice notice-err mt-3 hidden text-xs" data-scan-alert role="status"></div>

                <div class="table-wrap mt-3 max-h-72 overflow-y-auto rounded-lg border border-line-2">
                    <table class="table text-xs" data-no-sort>
                        <thead>
                            <tr>
                                <th>#</th>
                                <th>Barang</th>
                                <th>Barcode / SN Unik</th>
                                <th class="w-24">Jumlah</th>
                                <th class="w-24">UoM</th>
                                <th class="w-32">Harga / Satuan</th>
                                <th><span class="sr-only">Hapus</span></th>
                            </tr>
                        </thead>
                        <tbody data-batch-rows>
                            @foreach ($oldGrnRows as $idx => $row)
                                <tr data-batch-row>
                                    <td class="num text-muted" data-row-num>{{ $idx + 1 }}</td>
                                    <td class="min-w-44">
                                        <select name="items[{{ $idx }}][item_id]" class="input input-sm" data-batch-item required>
                                            @foreach ($items as $item)
                                                <option value="{{ $item->id }}" data-scanner="{{ $item->uses_barcode_scanner ? '1' : '0' }}" data-barcode="{{ $item->barcode }}" data-price="{{ (float) $item->standard_price }}" @selected(($row['item_id'] ?? '') == $item->id)>{{ $item->code }} — {{ $item->name }} ({{ $item->baseUom?->code }}){{ $item->uses_barcode_scanner ? ' [Scanner]' : '' }}</option>
                                            @endforeach
                                        </select>
                                    </td>
                                    <td class="min-w-40">
                                        <input type="text" name="items[{{ $idx }}][serial_number]" class="input input-sm font-mono uppercase" data-scan-input value="{{ $row['serial_number'] ?? '' }}" placeholder="Scan SN / opsional">
                                    </td>
                                    <td>
                                        <input type="number" name="items[{{ $idx }}][quantity]" step="0.001" min="0.001" class="input input-sm num" data-batch-qty value="{{ $row['quantity'] ?? '1' }}" required>
                                    </td>
                                    <td>
                                        <select name="items[{{ $idx }}][uom_id]" class="input input-sm">
                                            <option value="">Dasar</option>
                                            @foreach ($uoms as $uom)
                                                <option value="{{ $uom->id }}" @selected(($row['uom_id'] ?? '') == $uom->id)>{{ $uom->code }}</option>
                                            @endforeach
                                        </select>
                                    </td>
                                    <td>
                                        <input type="number" name="items[{{ $idx }}][unit_cost]" step="0.01" min="0" class="input input-sm num" data-batch-cost value="{{ $row['unit_cost'] ?? '' }}" placeholder="Standar">
                                    </td>
                                    <td class="text-right">
                                        <button type="button" class="btn btn-sm" data-remove-row title="Hapus baris">&times;</button>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <template data-row-template>
                    <tr data-batch-row>
                        <td class="num text-muted" data-row-num>1</td>
                        <td class="min-w-44">
                            <select name="items[__INDEX__][item_id]" class="input input-sm" data-batch-item required>
                                @foreach ($items as $item)
                                    <option value="{{ $item->id }}" data-scanner="{{ $item->uses_barcode_scanner ? '1' : '0' }}" data-barcode="{{ $item->barcode }}" data-price="{{ (float) $item->standard_price }}">{{ $item->code }} — {{ $item->name }} ({{ $item->baseUom?->code }}){{ $item->uses_barcode_scanner ? ' [Scanner]' : '' }}</option>
                                @endforeach
                            </select>
                        </td>
                        <td class="min-w-40">
                            <input type="text" name="items[__INDEX__][serial_number]" class="input input-sm font-mono uppercase" data-scan-input placeholder="Scan SN / opsional">
                        </td>
                        <td>
                            <input type="number" name="items[__INDEX__][quantity]" step="0.001" min="0.001" class="input input-sm num" data-batch-qty value="1" required>
                        </td>
                        <td>
                            <select name="items[__INDEX__][uom_id]" class="input input-sm">
                                <option value="">Dasar</option>
                                @foreach ($uoms as $uom)
                                    <option value="{{ $uom->id }}">{{ $uom->code }}</option>
                                @endforeach
                            </select>
                        </td>
                        <td>
                            <input type="number" name="items[__INDEX__][unit_cost]" step="0.01" min="0" class="input input-sm num" data-batch-cost placeholder="Standar">
                        </td>
                        <td class="text-right">
                            <button type="button" class="btn btn-sm" data-remove-row title="Hapus baris">&times;</button>
                        </td>
                    </tr>
                </template>

                <div class="mt-3 flex flex-wrap items-center justify-between gap-2">
                    <button type="button" class="btn" data-add-row><x-icon name="plus" class="size-4" />Tambah baris (maks 50)</button>
                    <div class="flex-1 min-w-52">
                        <input id="notes" name="notes" class="input input-sm" value="{{ old('notes') }}" placeholder="Catatan / No. Surat Jalan (opsional)" aria-label="Catatan GRN">
                    </div>
                </div>
                <div class="mt-4 flex justify-end gap-2"><button type="button" class="btn" data-close>Batal</button><button class="btn btn-primary">Posting barang masuk</button></div>
            </form>
        </dialog>

        @foreach ($openPos as $po)
            <dialog id="po-receive-{{ $po->id }}" class="box max-w-xl" aria-label="Terima barang PO">
                <form method="POST" action="{{ route('inventory.transactions.grn.po', $po) }}" class="p-5">
                    @csrf
                    <h2 class="text-base font-bold">Terima barang {{ $po->document_number }}</h2>
                    <p class="mt-1 text-[13px] text-muted">{{ $po->supplier?->name }} → {{ $po->warehouse?->name }}</p>
                    <div class="mt-4 grid gap-3">
                        <x-field name="movement_date" label="Tanggal terima">
                            <input name="movement_date" type="date" class="input" value="{{ today()->toDateString() }}" required>
                        </x-field>
                        @foreach ($po->items as $idx => $poItem)
                            @php $remainingBase = max(0, $poItem->base_quantity - $poItem->received_base_quantity); @endphp
                            @if ($remainingBase > 0)
                                <div class="grid items-center gap-2 rounded-lg border border-line-2 p-3 sm:grid-cols-[1fr_7rem_8.5rem]">
                                    <span class="text-xs font-medium">{{ $poItem->item?->name }}<span class="block text-muted">Sisa {{ number_format($remainingBase, 2, ',', '.') }} {{ $poItem->item?->baseUom?->code }}</span></span>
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
                    <div class="mt-4 flex justify-end gap-2"><button type="button" class="btn" data-close>Batal</button><button class="btn btn-primary">Terima barang PO</button></div>
                </form>
            </dialog>
        @endforeach
    @endif
</x-layouts.app>
