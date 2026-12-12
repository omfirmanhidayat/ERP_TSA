@php
    $number = fn ($value) => rtrim(rtrim(number_format((float) $value, 3, ',', '.'), '0'), ',');
    $canRequest = auth()->user()->can('inventory.requests.create');
@endphp
@if ($access['materials'])
    <section class="panel mb-4">
        <div class="panel-head">
            <div>
                <h2 class="panel-title">Pemakaian material</h2>
                <p class="text-xs text-muted">Barang keluar ke project dikurangi retur lapangan, diambil dari Inventory. BOQ dari baris RAB yang ditautkan ke barang.</p>
            </div>
            <div class="flex flex-wrap gap-2">
                @if (auth()->user()->can('inventory.reports.view'))
                    <a class="btn" href="{{ route('inventory.reports.usage', ['project_id' => $project->id]) }}"><x-icon name="report" class="size-4" />Laporan pemakaian</a>
                @endif
                @if ($canRequest && in_array($project->status, \App\Models\Project::OPEN, true))
                    <a class="btn btn-primary" href="{{ route('inventory.requests.index', ['project_id' => $project->id]) }}"><x-icon name="plus" class="size-4" />Minta material</a>
                @endif
            </div>
        </div>
        <div class="table-wrap"><table class="table">
            <thead><tr><th>Barang</th><th class="text-right">Keluar</th><th class="text-right">Retur</th><th class="text-right">Terpakai</th><th class="text-right">BOQ</th><th class="text-right">Sisa BOQ</th><th class="text-right">Nilai</th></tr></thead>
            <tbody>
                @forelse ($materials as $item)
                    @php($over = $item->planned !== null && $item->net > $item->planned)
                    <tr>
                        <td><span class="font-semibold">{{ $item->name }}</span><span class="num block text-xs text-muted">{{ $item->code }}</span></td>
                        <td class="num text-right whitespace-nowrap">{{ $number($item->issued) }} {{ $item->unit }}</td>
                        <td class="num text-right whitespace-nowrap">{{ $number($item->returned) }}</td>
                        <td class="num text-right font-semibold whitespace-nowrap">{{ $number($item->net) }} {{ $item->unit }}</td>
                        <td class="num text-right whitespace-nowrap">{{ $item->planned === null ? '—' : $number($item->planned) }}</td>
                        <td @class(['num text-right whitespace-nowrap', 'font-semibold text-danger' => $over])>{{ $item->planned === null ? '—' : $number($item->planned - $item->net) }}</td>
                        <td class="num text-right whitespace-nowrap">{{ $money($item->cost) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="py-8! text-center text-muted">Belum ada material yang keluar ke project ini.</td></tr>
                @endforelse
            </tbody>
        </table></div>
    </section>

    <section class="panel mb-4">
        <div class="panel-head"><h2 class="panel-title">Permintaan material terbaru</h2><a class="btn" href="{{ route('inventory.requests.index') }}">Semua permintaan</a></div>
        <div class="table-wrap"><table class="table">
            <thead><tr><th>Dokumen</th><th>Tanggal</th><th>Dibutuhkan</th><th class="text-right">Baris</th><th>Status</th></tr></thead>
            <tbody>
                @forelse ($materialRequests as $materialRequest)
                    <tr>
                        <td><span class="num font-semibold">{{ $materialRequest->document_number }}</span><span class="block text-xs text-muted">{{ \App\Models\InventoryRequest::TYPES[$materialRequest->type] ?? $materialRequest->type }}</span></td>
                        <td class="whitespace-nowrap">{{ $materialRequest->request_date?->translatedFormat('j M Y') ?? $materialRequest->request_date }}</td>
                        <td class="whitespace-nowrap">{{ $materialRequest->needed_date?->translatedFormat('j M Y') ?? '—' }}</td>
                        <td class="num text-right">{{ $materialRequest->items->count() }}</td>
                        <td>{{ \App\Models\InventoryRequest::STATUSES[$materialRequest->status] ?? $materialRequest->status }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="py-8! text-center text-muted">Belum ada permintaan material untuk project ini.</td></tr>
                @endforelse
            </tbody>
        </table></div>
    </section>
@endif
@isset($movements)
    <section class="panel">
        <div class="panel-head">
            <h2 class="panel-title">Mutasi nilai persediaan</h2>
            @can('accounting.adjustments.edit')
                <a class="btn btn-primary" href="{{ route('accounting.section', ['inventory', 'project_id' => $project->id]) }}"><x-icon name="plus" class="size-4" />Catat Persediaan</a>
            @endcan
        </div>
        <div class="table-wrap"><table class="table">
            <thead><tr><th>Tanggal</th><th>Transaksi</th><th>Akun persediaan</th><th class="text-right">Masuk</th><th class="text-right">Keluar</th></tr></thead>
            <tbody>
                @forelse ($movements as $movement)
                    <tr><td class="whitespace-nowrap">{{ $movement->date }}</td><td>{{ $movement->description }}</td><td>{{ $movement->code }} · {{ $movement->name }}</td><td class="num text-right">{{ $money($movement->debit) }}</td><td class="num text-right">{{ $money($movement->credit) }}</td></tr>
                @empty
                    <tr><td colspan="5" class="text-muted">Belum ada mutasi persediaan yang diposting ke project ini.</td></tr>
                @endforelse
            </tbody>
        </table></div>
        @if ($movements->hasPages())<div class="p-4">{{ $movements->links() }}</div>@endif
    </section>
@endisset
