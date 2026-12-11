@php $canManage = \App\Services\InventoryAccess::can(auth()->user(), 'inventory.transactions.manage'); @endphp
<x-layouts.app title="Barang Keluar">
    <x-page-head title="Barang Keluar" meta="Keluarkan material dari gudang ke Project, Teknisi lapangan, atau Customer." />

    <div class="grid gap-3 lg:grid-cols-[minmax(0,1fr)_minmax(0,1.6fr)]">
        @if ($canManage)
            <form method="POST" action="{{ route('inventory.transactions.issue.store') }}" class="panel h-fit">
                @csrf
                <div class="panel-head"><h2 class="panel-title">Catat Barang Keluar</h2></div>
                <div class="grid gap-3 p-5">
                    <x-field name="movement_date" label="Tanggal Keluar"><input id="movement_date" name="movement_date" type="date" class="input" value="{{ old('movement_date', today()->toDateString()) }}" required></x-field>
                    <x-field name="item_id" label="Barang">
                        <select id="item_id" name="item_id" class="input" required>
                            @foreach ($items as $item)
                                <option value="{{ $item->id }}">{{ $item->code }} — {{ $item->name }} ({{ $item->baseUom?->code }})</option>
                            @endforeach
                        </select>
                    </x-field>
                    <div class="grid gap-3 sm:grid-cols-2">
                        <x-field name="warehouse_id" label="Dari Gudang">
                            <select id="warehouse_id" name="warehouse_id" class="input" required>
                                @foreach ($warehouses as $wh)
                                    <option value="{{ $wh->id }}">{{ $wh->name }}</option>
                                @endforeach
                            </select>
                        </x-field>
                        <x-field name="location_id" label="Rak / Bin" optional>
                            <select id="location_id" name="location_id" class="input">
                                <option value="">Semua rak/bin di gudang</option>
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
                    <x-field name="project_id" label="Project" optional>
                        <select id="project_id" name="project_id" class="input">
                            <option value="">— Opsional —</option>
                            @foreach ($projects as $project)
                                <option value="{{ $project->id }}">{{ $project->code }} — {{ $project->name }}</option>
                            @endforeach
                        </select>
                    </x-field>
                    <div class="grid gap-3 sm:grid-cols-2">
                        <x-field name="employee_id" label="Teknisi / Karyawan" optional>
                            <select id="employee_id" name="employee_id" class="input">
                                <option value="">— Opsional —</option>
                                @foreach ($employees as $emp)
                                    <option value="{{ $emp->id }}">{{ $emp->full_name }}</option>
                                @endforeach
                            </select>
                        </x-field>
                        <x-field name="project_client_id" label="Customer / Client" optional>
                            <select id="project_client_id" name="project_client_id" class="input">
                                <option value="">— Opsional —</option>
                                @foreach ($clients as $client)
                                    <option value="{{ $client->id }}">{{ $client->name }}</option>
                                @endforeach
                            </select>
                        </x-field>
                    </div>
                    <x-field name="notes" label="Catatan Pengeluaran" optional><input id="notes" name="notes" class="input"></x-field>
                </div>
                <div class="flex justify-end border-t border-line-2 px-5 py-3"><button class="btn btn-primary"><x-icon name="arrow-out" class="size-4" />Posting Barang Keluar</button></div>
            </form>
        @endif

        <section class="panel">
            <div class="panel-head"><h2 class="panel-title">Riwayat Barang Keluar</h2></div>
            <div class="table-wrap">
                <table class="table">
                    <thead><tr><th>Tanggal</th><th>Dokumen</th><th>Barang</th><th>Gudang</th><th>Project / Teknisi / Customer</th><th class="text-right">Qty Dasar</th><th class="text-right">Biaya HPP</th></tr></thead>
                    <tbody>
                        @forelse ($movements as $mov)
                            <tr>
                                <td class="whitespace-nowrap">{{ $mov->movement_date->format('d/m/Y') }}</td>
                                <td class="font-mono text-xs">{{ $mov->document_number }}</td>
                                <td>{{ $mov->item?->name }}</td>
                                <td class="text-xs">{{ $mov->warehouse?->name }}</td>
                                <td class="text-xs text-muted">{{ collect([$mov->project?->name, $mov->employee?->full_name, $mov->client?->name])->filter()->implode(' · ') ?: '—' }}</td>
                                <td class="num text-right font-semibold text-danger">-{{ number_format($mov->base_qty, 2, ',', '.') }} {{ $mov->item?->baseUom?->code }}</td>
                                <td class="num text-right">Rp {{ number_format($mov->total_cost, 0, ',', '.') }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="7" class="text-center text-muted">Belum ada riwayat barang keluar.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if ($movements->hasPages())<div class="border-t border-line-2 px-4 py-3">{{ $movements->links() }}</div>@endif
        </section>
    </div>
</x-layouts.app>
