@php
    $canApprove = \App\Services\InventoryAccess::can(auth()->user(), 'inventory.requests.approve');
    $rupiah = fn ($v) => 'Rp '.number_format((float) $v, 0, ',', '.');
@endphp
<x-layouts.app title="Purchase Order (PO)">
    <x-page-head title="Purchase Order (PO)" meta="Terbitkan Purchase Order ke supplier (dari Purchase Request disetujui atau manual), setujui PO, dan lanjutkan ke Barang Masuk (GRN).">
        @if ($canApprove)
            <button type="button" class="btn btn-primary" data-open="inv-po"><x-icon name="plus" class="size-4" />Buat Purchase Order</button>
        @endif
    </x-page-head>

    <section class="panel">
        <div class="panel-head">
            <h2 class="panel-title">Daftar Purchase Order</h2>
            <span class="num text-[13px] text-muted">{{ $orders->total() }} dokumen</span>
        </div>
        <div class="table-wrap">
            <table class="table">
                <thead>
                    <tr>
                        <th>Dokumen PO</th>
                        <th>Supplier &amp; Gudang</th>
                        <th>Item Pembelian</th>
                        <th class="text-right">Total Nilai</th>
                        <th>Status</th>
                        <th><span class="sr-only">Tindakan</span></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($orders as $po)
                        <tr>
                            <td class="whitespace-nowrap">
                                <b class="num font-mono text-xs">{{ $po->document_number }}</b>
                                <span class="num block text-xs text-muted">{{ $po->order_date->format('d/m/Y') }}{{ $po->request ? ' · PR '.$po->request->document_number : '' }}</span>
                            </td>
                            <td class="min-w-44">
                                <b>{{ $po->supplier?->name }}</b>
                                <span class="block text-xs text-muted">Tujuan: {{ $po->warehouse?->name }}</span>
                            </td>
                            <td class="min-w-52 text-xs">
                                <ul class="grid gap-0.5">
                                    @foreach ($po->items as $line)
                                        <li class="flex justify-between gap-2">
                                            <span>{{ $line->item?->name }}</span>
                                            <span class="num text-muted whitespace-nowrap">{{ number_format($line->quantity, 2, ',', '.') }} {{ $line->uom?->code }} (Terima: {{ number_format($line->received_base_quantity, 2, ',', '.') }})</span>
                                        </li>
                                    @endforeach
                                </ul>
                            </td>
                            <td class="num text-right font-semibold whitespace-nowrap">{{ $rupiah($po->total_amount) }}</td>
                            <td><span class="pill">{{ \App\Models\InventoryPurchaseOrder::STATUSES[$po->status] ?? $po->status }}</span></td>
                            <td class="text-right whitespace-nowrap">
                                @if ($canApprove && $po->status === 'draft')
                                    <form method="POST" action="{{ route('inventory.purchase-orders.approve', $po) }}" class="inline">
                                        @csrf
                                        <button class="btn btn-primary">Setujui PO</button>
                                    </form>
                                @elseif ($po->isReceivable())
                                    <a href="{{ route('inventory.transactions.grn') }}" class="btn">Proses GRN</a>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="py-12! text-center text-muted">Belum ada Purchase Order.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($orders->hasPages())<div class="border-t border-line-2 px-4 py-3">{{ $orders->links() }}</div>@endif
    </section>

    @if ($canApprove)
        <dialog id="inv-po" class="box max-w-2xl" aria-label="Buat Purchase Order" @if ($errors->any()) data-autoopen @endif>
            <form method="POST" action="{{ route('inventory.purchase-orders.store') }}" class="p-5">
                @csrf
                <h2 class="text-base font-bold">Buat Purchase Order (PO)</h2>
                <div class="mt-4 grid gap-3">
                    @if ($approvedPrs->isNotEmpty())
                        <x-field name="request_id" label="Sumber dari PR disetujui" optional>
                            <select id="request_id" name="request_id" class="input">
                                <option value="">— Buat PO manual —</option>
                                @foreach ($approvedPrs as $pr)
                                    <option value="{{ $pr->id }}" @selected(old('request_id') == $pr->id)>{{ $pr->document_number }} ({{ $pr->items->count() }} item)</option>
                                @endforeach
                            </select>
                        </x-field>
                    @endif
                    <div class="grid gap-3 sm:grid-cols-2">
                        <x-field name="order_date" label="Tanggal PO"><input id="order_date" name="order_date" type="date" class="input" value="{{ old('order_date', today()->toDateString()) }}" required></x-field>
                        <x-field name="expected_date" label="Estimasi tiba" optional><input id="expected_date" name="expected_date" type="date" class="input" value="{{ old('expected_date') }}"></x-field>
                    </div>
                    <div class="grid gap-3 sm:grid-cols-2">
                        <x-field name="supplier_id" label="Supplier">
                            <select id="supplier_id" name="supplier_id" class="input" required>
                                @foreach ($suppliers as $sup)
                                    <option value="{{ $sup->id }}" @selected(old('supplier_id') == $sup->id)>{{ $sup->name }}</option>
                                @endforeach
                            </select>
                        </x-field>
                        <x-field name="warehouse_id" label="Gudang penerima">
                            <select id="warehouse_id" name="warehouse_id" class="input" required>
                                @foreach ($warehouses as $wh)
                                    <option value="{{ $wh->id }}" @selected(old('warehouse_id') == $wh->id)>{{ $wh->name }}</option>
                                @endforeach
                            </select>
                        </x-field>
                    </div>
                    @if ($projects->isNotEmpty())
                    <x-field name="project_id" label="Project terkait" optional>
                        <select id="project_id" name="project_id" class="input">
                            <option value="">— Umum —</option>
                            @foreach ($projects as $project)
                                <option value="{{ $project->id }}" @selected(old('project_id') == $project->id)>{{ $project->name }}</option>
                            @endforeach
                        </select>
                    </x-field>
                    @endif
                    <div class="grid gap-2">
                        <div class="flex items-center justify-between">
                            <span class="text-sm font-semibold">Item pembelian</span>
                            <button type="button" id="add-po-row" class="btn text-xs">+ Tambah baris</button>
                        </div>
                        <div id="po-items-wrap" class="grid gap-2">
                            <div class="grid gap-2 rounded-lg border border-line-2 p-2.5 sm:grid-cols-[1.4fr_0.7fr_0.8fr_1fr]">
                                <select name="items[0][item_id]" class="input text-xs" required>
                                    @foreach ($items as $item)
                                        <option value="{{ $item->id }}">{{ $item->code }} — {{ $item->name }}</option>
                                    @endforeach
                                </select>
                                <input type="number" step="0.001" min="0.001" name="items[0][quantity]" class="input num text-xs" placeholder="Qty" required>
                                <select name="items[0][uom_id]" class="input text-xs">
                                    <option value="">UoM Dasar</option>
                                    @foreach ($uoms as $uom)
                                        <option value="{{ $uom->id }}">{{ $uom->code }}</option>
                                    @endforeach
                                </select>
                                <input type="number" step="0.01" min="0" name="items[0][unit_price]" class="input num text-xs" placeholder="Harga" required>
                            </div>
                        </div>
                    </div>
                    <x-field name="notes" label="Catatan PO" optional><textarea id="notes" name="notes" rows="2" class="input">{{ old('notes') }}</textarea></x-field>
                </div>
                <div class="mt-4 flex justify-end gap-2"><button type="button" class="btn" data-close>Batal</button><button class="btn btn-primary">Buat draf PO</button></div>
            </form>
        </dialog>
    @endif

    <script>
        document.getElementById('add-po-row')?.addEventListener('click', () => {
            const wrap = document.getElementById('po-items-wrap');
            if (!wrap) return;
            const index = wrap.children.length;
            const clone = wrap.children[0].cloneNode(true);
            clone.querySelectorAll('select, input').forEach((el) => {
                el.name = el.name.replace(/\[\d+\]/, `[${index}]`);
                if (el.tagName === 'INPUT') el.value = '';
            });
            wrap.appendChild(clone);
        });
    </script>
</x-layouts.app>
