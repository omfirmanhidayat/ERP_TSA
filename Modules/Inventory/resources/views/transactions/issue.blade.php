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
        @php
            $oldIssueRows = old('items');
            if (! is_array($oldIssueRows) || $oldIssueRows === []) {
                $oldIssueRows = [[
                    'item_id' => $items->first()?->id ?? '',
                    'quantity' => '1',
                    'uom_id' => '',
                    'serial_number' => '',
                ]];
            }
        @endphp
        <dialog id="inv-issue" class="box max-w-4xl" aria-label="Catat Barang Keluar" @if ($errors->any()) data-autoopen @endif>
            <form method="POST" action="{{ route('inventory.transactions.issue.store') }}" class="p-5" data-inv-batch="issue" data-max-rows="50">
                @csrf
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <h2 class="text-base font-bold">Catat barang keluar (hingga 50 baris)</h2>
                    <span class="pill num" data-row-counter>{{ count($oldIssueRows) }} / 50 baris</span>
                </div>
                <div class="mt-4 grid gap-3 sm:grid-cols-3">
                    <x-field name="movement_date" label="Tanggal keluar"><input id="movement_date" name="movement_date" type="date" class="input" value="{{ old('movement_date', today()->toDateString()) }}" required></x-field>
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
                    @if ($projects->isNotEmpty())
                    <x-field name="project_id" label="Project" optional>
                        <select id="project_id" name="project_id" class="input">
                            <option value="">— Opsional —</option>
                            @foreach ($projects as $project)
                                <option value="{{ $project->id }}" @selected(old('project_id') == $project->id)>{{ $project->code }} — {{ $project->name }}</option>
                            @endforeach
                        </select>
                    </x-field>
                    @if ($projectAreas->isNotEmpty())
                        <x-field name="project_area_id" label="Area / segmen ODN" optional hint="Isi untuk kabel dan material yang dipasang di cluster atau segmen tertentu.">
                            <select id="project_area_id" name="project_area_id" class="input" data-project-areas>
                                <option value="">— Opsional —</option>
                                @foreach ($projectAreas as $area)
                                    <option value="{{ $area->id }}" data-project="{{ $area->project_id }}" @selected(old('project_area_id') == $area->id)>{{ $area->code }} — {{ $area->name }}</option>
                                @endforeach
                            </select>
                        </x-field>
                    @endif
                    @endif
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

                <div class="table-wrap mt-3 max-h-72 overflow-y-auto rounded-lg border border-line-2">
                    <table class="table text-xs" data-no-sort>
                        <thead>
                            <tr>
                                <th>#</th>
                                <th>Barang</th>
                                <th class="w-24">Jumlah</th>
                                <th class="w-24">UoM</th>
                                <th>Serial Number (opsional)</th>
                                <th><span class="sr-only">Hapus</span></th>
                            </tr>
                        </thead>
                        <tbody data-batch-rows>
                            @foreach ($oldIssueRows as $idx => $row)
                                <tr data-batch-row>
                                    <td class="num text-muted" data-row-num>{{ $idx + 1 }}</td>
                                    <td class="min-w-44">
                                        <select name="items[{{ $idx }}][item_id]" class="input input-sm" data-batch-item required>
                                            @foreach ($items as $item)
                                                <option value="{{ $item->id }}" @selected(($row['item_id'] ?? '') == $item->id)>{{ $item->code }} — {{ $item->name }} ({{ $item->baseUom?->code }})</option>
                                            @endforeach
                                        </select>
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
                                    <td class="min-w-40">
                                        <input type="text" name="items[{{ $idx }}][serial_number]" class="input input-sm font-mono uppercase" value="{{ $row['serial_number'] ?? '' }}" placeholder="SN (jika dilacak)">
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
                                    <option value="{{ $item->id }}">{{ $item->code }} — {{ $item->name }} ({{ $item->baseUom?->code }})</option>
                                @endforeach
                            </select>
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
                        <td class="min-w-40">
                            <input type="text" name="items[__INDEX__][serial_number]" class="input input-sm font-mono uppercase" placeholder="SN (jika dilacak)">
                        </td>
                        <td class="text-right">
                            <button type="button" class="btn btn-sm" data-remove-row title="Hapus baris">&times;</button>
                        </td>
                    </tr>
                </template>

                <div class="mt-3 flex flex-wrap items-center justify-between gap-2">
                    <button type="button" class="btn" data-add-row><x-icon name="plus" class="size-4" />Tambah baris (maks 50)</button>
                    <div class="flex-1 min-w-52">
                        <input id="notes" name="notes" class="input input-sm" value="{{ old('notes') }}" placeholder="Catatan pengeluaran (opsional)" aria-label="Catatan pengeluaran">
                    </div>
                </div>
                <div class="mt-4 flex justify-end gap-2"><button type="button" class="btn" data-close>Batal</button><button class="btn btn-primary">Posting barang keluar</button></div>
            </form>
        </dialog>
    @endif
</x-layouts.app>
