@php $canManage = \App\Services\InventoryAccess::can(auth()->user(), 'inventory.transactions.manage'); @endphp
<x-layouts.app title="Retur Barang">
    <x-page-head title="Retur Barang" meta="Catat pengembalian barang rusak/salah kirim ke Supplier maupun pengembalian material sisa dari lapangan/project." />

    <div class="grid gap-3 lg:grid-cols-[minmax(0,1fr)_minmax(0,1.5fr)]">
        @if ($canManage)
            <form method="POST" action="{{ route('inventory.transactions.return.store') }}" class="panel h-fit">
                @csrf
                <div class="panel-head"><h2 class="panel-title">Catat Retur</h2></div>
                <div class="grid gap-3 p-5">
                    <div class="grid gap-3 sm:grid-cols-2">
                        <x-field name="return_kind" label="Jenis Retur">
                            <select id="return_kind" name="return_kind" class="input" required>
                                <option value="field">Retur dari Lapangan / Project (Masuk Stok)</option>
                                <option value="supplier">Retur ke Supplier (Keluar Stok)</option>
                            </select>
                        </x-field>
                        <x-field name="movement_date" label="Tanggal Retur"><input id="movement_date" name="movement_date" type="date" class="input" value="{{ today()->toDateString() }}" required></x-field>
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
                    <div class="grid gap-3 sm:grid-cols-3">
                        <x-field name="supplier_id" label="Supplier (untuk retur supplier)" optional>
                            <select id="supplier_id" name="supplier_id" class="input">
                                <option value="">— Pilih —</option>
                                @foreach ($suppliers as $sup)
                                    <option value="{{ $sup->id }}">{{ $sup->name }}</option>
                                @endforeach
                            </select>
                        </x-field>
                        <x-field name="project_id" label="Project (retur lapangan)" optional>
                            <select id="project_id" name="project_id" class="input">
                                <option value="">— Pilih —</option>
                                @foreach ($projects as $project)
                                    <option value="{{ $project->id }}">{{ $project->name }}</option>
                                @endforeach
                            </select>
                        </x-field>
                        <x-field name="employee_id" label="Teknisi" optional>
                            <select id="employee_id" name="employee_id" class="input">
                                <option value="">— Pilih —</option>
                                @foreach ($employees as $emp)
                                    <option value="{{ $emp->id }}">{{ $emp->full_name }}</option>
                                @endforeach
                            </select>
                        </x-field>
                    </div>
                    <x-field name="notes" label="Alasan / Keterangan" optional><input id="notes" name="notes" class="input"></x-field>
                </div>
                <div class="flex justify-end border-t border-line-2 px-5 py-3"><button class="btn btn-primary"><x-icon name="check" class="size-4" />Simpan Retur</button></div>
            </form>
        @endif

        <section class="panel">
            <div class="panel-head"><h2 class="panel-title">Riwayat Retur</h2></div>
            <div class="table-wrap">
                <table class="table">
                    <thead><tr><th>Tanggal</th><th>Dokumen</th><th>Jenis</th><th>Barang</th><th>Pihak Terkait</th><th class="text-right">Qty</th></tr></thead>
                    <tbody>
                        @forelse ($movements as $mov)
                            <tr>
                                <td>{{ $mov->movement_date->format('d/m/Y') }}</td>
                                <td class="font-mono text-xs">{{ $mov->document_number }}</td>
                                <td><span class="pill">{{ \App\Models\InventoryMovement::TYPES[$mov->transaction_type] ?? $mov->transaction_type }}</span></td>
                                <td>{{ $mov->item?->name }}</td>
                                <td class="text-xs text-muted">{{ collect([$mov->supplier?->name, $mov->project?->name, $mov->employee?->full_name])->filter()->implode(' · ') ?: '—' }}</td>
                                <td @class(['num text-right font-semibold', 'text-ok' => $mov->signed_qty > 0, 'text-danger' => $mov->signed_qty < 0])>{{ $mov->signed_qty > 0 ? '+' : '' }}{{ number_format($mov->signed_qty, 2, ',', '.') }} {{ $mov->item?->baseUom?->code }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="text-center text-muted">Belum ada transaksi retur.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if ($movements->hasPages())<div class="border-t border-line-2 px-4 py-3">{{ $movements->links() }}</div>@endif
        </section>
    </div>
</x-layouts.app>
