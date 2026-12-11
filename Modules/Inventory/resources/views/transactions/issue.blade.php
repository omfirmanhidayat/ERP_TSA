@php
    $canManage = \App\Services\InventoryAccess::can(auth()->user(), 'inventory.transactions.manage');
    $rupiah = fn ($v) => 'Rp '.number_format((float) $v, 0, ',', '.');
@endphp
<x-layouts.app title="Barang Keluar">
    <x-page-head title="Barang Keluar" meta="Keluarkan material dari gudang ke Project, Teknisi lapangan, atau Customer.">
        @if ($canManage)
            <button type="button" class="btn btn-primary" data-open="inv-issue"><x-icon name="plus" class="size-4" />Catat barang keluar</button>
        @endif
    </x-page-head>

    <section class="panel">
        <div class="panel-head">
            <h2 class="panel-title">Riwayat Barang Keluar</h2>
            <span class="num text-[13px] text-muted">{{ $movements->total() }} mutasi</span>
        </div>
        <div class="table-wrap">
            <table class="table">
                <thead>
                    <tr>
                        <th>Dokumen</th>
                        <th>Barang</th>
                        <th>Gudang</th>
                        <th>Project / Teknisi / Customer</th>
                        <th class="text-right">Qty Dasar</th>
                        <th class="text-right">Biaya HPP</th>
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
                            <td class="text-xs text-muted">{{ collect([$mov->project?->name, $mov->employee?->full_name, $mov->client?->name])->filter()->implode(' · ') ?: '–' }}</td>
                            <td class="num text-right font-semibold text-danger whitespace-nowrap">-{{ number_format($mov->base_qty, 2, ',', '.') }} {{ $mov->item?->baseUom?->code }}</td>
                            <td class="num text-right whitespace-nowrap">{{ $rupiah($mov->total_cost) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="py-12! text-center text-muted">Belum ada riwayat barang keluar.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($movements->hasPages())<div class="border-t border-line-2 px-4 py-3">{{ $movements->links() }}</div>@endif
    </section>

    @if ($canManage)
        <dialog id="inv-issue" class="box max-w-xl" aria-label="Catat Barang Keluar" @if ($errors->any()) data-autoopen @endif>
            <form method="POST" action="{{ route('inventory.transactions.issue.store') }}" class="p-5">
                @csrf
                <h2 class="text-base font-bold">Catat barang keluar</h2>
                <div class="mt-4 grid gap-3">
                    <div class="grid gap-3 sm:grid-cols-2">
                        <x-field name="movement_date" label="Tanggal keluar"><input id="movement_date" name="movement_date" type="date" class="input" value="{{ old('movement_date', today()->toDateString()) }}" required></x-field>
                        <x-field name="item_id" label="Barang">
                            <select id="item_id" name="item_id" class="input" required>
                                @foreach ($items as $item)
                                    <option value="{{ $item->id }}" @selected(old('item_id') == $item->id)>{{ $item->code }} — {{ $item->name }} ({{ $item->baseUom?->code }})</option>
                                @endforeach
                            </select>
                        </x-field>
                    </div>
                    <div class="grid gap-3 sm:grid-cols-2">
                        <x-field name="warehouse_id" label="Dari gudang">
                            <select id="warehouse_id" name="warehouse_id" class="input" required>
                                @foreach ($warehouses as $wh)
                                    <option value="{{ $wh->id }}" @selected(old('warehouse_id') == $wh->id)>{{ $wh->name }}</option>
                                @endforeach
                            </select>
                        </x-field>
                        <x-field name="location_id" label="Rak / Bin" optional>
                            <select id="location_id" name="location_id" class="input">
                                <option value="">Semua rak/bin di gudang</option>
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
                    <x-field name="project_id" label="Project" optional>
                        <select id="project_id" name="project_id" class="input">
                            <option value="">— Opsional —</option>
                            @foreach ($projects as $project)
                                <option value="{{ $project->id }}" @selected(old('project_id') == $project->id)>{{ $project->code }} — {{ $project->name }}</option>
                            @endforeach
                        </select>
                    </x-field>
                    <div class="grid gap-3 sm:grid-cols-2">
                        <x-field name="employee_id" label="Teknisi / Karyawan" optional>
                            <select id="employee_id" name="employee_id" class="input">
                                <option value="">— Opsional —</option>
                                @foreach ($employees as $emp)
                                    <option value="{{ $emp->id }}" @selected(old('employee_id') == $emp->id)>{{ $emp->full_name }}</option>
                                @endforeach
                            </select>
                        </x-field>
                        <x-field name="project_client_id" label="Customer / Client" optional>
                            <select id="project_client_id" name="project_client_id" class="input">
                                <option value="">— Opsional —</option>
                                @foreach ($clients as $client)
                                    <option value="{{ $client->id }}" @selected(old('project_client_id') == $client->id)>{{ $client->name }}</option>
                                @endforeach
                            </select>
                        </x-field>
                    </div>
                    <x-field name="notes" label="Catatan pengeluaran" optional><input id="notes" name="notes" class="input" value="{{ old('notes') }}"></x-field>
                </div>
                <div class="mt-4 flex justify-end gap-2"><button type="button" class="btn" data-close>Batal</button><button class="btn btn-primary">Posting barang keluar</button></div>
            </form>
        </dialog>
    @endif
</x-layouts.app>
