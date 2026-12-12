@php $canManage = \App\Services\InventoryAccess::can(auth()->user(), 'inventory.transactions.manage'); @endphp
<x-layouts.app title="Retur Barang">
    <x-page-head title="Retur Barang" meta="Catat pengembalian barang rusak/salah kirim ke Supplier maupun pengembalian material sisa dari lapangan/project.">
        @if ($canManage)
            <button type="button" class="btn btn-primary" data-open="inv-return"><x-icon name="plus" class="size-4" />Catat retur</button>
        @endif
    </x-page-head>

    <section class="panel">
        <div class="panel-head">
            <h2 class="panel-title">Riwayat Retur Barang</h2>
            <span class="num text-[13px] text-muted">{{ $movements->total() }} mutasi</span>
        </div>
        <div class="table-wrap">
            <table class="table">
                <thead>
                    <tr>
                        <th>Dokumen</th>
                        <th>Jenis</th>
                        <th>Barang</th>
                        <th>Pihak Terkait</th>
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
                            <td><span class="pill">{{ \App\Models\InventoryMovement::TYPES[$mov->transaction_type] ?? $mov->transaction_type }}</span></td>
                            <td class="min-w-44"><b>{{ $mov->item?->name }}</b><span class="num block font-mono text-xs text-muted">{{ $mov->item?->code }}</span></td>
                            <td class="text-xs text-muted">{{ collect([$mov->supplier?->name, $mov->project?->name, $mov->employee?->full_name])->filter()->implode(' · ') ?: '–' }}</td>
                            <td @class(['num text-right font-semibold whitespace-nowrap', 'text-ok' => $mov->signed_qty > 0, 'text-danger' => $mov->signed_qty < 0])>{{ $mov->signed_qty > 0 ? '+' : '' }}{{ number_format($mov->signed_qty, 2, ',', '.') }} {{ $mov->item?->baseUom?->code }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="py-12! text-center text-muted">Belum ada transaksi retur.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($movements->hasPages())<div class="border-t border-line-2 px-4 py-3">{{ $movements->links() }}</div>@endif
    </section>

    @if ($canManage)
        <dialog id="inv-return" class="box max-w-xl" aria-label="Catat Retur Barang" @if ($errors->any()) data-autoopen @endif>
            <form method="POST" action="{{ route('inventory.transactions.return.store') }}" class="p-5">
                @csrf
                <h2 class="text-base font-bold">Catat retur barang</h2>
                <div class="mt-4 grid gap-3">
                    <div class="grid gap-3 sm:grid-cols-2">
                        <x-field name="return_kind" label="Jenis retur">
                            <select id="return_kind" name="return_kind" class="input" required>
                                <option value="field" @selected(old('return_kind') === 'field')>Retur dari Lapangan / Project (Masuk Stok)</option>
                                <option value="supplier" @selected(old('return_kind') === 'supplier')>Retur ke Supplier (Keluar Stok)</option>
                            </select>
                        </x-field>
                        <x-field name="movement_date" label="Tanggal retur"><input id="movement_date" name="movement_date" type="date" class="input" value="{{ old('movement_date', today()->toDateString()) }}" required></x-field>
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
                    <div class="grid gap-3 sm:grid-cols-3">
                        <x-field name="supplier_id" label="Supplier" optional>
                            <select id="supplier_id" name="supplier_id" class="input">
                                <option value="">— Pilih —</option>
                                @foreach ($suppliers as $sup)
                                    <option value="{{ $sup->id }}" @selected(old('supplier_id') == $sup->id)>{{ $sup->name }}</option>
                                @endforeach
                            </select>
                        </x-field>
                        @if ($projects->isNotEmpty())
                        <x-field name="project_id" label="Project" optional>
                            <select id="project_id" name="project_id" class="input">
                                <option value="">— Pilih —</option>
                                @foreach ($projects as $project)
                                    <option value="{{ $project->id }}" @selected(old('project_id') == $project->id)>{{ $project->name }}</option>
                                @endforeach
                            </select>
                        </x-field>
                        @endif
                        <x-field name="employee_id" label="Teknisi" optional>
                            <select id="employee_id" name="employee_id" class="input">
                                <option value="">— Pilih —</option>
                                @foreach ($employees as $emp)
                                    <option value="{{ $emp->id }}" @selected(old('employee_id') == $emp->id)>{{ $emp->full_name }}</option>
                                @endforeach
                            </select>
                        </x-field>
                    </div>
                    <x-field name="notes" label="Alasan / Keterangan" optional><input id="notes" name="notes" class="input" value="{{ old('notes') }}"></x-field>
                </div>
                <div class="mt-4 flex justify-end gap-2"><button type="button" class="btn" data-close>Batal</button><button class="btn btn-primary">Simpan retur</button></div>
            </form>
        </dialog>
    @endif
</x-layouts.app>
