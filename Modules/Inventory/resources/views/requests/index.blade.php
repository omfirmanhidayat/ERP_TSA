@php
    $user = auth()->user();
    $canCreate = \App\Services\InventoryAccess::can($user, 'inventory.requests.create');
    $canApprove = \App\Services\InventoryAccess::can($user, 'inventory.requests.approve');
    $activeType = request()->query('type');
@endphp
<x-layouts.app title="Material & Purchase Request">
    <x-page-head title="Permintaan Barang" meta="Material Request (terhubung dari aplikasi Android trivo & web) serta Purchase Request dengan persetujuan bertingkat.">
        @if ($canCreate)
            <button type="button" class="btn btn-primary" data-open="inv-request"><x-icon name="plus" class="size-4" />Ajukan permintaan</button>
        @endif
    </x-page-head>

    <div class="panel">
        <nav class="tabs" aria-label="Jenis permintaan">
            <a href="{{ route('inventory.requests.index') }}" class="tab" @if (! $activeType) aria-current="page" @endif>Semua</a>
            <a href="{{ route('inventory.requests.index', ['type' => 'mr']) }}" class="tab" @if ($activeType === 'mr') aria-current="page" @endif>Material Request (MR)</a>
            <a href="{{ route('inventory.requests.index', ['type' => 'pr']) }}" class="tab" @if ($activeType === 'pr') aria-current="page" @endif>Purchase Request (PR)</a>
        </nav>

        <div class="table-wrap">
            <table class="table">
                <thead>
                    <tr>
                        <th>Permintaan</th>
                        <th>Pemohon &amp; Project</th>
                        <th>Barang Diminta</th>
                        <th>Status &amp; Approval</th>
                        <th><span class="sr-only">Tindakan</span></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($requests as $req)
                        @php
                            $canDecide = in_array($req->id, $pendingIds, true);
                            $badge = match ($req->status) {
                                'approved', 'fulfilled', 'converted' => 'bg-ok-soft text-ok',
                                'rejected' => 'bg-danger-soft text-danger',
                                default => 'bg-amber-soft text-amber-ink',
                            };
                        @endphp
                        <tr>
                            <td class="whitespace-nowrap">
                                <b class="num font-mono text-xs">{{ $req->document_number }}</b>
                                <span class="pill ml-1">{{ strtoupper($req->type) }}</span>
                                <span class="num block text-xs text-muted">{{ $req->request_date->translatedFormat('j M Y') }} · {{ $req->source === 'mobile' ? 'Mobile App' : 'Web' }}</span>
                            </td>
                            <td class="min-w-44">
                                <b>{{ $req->employee?->full_name ?? $req->requester?->name }}</b>
                                <span class="block text-xs text-muted">{{ collect([$req->project?->name, $req->warehouse?->name])->filter()->implode(' · ') ?: '–' }}</span>
                                @if ($req->notes)<span class="block max-w-64 truncate text-xs text-muted" title="{{ $req->notes }}">{{ $req->notes }}</span>@endif
                            </td>
                            <td class="min-w-52 text-xs">
                                <ul class="grid gap-0.5">
                                    @foreach ($req->items as $line)
                                        <li class="flex justify-between gap-2">
                                            <span>{{ $line->item?->name }}</span>
                                            <span class="num font-semibold whitespace-nowrap">{{ number_format($line->quantity, 2, ',', '.') }} {{ $line->uom?->code }}</span>
                                        </li>
                                    @endforeach
                                </ul>
                            </td>
                            <td class="min-w-44">
                                <span @class(['pill', $badge])>{{ \App\Models\InventoryRequest::STATUSES[$req->status] ?? $req->status }}</span>
                                <div class="mt-1 flex flex-wrap gap-1 text-[11px] text-muted">
                                    @foreach ($req->approvals as $step)
                                        <span>T{{ $step->level }} {{ $step->role_name }}: <b @class(['text-ok' => $step->status === 'approved', 'text-danger' => $step->status === 'rejected'])>{{ ucfirst($step->status) }}</b></span>@if (! $loop->last) · @endif
                                    @endforeach
                                </div>
                            </td>
                            <td class="text-right whitespace-nowrap">
                                @if ($canDecide)
                                    <form method="POST" action="{{ route('inventory.requests.decide', $req) }}" class="inline">
                                        @csrf
                                        <input type="hidden" name="decision" value="approve">
                                        <button class="btn btn-primary">Setujui</button>
                                    </form>
                                    <button type="button" class="btn btn-danger" data-open="reject-req-{{ $req->id }}">Tolak</button>
                                @elseif ($canApprove && $req->type === 'mr' && $req->status === 'approved')
                                    <button type="button" class="btn btn-primary" data-open="fulfill-req-{{ $req->id }}"><x-icon name="handover" class="size-4" />Serahkan</button>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="py-12! text-center text-muted">Belum ada permintaan barang.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($requests->hasPages())<div class="border-t border-line-2 px-4 py-3">{{ $requests->links() }}</div>@endif
    </div>

    @if ($canCreate)
        <dialog id="inv-request" class="box max-w-2xl" aria-label="Ajukan Permintaan Barang" @if ($errors->any() || request()->filled('project_id')) data-autoopen @endif>
            <form method="POST" action="{{ route('inventory.requests.store') }}" class="p-5">
                @csrf
                <h2 class="text-base font-bold">Ajukan permintaan barang</h2>
                <div class="mt-4 grid gap-3">
                    <div class="grid gap-3 sm:grid-cols-2">
                        <x-field name="type" label="Jenis permintaan">
                            <select id="type" name="type" class="input" required>
                                <option value="mr">Material Request (Teknisi / Project)</option>
                                <option value="pr">Purchase Request (Pembelian)</option>
                            </select>
                        </x-field>
                        <x-field name="request_date" label="Tanggal"><input id="request_date" name="request_date" type="date" class="input" value="{{ old('request_date', today()->toDateString()) }}" required></x-field>
                    </div>
                    <div class="grid gap-3 sm:grid-cols-2">
                        <x-field name="needed_date" label="Tanggal dibutuhkan" optional><input id="needed_date" name="needed_date" type="date" class="input" value="{{ old('needed_date') }}"></x-field>
                        <x-field name="warehouse_id" label="Gudang sumber/tujuan" optional>
                            <select id="warehouse_id" name="warehouse_id" class="input">
                                <option value="">Pilih gudang</option>
                                @foreach ($warehouses as $wh)
                                    <option value="{{ $wh->id }}" @selected(old('warehouse_id') == $wh->id)>{{ $wh->name }}</option>
                                @endforeach
                            </select>
                        </x-field>
                    </div>
                    <div class="grid gap-3 sm:grid-cols-2">
                        @if ($projects->isNotEmpty())
                        <x-field name="project_id" label="Project" optional>
                            <select id="project_id" name="project_id" class="input">
                                <option value="">— Opsional —</option>
                                @foreach ($projects as $project)
                                    <option value="{{ $project->id }}" @selected(old('project_id', request('project_id')) == $project->id)>{{ $project->code }} — {{ $project->name }}</option>
                                @endforeach
                            </select>
                        </x-field>
                        @endif
                        <x-field name="employee_id" label="Teknisi / Pemohon" optional>
                            <select id="employee_id" name="employee_id" class="input">
                                <option value="">Akun sendiri</option>
                                @foreach ($employees as $emp)
                                    <option value="{{ $emp->id }}" @selected(old('employee_id') == $emp->id)>{{ $emp->full_name }}</option>
                                @endforeach
                            </select>
                        </x-field>
                    </div>
                    <div class="grid gap-2">
                        <div class="flex items-center justify-between">
                            <span class="text-sm font-semibold">Daftar barang</span>
                            <button type="button" id="add-req-row" class="btn text-xs">+ Tambah baris</button>
                        </div>
                        <div id="req-items-wrap" class="grid gap-2">
                            <div class="grid gap-2 rounded-lg border border-line-2 p-2.5 sm:grid-cols-[1.5fr_0.8fr_0.9fr]">
                                <select name="items[0][item_id]" class="input text-xs" required>
                                    @foreach ($items as $item)
                                        <option value="{{ $item->id }}">{{ $item->code }} — {{ $item->name }} ({{ $item->baseUom?->code }})</option>
                                    @endforeach
                                </select>
                                <input type="number" step="0.001" min="0.001" name="items[0][quantity]" class="input num text-xs" placeholder="Qty" required>
                                <select name="items[0][uom_id]" class="input text-xs">
                                    <option value="">UoM Dasar</option>
                                    @foreach ($uoms as $uom)
                                        <option value="{{ $uom->id }}">{{ $uom->code }}</option>
                                    @endforeach
                                </select>
                            </div>
                        </div>
                    </div>
                    <x-field name="notes" label="Keperluan / Catatan" optional><textarea id="notes" name="notes" rows="2" class="input">{{ old('notes') }}</textarea></x-field>
                </div>
                <div class="mt-4 flex justify-end gap-2"><button type="button" class="btn" data-close>Batal</button><button class="btn btn-primary">Kirim permintaan</button></div>
            </form>
        </dialog>
    @endif

    @foreach ($requests as $req)
        @if (in_array($req->id, $pendingIds, true))
            <dialog id="reject-req-{{ $req->id }}" class="box" aria-label="Tolak permintaan">
                <form method="POST" action="{{ route('inventory.requests.decide', $req) }}" class="p-5">
                    @csrf
                    <input type="hidden" name="decision" value="reject">
                    <h2 class="text-base font-bold">Tolak {{ $req->document_number }}</h2>
                    <p class="mt-1 text-[13px] text-muted">{{ $req->employee?->full_name ?? $req->requester?->name }}</p>
                    <label class="label mt-4" for="reject-notes-{{ $req->id }}">Alasan penolakan</label>
                    <textarea id="reject-notes-{{ $req->id }}" name="notes" rows="3" required maxlength="255" class="input"></textarea>
                    <div class="mt-4 flex justify-end gap-2"><button type="button" class="btn" data-close>Batal</button><button class="btn btn-danger">Tolak permintaan</button></div>
                </form>
            </dialog>
        @endif

        @if ($canApprove && $req->type === 'mr' && $req->status === 'approved')
            <dialog id="fulfill-req-{{ $req->id }}" class="box max-w-xl" aria-label="Serahkan barang">
                <form method="POST" action="{{ route('inventory.requests.fulfill', $req) }}" class="p-5">
                    @csrf
                    <h2 class="text-base font-bold">Serahkan barang {{ $req->document_number }}</h2>
                    <p class="mt-1 text-[13px] text-muted">{{ $req->employee?->full_name ?? $req->requester?->name }}{{ $req->project ? ' · '.$req->project->name : '' }}</p>
                    <div class="mt-4 grid gap-3">
                        <div class="grid gap-2 sm:grid-cols-3">
                            <x-field name="warehouse_id" label="Gudang asal">
                                <select name="warehouse_id" class="input text-xs" required>
                                    @foreach ($warehouses as $wh)
                                        <option value="{{ $wh->id }}" @selected($req->warehouse_id === $wh->id)>{{ $wh->name }}</option>
                                    @endforeach
                                </select>
                            </x-field>
                            <x-field name="location_id" label="Rak / Bin" optional>
                                <select name="location_id" class="input text-xs">
                                    <option value="">Rak/Bin (opsional)</option>
                                    @foreach ($locations as $loc)
                                        <option value="{{ $loc->id }}">{{ $loc->warehouse?->code }} · {{ $loc->code }}</option>
                                    @endforeach
                                </select>
                            </x-field>
                            <x-field name="movement_date" label="Tanggal keluar">
                                <input type="date" name="movement_date" class="input text-xs" value="{{ today()->toDateString() }}" required>
                            </x-field>
                        </div>
                        <div class="grid gap-2 rounded-lg border border-line-2 p-3">
                            @foreach ($req->items as $line)
                                @php $left = max(0, $line->quantity - $line->fulfilled_quantity); @endphp
                                <div class="flex items-center justify-between gap-2 text-xs">
                                    <span class="font-medium">{{ $line->item?->name }} ({{ $line->uom?->code }})</span>
                                    <input type="number" step="0.001" min="0" max="{{ $left }}" name="quantities[{{ $line->id }}]" class="input num w-28 text-xs" value="{{ $left }}">
                                </div>
                            @endforeach
                        </div>
                    </div>
                    <div class="mt-4 flex justify-end gap-2"><button type="button" class="btn" data-close>Batal</button><button class="btn btn-primary">Keluarkan &amp; serahkan</button></div>
                </form>
            </dialog>
        @endif
    @endforeach

    <script>
        document.getElementById('add-req-row')?.addEventListener('click', () => {
            const wrap = document.getElementById('req-items-wrap');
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
