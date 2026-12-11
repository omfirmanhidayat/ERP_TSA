@php
    $user = auth()->user();
    $canApprove = \App\Services\InventoryAccess::can($user, 'inventory.requests.approve');
    $canCreate = \App\Services\InventoryAccess::can($user, 'inventory.requests.create');
    $canTx = \App\Services\InventoryAccess::can($user, 'inventory.transactions.manage');
    $canReports = \App\Services\InventoryAccess::can($user, 'inventory.reports.view');
@endphp
<x-layouts.app title="Overview">
    <x-page-head title="Inventory" meta="Pantau stok gudang, permintaan barang teknisi (web & aplikasi mobile), valuasi {{ strtoupper($overview['valuation_method']) }}, dan mutasi persediaan.">
        <a href="{{ route('inventory.guide') }}" class="btn"><x-icon name="flow" class="size-4" />Alur proses</a>
        @if ($canCreate)
            <a href="{{ route('inventory.requests.index') }}" class="btn btn-primary"><x-icon name="plus" class="size-4" />Ajukan permintaan barang</a>
        @endif
    </x-page-head>

    <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
        <x-stat label="SKU Aktif" icon="box" :value="$overview['sku_count']" :href="\App\Services\InventoryAccess::can($user, 'inventory.master.view') ? route('inventory.master.items') : null" :order="0">Master item terdaftar</x-stat>
        <x-stat label="Total Qty Gudang" icon="grid" :value="$overview['total_qty']" :href="$canReports ? route('inventory.reports.current-stock') : null" :order="1">Semua satuan dasar</x-stat>
        <x-stat label="Nilai Persediaan ({{ strtoupper($overview['valuation_method']) }})" icon="bank" prefix="Rp" :value="$overview['valuation_total']" :href="$canReports ? route('inventory.reports.valuation') : null" :order="2">FIFO Rp {{ number_format($overview['total_fifo'], 0, ',', '.') }}</x-stat>
        <x-stat label="Stok Minimum / Reorder" icon="warn" :value="$overview['low_stock_count']" :alert="$overview['low_stock_count'] > 0" :href="$canReports ? route('inventory.reports.reorder-alerts') : null" :order="3">{{ $overview['pending_requests'] }} permintaan menunggu · {{ $overview['open_po'] }} PO aktif</x-stat>
    </div>

    <div class="mt-3 grid gap-3 lg:grid-cols-2">
        <section class="panel">
            <div class="panel-head">
                <h2 class="panel-title">Antrean Persetujuan & Pemenuhan</h2>
                <a href="{{ route('inventory.requests.index') }}" class="link text-xs font-medium">Lihat semua</a>
            </div>
            @if ($pendingApprovals->isNotEmpty())
                <div class="divide-y divide-line-2">
                    @foreach ($pendingApprovals->take(6) as $req)
                        <div class="flex flex-wrap items-center justify-between gap-2 px-4 py-3 text-sm">
                            <div class="min-w-0">
                                <p class="font-medium">{{ $req->document_number }} · {{ strtoupper($req->type) }} <span class="pill ml-1">{{ $req->source === 'mobile' ? 'Mobile' : 'Web' }}</span></p>
                                <p class="text-xs text-muted">{{ $req->employee?->full_name ?? $req->requester?->name }} @if ($req->project) · {{ $req->project->name }} @endif · Tahap {{ $req->current_level }}/{{ $req->max_level }}</p>
                            </div>
                            <a href="{{ route('inventory.requests.index') }}" class="btn">Tinjau</a>
                        </div>
                    @endforeach
                </div>
            @else
                <div class="p-4 text-sm text-muted">Tidak ada permintaan yang menunggu persetujuan Anda saat ini. @if ($overview['approved_mr_waiting'] > 0 && $canTx) Ada <strong>{{ $overview['approved_mr_waiting'] }}</strong> MR siap dikeluarkan gudang. @endif</div>
            @endif
        </section>

        <section class="panel">
            <div class="panel-head">
                <h2 class="panel-title">Peringatan Stok Minimum</h2>
                @if ($canReports)<a href="{{ route('inventory.reports.reorder-alerts') }}" class="link text-xs font-medium">Semua alert</a>@endif
            </div>
            @if ($overview['low_stock_items']->isNotEmpty())
                <div class="table-wrap">
                    <table class="table">
                        <thead><tr><th>Barang</th><th class="text-right">Stok</th><th class="text-right">Minimum</th></tr></thead>
                        <tbody>
                            @foreach ($overview['low_stock_items'] as $alert)
                                <tr>
                                    <td><span class="font-mono text-xs text-muted">{{ $alert['item']->code }}</span><br>{{ $alert['item']->name }}</td>
                                    <td class="num text-right font-semibold text-danger">{{ number_format($alert['current_qty'], 2, ',', '.') }} {{ $alert['item']->baseUom?->code }}</td>
                                    <td class="num text-right text-muted">{{ number_format($alert['min_stock'], 2, ',', '.') }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @else
                <div class="p-4 text-sm text-muted">Seluruh barang masih di atas batas stok minimum.</div>
            @endif
        </section>
    </div>

    <section class="panel mt-3">
        <div class="panel-head">
            <h2 class="panel-title">Mutasi Stok Terbaru</h2>
            @if ($canReports)<a href="{{ route('inventory.reports.stock-card') }}" class="link text-xs font-medium">Buka kartu stok</a>@endif
        </div>
        @if ($overview['recent_movements']->isNotEmpty())
            <div class="table-wrap">
                <table class="table">
                    <thead><tr><th>Tanggal</th><th>Dokumen</th><th>Jenis</th><th>Barang</th><th>Gudang</th><th>Project / Teknisi</th><th class="text-right">Qty Dasar</th></tr></thead>
                    <tbody>
                        @foreach ($overview['recent_movements'] as $mov)
                            <tr>
                                <td class="whitespace-nowrap">{{ $mov->movement_date->format('d/m/Y') }}</td>
                                <td class="font-mono text-xs">{{ $mov->document_number }}</td>
                                <td><span class="pill">{{ \App\Models\InventoryMovement::TYPES[$mov->transaction_type] ?? $mov->transaction_type }}</span></td>
                                <td>{{ $mov->item?->name }}</td>
                                <td>{{ $mov->warehouse?->name }}</td>
                                <td class="text-xs text-muted">{{ collect([$mov->project?->name, $mov->employee?->full_name])->filter()->implode(' · ') ?: '—' }}</td>
                                <td @class(['num text-right font-semibold', 'text-ok' => $mov->signed_qty > 0, 'text-danger' => $mov->signed_qty < 0])>{{ $mov->signed_qty > 0 ? '+' : '' }}{{ number_format($mov->signed_qty, 2, ',', '.') }} {{ $mov->item?->baseUom?->code }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @else
            <div class="p-4 text-sm text-muted">Belum ada transaksi stok yang tercatat.</div>
        @endif
    </section>
</x-layouts.app>
