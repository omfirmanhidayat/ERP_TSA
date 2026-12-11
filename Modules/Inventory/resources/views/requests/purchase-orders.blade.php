@php $canApprove = \App\Services\InventoryAccess::can(auth()->user(), 'inventory.requests.approve'); @endphp
<x-layouts.app title="Purchase Order (PO)">
    <x-page-head title="Purchase Order (PO)" meta="Terbitkan Purchase Order ke supplier (dari Purchase Request disetujui atau manual), setujui PO, dan lanjutkan ke Barang Masuk (GRN)." />

    <div class="grid gap-3 lg:grid-cols-[minmax(0,1fr)_minmax(0,1.5fr)]">
        @if ($canApprove)
            <form method="POST" action="{{ route('inventory.purchase-orders.store') }}" class="panel h-fit">
                @csrf
                <div class="panel-head"><h2 class="panel-title">Buat Purchase Order</h2></div>
                <div class="grid gap-3 p-5">
                    @if ($approvedPrs->isNotEmpty())
                        <x-field name="request_id" label="Sumber dari PR Disetujui" optional>
                            <select id="request_id" name="request_id" class="input">
                                <option value="">— Buat PO Manual —</option>
                                @foreach ($approvedPrs as $pr)
                                    <option value="{{ $pr->id }}">{{ $pr->document_number }} ({{ $pr->items->count() }} item)</option>
                                @endforeach
                            </select>
                        </x-field>
                    @endif
                    <div class="grid gap-3 sm:grid-cols-2">
                        <x-field name="order_date" label="Tanggal PO"><input id="order_date" name="order_date" type="date" class="input" value="{{ today()->toDateString() }}" required></x-field>
                        <x-field name="expected_date" label="Estimasi Tiba" optional><input id="expected_date" name="expected_date" type="date" class="input"></x-field>
                    </div>
                    <div class="grid gap-3 sm:grid-cols-2">
                        <x-field name="supplier_id" label="Supplier">
                            <select id="supplier_id" name="supplier_id" class="input" required>
                                @foreach ($suppliers as $sup)
                                    <option value="{{ $sup->id }}">{{ $sup->name }}</option>
                                @endforeach
                            </select>
                        </x-field>
                        <x-field name="warehouse_id" label="Gudang Penerima">
                            <select id="warehouse_id" name="warehouse_id" class="input" required>
                                @foreach ($warehouses as $wh)
                                    <option value="{{ $wh->id }}">{{ $wh->name }}</option>
                                @endforeach
                            </select>
                        </x-field>
                    </div>
                    <x-field name="project_id" label="Project Terkait" optional>
                        <select id="project_id" name="project_id" class="input">
                            <option value="">— Umum —</option>
                            @foreach ($projects as $project)
                                <option value="{{ $project->id }}">{{ $project->name }}</option>
                            @endforeach
                        </select>
                    </x-field>
                    <div class="grid gap-2">
                        <div class="flex items-center justify-between">
                            <span class="text-sm font-medium">Item Pembelian</span>
                            <button type="button" id="add-po-row" class="btn text-xs">+ Tambah Baris</button>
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
                    <x-field name="notes" label="Catatan PO" optional><textarea id="notes" name="notes" rows="2" class="input"></textarea></x-field>
                </div>
                <div class="flex justify-end border-t border-line-2 px-5 py-3"><button class="btn btn-primary"><x-icon name="plus" class="size-4" />Buat Draf PO</button></div>
            </form>
        @endif

        <section class="panel">
            <div class="panel-head"><h2 class="panel-title">Daftar Purchase Order</h2></div>
            <div class="divide-y divide-line-2">
                @forelse ($orders as $po)
                    <div class="grid gap-2 p-4">
                        <div class="flex flex-wrap items-start justify-between gap-2">
                            <div>
                                <p class="font-mono text-xs font-semibold">{{ $po->document_number }} @if ($po->request) · PR {{ $po->request->document_number }} @endif</p>
                                <p class="text-sm font-medium">{{ $po->supplier?->name }} → {{ $po->warehouse?->name }}</p>
                                <p class="text-xs text-muted">{{ $po->order_date->format('d/m/Y') }} · Total: <strong>Rp {{ number_format($po->total_amount, 0, ',', '.') }}</strong></p>
                            </div>
                            <span class="pill">{{ \App\Models\InventoryPurchaseOrder::STATUSES[$po->status] ?? $po->status }}</span>
                        </div>
                        <div class="rounded-lg bg-mist px-3 py-2 text-xs">
                            @foreach ($po->items as $line)
                                <div class="flex justify-between gap-2">
                                    <span>{{ $line->item?->name }}</span>
                                    <span class="num">{{ number_format($line->quantity, 2, ',', '.') }} {{ $line->uom?->code }} × Rp {{ number_format($line->unit_price, 0, ',', '.') }} (Terima: {{ number_format($line->received_base_quantity, 2, ',', '.') }} {{ $line->item?->baseUom?->code }})</span>
                                </div>
                            @endforeach
                        </div>
                        <div class="flex flex-wrap justify-end gap-2">
                            @if ($canApprove && $po->status === 'draft')
                                <form method="POST" action="{{ route('inventory.purchase-orders.approve', $po) }}">
                                    @csrf
                                    <button class="btn btn-primary text-xs">Setujui PO</button>
                                </form>
                            @elseif ($po->isReceivable())
                                <a href="{{ route('inventory.transactions.grn') }}" class="btn text-xs">Proses Terima (GRN)</a>
                            @endif
                        </div>
                    </div>
                @empty
                    <div class="p-4 text-sm text-muted">Belum ada Purchase Order.</div>
                @endforelse
            </div>
            @if ($orders->hasPages())<div class="border-t border-line-2 px-4 py-3">{{ $orders->links() }}</div>@endif
        </section>
    </div>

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
