@php
    $user = auth()->user();
    $canCreate = \App\Services\InventoryAccess::can($user, 'inventory.requests.create');
    $canApprove = \App\Services\InventoryAccess::can($user, 'inventory.requests.approve');
@endphp
<x-layouts.app title="Material & Purchase Request">
    <x-page-head title="Permintaan Barang & Persetujuan" meta="Material Request (terhubung dari aplikasi Android trivo & web) serta Purchase Request dengan persetujuan bertingkat." />

    <div class="grid gap-3 lg:grid-cols-[minmax(0,1fr)_minmax(0,1.5fr)]">
        @if ($canCreate)
            <form method="POST" action="{{ route('inventory.requests.store') }}" class="panel h-fit">
                @csrf
                <div class="panel-head"><h2 class="panel-title">Ajukan Permintaan Baru</h2></div>
                <div class="grid gap-3 p-5">
                    <div class="grid gap-3 sm:grid-cols-2">
                        <x-field name="type" label="Jenis Permintaan">
                            <select id="type" name="type" class="input" required>
                                <option value="mr">Material Request (Teknisi / Project)</option>
                                <option value="pr">Purchase Request (Pembelian)</option>
                            </select>
                        </x-field>
                        <x-field name="request_date" label="Tanggal"><input id="request_date" name="request_date" type="date" class="input" value="{{ today()->toDateString() }}" required></x-field>
                    </div>
                    <div class="grid gap-3 sm:grid-cols-2">
                        <x-field name="needed_date" label="Tanggal Dibutuhkan" optional><input id="needed_date" name="needed_date" type="date" class="input"></x-field>
                        <x-field name="warehouse_id" label="Gudang Sumber/Tujuan" optional>
                            <select id="warehouse_id" name="warehouse_id" class="input">
                                <option value="">Pilih gudang</option>
                                @foreach ($warehouses as $wh)
                                    <option value="{{ $wh->id }}">{{ $wh->name }}</option>
                                @endforeach
                            </select>
                        </x-field>
                    </div>
                    <div class="grid gap-3 sm:grid-cols-2">
                        <x-field name="project_id" label="Project" optional>
                            <select id="project_id" name="project_id" class="input">
                                <option value="">— Opsional —</option>
                                @foreach ($projects as $project)
                                    <option value="{{ $project->id }}">{{ $project->code }} — {{ $project->name }}</option>
                                @endforeach
                            </select>
                        </x-field>
                        <x-field name="employee_id" label="Teknisi / Pemohon" optional>
                            <select id="employee_id" name="employee_id" class="input">
                                <option value="">Akun sendiri</option>
                                @foreach ($employees as $emp)
                                    <option value="{{ $emp->id }}">{{ $emp->full_name }}</option>
                                @endforeach
                            </select>
                        </x-field>
                    </div>

                    <div class="grid gap-2">
                        <div class="flex items-center justify-between">
                            <span class="text-sm font-medium">Daftar Barang</span>
                            <button type="button" id="add-req-row" class="btn text-xs">+ Tambah Baris</button>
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

                    <x-field name="notes" label="Keperluan / Catatan" optional><textarea id="notes" name="notes" rows="2" class="input"></textarea></x-field>
                </div>
                <div class="flex justify-end border-t border-line-2 px-5 py-3"><button class="btn btn-primary"><x-icon name="send" class="size-4" />Kirim Permintaan</button></div>
            </form>
        @endif

        <section class="panel">
            <div class="panel-head">
                <h2 class="panel-title">Daftar Permintaan ({{ $requests->total() }})</h2>
                <div class="flex gap-2">
                    <a href="{{ route('inventory.requests.index') }}" class="btn text-xs">Semua</a>
                    <a href="{{ route('inventory.requests.index', ['type' => 'mr']) }}" class="btn text-xs">MR</a>
                    <a href="{{ route('inventory.requests.index', ['type' => 'pr']) }}" class="btn text-xs">PR</a>
                </div>
            </div>
            <div class="divide-y divide-line-2">
                @forelse ($requests as $req)
                    @php
                        $canDecide = in_array($req->id, $pendingIds, true);
                        $badge = match ($req->status) {
                            'approved', 'fulfilled', 'converted' => 'bg-ok-soft text-ok',
                            'rejected' => 'bg-danger-soft text-danger',
                            default => 'bg-amber-soft text-amber-ink',
                        };
                    @endphp
                    <div class="grid gap-3 p-4">
                        <div class="flex flex-wrap items-start justify-between gap-2">
                            <div>
                                <p class="font-medium">
                                    <span class="font-mono text-xs">{{ $req->document_number }}</span> · {{ \App\Models\InventoryRequest::TYPES[$req->type] ?? $req->type }}
                                    <span class="pill ml-1">{{ $req->source === 'mobile' ? 'Mobile App' : 'Web' }}</span>
                                </p>
                                <p class="text-xs text-muted">{{ $req->request_date->format('d/m/Y') }} · Pemohon: {{ $req->employee?->full_name ?? $req->requester?->name }} @if ($req->project) · Project: {{ $req->project->name }} @endif</p>
                            </div>
                            <span @class(['pill', $badge])>{{ \App\Models\InventoryRequest::STATUSES[$req->status] ?? $req->status }}</span>
                        </div>

                        <div class="rounded-lg bg-mist px-3 py-2 text-xs">
                            <ul class="grid gap-1">
                                @foreach ($req->items as $line)
                                    <li class="flex justify-between gap-2">
                                        <span>{{ $line->item?->code }} — {{ $line->item?->name }}</span>
                                        <span class="num font-medium">{{ number_format($line->quantity, 2, ',', '.') }} {{ $line->uom?->code }} @if ($line->fulfilled_quantity > 0) (Diserahkan: {{ number_format($line->fulfilled_quantity, 2, ',', '.') }}) @endif</span>
                                    </li>
                                @endforeach
                            </ul>
                        </div>

                        <div class="flex flex-wrap gap-2 text-xs">
                            @foreach ($req->approvals as $step)
                                <span @class([
                                    'pill',
                                    'bg-ok-soft text-ok' => $step->status === 'approved',
                                    'bg-danger-soft text-danger' => $step->status === 'rejected',
                                    'bg-amber-soft text-amber-ink' => $step->status === 'pending' && $req->current_level === $step->level && $req->status === 'pending',
                                ])>
                                    Tahap {{ $step->level }} ({{ $step->role_name }}): {{ ucfirst($step->status) }}
                                    @if ($step->approver) · {{ $step->approver->name }} @endif
                                </span>
                            @endforeach
                        </div>

                        @if ($canDecide)
                            <form method="POST" action="{{ route('inventory.requests.decide', $req) }}" class="flex flex-wrap items-center gap-2">
                                @csrf
                                <input name="notes" class="input min-w-44 flex-1 text-xs" placeholder="Catatan persetujuan (opsional)">
                                <button name="decision" value="approve" class="btn btn-primary text-xs">Setujui Tahap {{ $req->current_level }}</button>
                                <button name="decision" value="reject" class="btn btn-danger text-xs">Tolak</button>
                            </form>
                        @endif

                        @if ($canApprove && $req->type === 'mr' && $req->status === 'approved')
                            <details class="rounded-lg border border-line-2 p-3">
                                <summary class="cursor-pointer text-xs font-semibold text-fiber-ink">Proses Barang Keluar / Serahkan ke Teknisi</summary>
                                <form method="POST" action="{{ route('inventory.requests.fulfill', $req) }}" class="mt-3 grid gap-2">
                                    @csrf
                                    <div class="grid gap-2 sm:grid-cols-3">
                                        <select name="warehouse_id" class="input text-xs" required>
                                            @foreach ($warehouses as $wh)
                                                <option value="{{ $wh->id }}" @selected($req->warehouse_id === $wh->id)>{{ $wh->name }}</option>
                                            @endforeach
                                        </select>
                                        <select name="location_id" class="input text-xs">
                                            <option value="">Rak/Bin (opsional)</option>
                                            @foreach ($locations as $loc)
                                                <option value="{{ $loc->id }}">{{ $loc->warehouse?->code }} · {{ $loc->code }}</option>
                                            @endforeach
                                        </select>
                                        <input type="date" name="movement_date" class="input text-xs" value="{{ today()->toDateString() }}" required>
                                    </div>
                                    @foreach ($req->items as $line)
                                        @php $left = max(0, $line->quantity - $line->fulfilled_quantity); @endphp
                                        <div class="flex items-center justify-between gap-2 text-xs">
                                            <span>{{ $line->item?->name }} ({{ $line->uom?->code }})</span>
                                            <input type="number" step="0.001" min="0" max="{{ $left }}" name="quantities[{{ $line->id }}]" class="input num w-28 text-xs" value="{{ $left }}">
                                        </div>
                                    @endforeach
                                    <div class="flex justify-end"><button class="btn btn-primary text-xs">Keluarkan & Serahkan Barang</button></div>
                                </form>
                            </details>
                        @endif
                    </div>
                @empty
                    <div class="p-4 text-sm text-muted">Belum ada permintaan barang.</div>
                @endforelse
            </div>
            @if ($requests->hasPages())<div class="border-t border-line-2 px-4 py-3">{{ $requests->links() }}</div>@endif
        </section>
    </div>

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
