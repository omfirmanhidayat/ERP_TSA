@php
    $user = auth()->user();
    $canMaster = \App\Services\InventoryAccess::can($user, 'inventory.master.view');
    $canApprove = \App\Services\InventoryAccess::can($user, 'inventory.requests.approve');
    $canCreate = \App\Services\InventoryAccess::can($user, 'inventory.requests.create');
    $canTx = \App\Services\InventoryAccess::can($user, 'inventory.transactions.manage');
    $canReports = \App\Services\InventoryAccess::can($user, 'inventory.reports.view');
    $canReq = $canCreate || $canApprove;

    $money = fn ($value) => \App\Services\AmountVisibility::rupiah($value);
    $short = fn ($value) => ! \App\Services\AmountVisibility::visible() ? 'Rp '.\App\Services\AmountVisibility::MASK : ($value <= 0
        ? 'Rp 0'
        : ($value >= 1_000_000_000
            ? 'Rp '.rtrim(rtrim(number_format($value / 1_000_000_000, 2, ',', '.'), '0'), ',').' M'
            : ($value >= 1_000_000
                ? 'Rp '.rtrim(rtrim(number_format($value / 1_000_000, 1, ',', '.'), '0'), ',').' jt'
                : 'Rp '.number_format($value / 1000, 0, ',', '.').' rb')));

    $method = strtoupper($overview['valuation_method']);
    $altValuationLabel = $method === 'FIFO'
        ? 'Avg '.$short($overview['total_average'])
        : 'FIFO '.$short($overview['total_fifo']);

    $whPeak = max(1.0, (float) $overview['by_warehouse']->max('valuation'));
    $catTotal = max(1.0, (float) $overview['by_category']->sum('valuation'));
    $palette = ['#0ea5e9', '#f59e0b', '#10b981', '#6366f1', '#ec4899', '#64748b'];
    $turned = 0.0;

    $agingTotal = max(0.0, array_sum($overview['aging_buckets']));
    $agingPeak = max(1.0, (float) max($overview['aging_buckets']));
    $agingLabels = [
        '0_30' => ['0–30 hari', 'bg-ok'],
        '31_60' => ['31–60 hari', 'bg-fiber'],
        '61_90' => ['61–90 hari', 'bg-amber'],
        'over_90' => ['> 90 hari', 'bg-danger'],
    ];

    $reqSum = $overview['request_summary'];
    $reqActiveCount = $overview['pending_requests'] + $overview['approved_mr_waiting'];
@endphp
<x-layouts.app title="Overview Inventory">
    <x-page-head title="Overview Inventory" :meta="'Posisi per '.$overview['today']->translatedFormat('j F Y').' · Metode valuasi '.$method.' · '.$overview['warehouse_count'].' gudang aktif.'">
        @if ($canTx)
            <a href="{{ route('inventory.transactions.grn') }}" class="btn"><x-icon name="arrow-in" class="size-4" />Barang masuk</a>
        @endif
        @if ($canCreate)
            <a href="{{ route('inventory.requests.index') }}" class="btn btn-primary"><x-icon name="plus" class="size-4" />Ajukan permintaan barang</a>
        @endif
    </x-page-head>

    <section class="grid grid-cols-2 gap-3 lg:grid-cols-3 xl:grid-cols-6" aria-label="Ringkasan inventory">
        <x-stat label="SKU Aktif" icon="box" :value="$overview['sku_count']" :href="$canMaster ? route('inventory.master.items') : null" :order="0">{{ $overview['warehouse_count'] }} gudang aktif</x-stat>
        <x-stat label="Total Qty Gudang" icon="grid" :value="$overview['total_qty']" :href="$canReports ? route('inventory.reports.current-stock') : null" :order="1">Semua satuan dasar</x-stat>
        <x-stat label="Nilai ({{ $method }})" icon="bank" prefix="Rp" suffix="juta" :value="round($overview['valuation_total'] / 1_000_000, 1)" :href="$canReports ? route('inventory.reports.valuation') : null" :order="2">{{ $altValuationLabel }}</x-stat>
        <x-stat label="Stok Minimum" icon="warn" :value="$overview['low_stock_count']" :alert="$overview['low_stock_count'] > 0" :href="$canReports ? route('inventory.reports.reorder-alerts') : null" :order="3">{{ $overview['low_stock_count'] > 0 ? 'Perlu reorder segera' : 'Seluruh SKU aman' }}</x-stat>
        <x-stat label="Permintaan Aktif" icon="inbox" :value="$reqActiveCount" :alert="$reqActiveCount > 0" :href="$canReq ? route('inventory.requests.index') : null" :order="4">{{ $overview['open_po'] }} PO aktif · {{ $reqSum['mobile_count'] }} mobile</x-stat>
        <x-stat label="Slow Moving (≥60h)" icon="clock" :value="$overview['slow_moving_count']" :alert="$overview['slow_moving_count'] > 0" :href="$canReports ? route('inventory.reports.aging') : null" :order="5">{{ $short($overview['slow_moving_value']) }}</x-stat>
    </section>

    <div class="mt-3 grid grid-cols-1 gap-3 xl:grid-cols-[minmax(0,1fr)_22rem]">
        <section class="panel rise overflow-hidden" style="--i: 6">
            <div class="panel-head">
                <div>
                    <h2 class="panel-title">Arus nilai masuk &amp; keluar (6 bulan)</h2>
                    <p class="text-xs text-muted">Bulan ini: Masuk {{ $short($overview['month_in_value']) }} · Keluar {{ $short($overview['month_out_value']) }} ({{ $overview['month_tx_count'] }} mutasi)</p>
                </div>
                <div class="flex flex-wrap gap-3 text-xs text-muted">
                    <span><i class="mr-1 inline-block size-2 rounded-full bg-fiber"></i>Masuk</span>
                    <span><i class="mr-1 inline-block size-2 rounded-full bg-amber"></i>Keluar</span>
                </div>
            </div>
            <div class="overflow-x-auto px-4 pt-4 pb-3">
                <div class="grid min-w-[20rem] grid-cols-6 gap-2">
                    @foreach ($overview['trend_6m'] as $point)
                        <a @if ($canReports) href="{{ route('inventory.reports.mutations', ['from' => $point['from'], 'to' => $point['to']]) }}" @endif class="group grid gap-2 text-center text-xs text-muted hover:text-fiber-ink" aria-label="{{ $point['label'] }} · Masuk {{ $money($point['in_value']) }} · Keluar {{ $money($point['out_value']) }}">
                            <span class="flex h-36 items-end justify-center gap-1 border-b border-line-2">
                                <span class="grow-y w-3 rounded-t sm:w-5 bg-fiber" style="height: {{ $point['in_value'] > 0 ? max(4, $point['in_value'] / $overview['trend_max_value'] * 100) : 0 }}%" title="Masuk: {{ $money($point['in_value']) }} ({{ number_format($point['in_qty'], 0, ',', '.') }})"></span>
                                <span class="grow-y w-3 rounded-t sm:w-5 bg-amber" style="height: {{ $point['out_value'] > 0 ? max(4, $point['out_value'] / $overview['trend_max_value'] * 100) : 0 }}%" title="Keluar: {{ $money($point['out_value']) }} ({{ number_format($point['out_qty'], 0, ',', '.') }})"></span>
                            </span>
                            <span>{{ $point['label'] }}</span>
                        </a>
                    @endforeach
                </div>
            </div>
        </section>

        <section class="panel rise" style="--i: 7">
            <div class="panel-head">
                <h2 class="panel-title">Valuasi per kategori</h2>
                @if ($canReports)<a href="{{ route('inventory.reports.valuation') }}" class="link text-xs font-medium">Detail</a>@endif
            </div>
            @if ($overview['by_category']->isEmpty() || $overview['valuation_total'] <= 0)
                <p class="px-4 py-6 text-[13px] text-muted">Belum ada saldo persediaan bernilai.</p>
            @else
                <div class="flex flex-col items-center gap-3 p-4">
                    <div class="relative size-34">
                        <svg viewBox="0 0 120 120" class="size-full -rotate-90" role="img" aria-label="Distribusi nilai persediaan per kategori">
                            <circle cx="60" cy="60" r="50" fill="none" stroke="var(--color-mist)" stroke-width="13" />
                            @foreach ($overview['by_category']->take(6) as $idx => $cat)
                                @if ($cat['valuation'] > 0)
                                    @php
                                        $share = $cat['valuation'] / $catTotal * 100;
                                        $gap = $overview['by_category']->count() > 1 ? 0.7 : 0;
                                        $offset = $turned;
                                        $turned += $share;
                                        $color = $palette[$idx % count($palette)];
                                    @endphp
                                    <circle class="ring-part" cx="60" cy="60" r="50" fill="none" pathLength="100" stroke-width="13" stroke="{{ $color }}"
                                        stroke-dasharray="{{ max(0.5, $share - $gap) }} 100" stroke-dashoffset="{{ -$offset }}"><title>{{ $cat['name'] }}: {{ $money($cat['valuation']) }}</title></circle>
                                @endif
                            @endforeach
                        </svg>
                        <p class="absolute inset-0 flex flex-col items-center justify-center leading-none">
                            <span class="num text-xl font-bold" data-count>{{ $overview['sku_count'] }}</span>
                            <span class="mt-1 text-xs text-muted">SKU aktif</span>
                        </p>
                    </div>
                    <ul class="grid w-full gap-1 text-[13px]">
                        @foreach ($overview['by_category']->take(6) as $idx => $cat)
                            <li class="flex items-center gap-2 rounded px-1 py-0.5">
                                <span class="size-2.5 shrink-0 rounded-full" style="background: {{ $palette[$idx % count($palette)] }}"></span>
                                <span class="min-w-0 truncate">{{ $cat['name'] }}</span>
                                <span class="ml-auto shrink-0 text-xs text-muted">{{ $cat['sku_count'] }} SKU</span>
                                <b class="num shrink-0">{{ $short($cat['valuation']) }}</b>
                            </li>
                        @endforeach
                    </ul>
                </div>
            @endif
        </section>
    </div>

    <div class="mt-3 grid gap-3 lg:grid-cols-2">
        <section class="panel rise" style="--i: 8">
            <div class="panel-head">
                <h2 class="panel-title">Stok &amp; nilai per gudang</h2>
                @if ($canReports)<a href="{{ route('inventory.reports.current-stock') }}" class="link text-xs font-medium">Semua stok</a>@endif
            </div>
            @if ($overview['by_warehouse']->isEmpty())
                <p class="px-4 py-6 text-[13px] text-muted">Belum ada gudang aktif.</p>
            @else
                <ul class="grid gap-3 px-4 py-3.5">
                    @foreach ($overview['by_warehouse'] as $wh)
                        <li>
                            <div class="flex items-baseline justify-between gap-3">
                                <a @if ($canReports) href="{{ route('inventory.reports.current-stock', ['warehouse_id' => $wh['warehouse']->id]) }}" @endif class="min-w-0 truncate text-[13px] hover:underline">
                                    <b>{{ $wh['warehouse']->name }}</b>
                                    <span class="text-xs text-muted">{{ $wh['warehouse']->code }} · {{ $wh['locations_count'] }} rak/bin · {{ $wh['sku_count'] }} SKU</span>
                                </a>
                                <span class="num shrink-0 text-[13px]"><b>{{ number_format($wh['total_qty'], 0, ',', '.') }}</b> unit <span class="text-xs text-muted">· {{ $short($wh['valuation']) }}</span></span>
                            </div>
                            <span class="mt-1.5 flex h-2.5 overflow-hidden rounded-full bg-mist">
                                <span class="grow-x block h-full rounded-full bg-fiber" style="--i: {{ $loop->index }}; width: {{ $wh['valuation'] > 0 ? max(4, $wh['valuation'] / $whPeak * 100) : 0 }}%"></span>
                            </span>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>

        <section class="panel rise" style="--i: 9">
            <div class="panel-head">
                <h2 class="panel-title">Permintaan (Web vs Mobile) &amp; Aging Stok</h2>
                @if ($canReports)<a href="{{ route('inventory.reports.aging') }}" class="link text-xs font-medium">Laporan aging</a>@endif
            </div>
            <div class="grid gap-4 p-4">
                <div>
                    <div class="mb-2 flex flex-wrap items-center justify-between gap-2 text-xs text-muted">
                        <span>Total {{ $reqSum['total'] }} dokumen ({{ $reqSum['mr_count'] }} MR · {{ $reqSum['pr_count'] }} PR)</span>
                        <span>Kanal: <b>{{ $reqSum['mobile_count'] }}</b> Mobile · <b>{{ $reqSum['web_count'] }}</b> Web</span>
                    </div>
                    <div class="grid grid-cols-2 gap-2 sm:grid-cols-4">
                        <div class="rounded-lg border border-line-2 px-3 py-2">
                            <p class="text-[11px] text-muted">Menunggu</p>
                            <p class="num text-base font-bold">{{ $reqSum['pending'] }}</p>
                        </div>
                        <div class="rounded-lg border border-line-2 px-3 py-2">
                            <p class="text-[11px] text-muted">Siap Gudang</p>
                            <p class="num text-base font-bold text-fiber">{{ $overview['approved_mr_waiting'] }}</p>
                        </div>
                        <div class="rounded-lg border border-line-2 px-3 py-2">
                            <p class="text-[11px] text-muted">Terpenuhi</p>
                            <p class="num text-base font-bold text-ok">{{ $reqSum['fulfilled'] + $reqSum['converted'] }}</p>
                        </div>
                        <div class="rounded-lg border border-line-2 px-3 py-2">
                            <p class="text-[11px] text-muted">PO Aktif</p>
                            <p class="num text-base font-bold">{{ $overview['open_po'] }} <span class="text-[11px] font-normal text-muted">({{ $short($overview['open_po_amount']) }})</span></p>
                        </div>
                    </div>
                </div>

                <div class="border-t border-line-2 pt-3">
                    <div class="mb-2 flex items-center justify-between text-xs text-muted">
                        <span class="font-medium text-ink">Umur stok batch aktif (FIFO Layer)</span>
                        <span>Total {{ number_format($agingTotal, 0, ',', '.') }} qty dasar</span>
                    </div>
                    <div class="grid gap-2">
                        @foreach ($agingLabels as $bucketKey => [$bucketLabel, $barClass])
                            @php $qty = $overview['aging_buckets'][$bucketKey] ?? 0; @endphp
                            <div class="grid grid-cols-[5.5rem_minmax(0,1fr)_4.5rem] items-center gap-2 text-xs">
                                <span class="text-muted">{{ $bucketLabel }}</span>
                                <span class="h-2 overflow-hidden rounded-full bg-mist">
                                    <span class="grow-x block h-full rounded-full {{ $barClass }}" style="width: {{ $qty > 0 ? max(4, $qty / $agingPeak * 100) : 0 }}%"></span>
                                </span>
                                <span class="num text-right font-medium">{{ number_format($qty, 0, ',', '.') }}</span>
                            </div>
                        @endforeach
                    </div>
                </div>
            </div>
        </section>
    </div>

    <div class="mt-3 grid gap-3 lg:grid-cols-2">
        <section class="panel rise" style="--i: 10">
            <div class="panel-head">
                <h2 class="panel-title">Antrean Persetujuan &amp; Pemenuhan</h2>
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
                <div class="p-4 text-sm text-muted">
                    Tidak ada permintaan yang menunggu persetujuan Anda saat ini.
                    @if ($overview['approved_mr_waiting'] > 0 && $canTx)
                        Ada <strong>{{ $overview['approved_mr_waiting'] }}</strong> MR siap dikeluarkan gudang.
                    @endif
                </div>
            @endif
        </section>

        <section class="panel rise" style="--i: 11">
            <div class="panel-head">
                <h2 class="panel-title">Peringatan Stok Minimum (Reorder Alert)</h2>
                @if ($canReports)<a href="{{ route('inventory.reports.reorder-alerts') }}" class="link text-xs font-medium">Semua alert</a>@endif
            </div>
            @if ($overview['low_stock_items']->isNotEmpty())
                <div class="table-wrap">
                    <table class="table">
                        <thead><tr><th>Barang</th><th class="text-right">Stok</th><th class="text-right">Minimum</th><th class="text-right">Kurang</th></tr></thead>
                        <tbody>
                            @foreach ($overview['low_stock_items'] as $alert)
                                <tr>
                                    <td><span class="font-mono text-xs text-muted">{{ $alert['item']->code }}</span><br>{{ $alert['item']->name }}</td>
                                    <td class="num text-right font-semibold text-danger">{{ number_format($alert['current_qty'], 0, ',', '.') }} {{ $alert['item']->baseUom?->code }}</td>
                                    <td class="num text-right text-muted">{{ number_format($alert['min_stock'], 0, ',', '.') }}</td>
                                    <td class="num text-right font-medium">{{ number_format($alert['shortfall'], 0, ',', '.') }}</td>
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

    <div class="mt-3 grid gap-3 lg:grid-cols-2">
        <section class="panel rise" style="--i: 12">
            <div class="panel-head">
                <h2 class="panel-title">Top pemakaian per project (90 hari)</h2>
                @if ($canReports)<a href="{{ route('inventory.reports.usage') }}" class="link text-xs font-medium">Laporan pemakaian</a>@endif
            </div>
            @if ($overview['top_usage_projects']->isNotEmpty())
                <div class="table-wrap">
                    <table class="table">
                        <thead><tr><th>Project</th><th class="text-right">Net Qty</th><th class="text-right">Nilai Pakai</th></tr></thead>
                        <tbody>
                            @foreach ($overview['top_usage_projects'] as $row)
                                <tr>
                                    <td>
                                        <span class="font-medium">{{ $row['project']?->name ?? 'Project #?' }}</span>
                                        @if ($row['project']?->code)<span class="block font-mono text-xs text-muted">{{ $row['project']->code }}</span>@endif
                                    </td>
                                    <td class="num text-right">{{ number_format($row['net_qty'], 0, ',', '.') }}</td>
                                    <td class="num text-right font-semibold">{{ $money($row['net_cost']) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @else
                <div class="p-4 text-sm text-muted">Belum ada pengeluaran barang ke project dalam 90 hari terakhir.</div>
            @endif
        </section>

        <section class="panel rise" style="--i: 13">
            <div class="panel-head">
                <h2 class="panel-title">Pemakaian teknisi &amp; slow moving</h2>
                @if ($canReports)<a href="{{ route('inventory.reports.aging') }}" class="link text-xs font-medium">Detail aging</a>@endif
            </div>
            <div class="grid gap-3 p-4">
                <div>
                    <p class="mb-2 text-xs font-semibold uppercase tracking-wide text-muted">Top teknisi (90 hari)</p>
                    @if ($overview['top_usage_employees']->isNotEmpty())
                        <ul class="grid gap-1.5 text-sm">
                            @foreach ($overview['top_usage_employees']->take(4) as $empRow)
                                <li class="flex items-center justify-between gap-2">
                                    <span class="min-w-0 truncate">{{ $empRow['employee']?->full_name ?? 'Teknisi' }}</span>
                                    <span class="num shrink-0 text-xs text-muted">{{ number_format($empRow['net_qty'], 0, ',', '.') }} unit · <b class="text-ink">{{ $short($empRow['net_cost']) }}</b></span>
                                </li>
                            @endforeach
                        </ul>
                    @else
                        <p class="text-xs text-muted">Belum ada pemakaian teknisi tercatat.</p>
                    @endif
                </div>

                <div class="border-t border-line-2 pt-3">
                    <p class="mb-2 text-xs font-semibold uppercase tracking-wide text-muted">Slow moving (≥ 60 hari tanpa keluar)</p>
                    @if ($overview['slow_moving_items']->isNotEmpty())
                        <ul class="grid gap-1.5 text-sm">
                            @foreach ($overview['slow_moving_items']->take(4) as $slow)
                                <li class="flex items-center justify-between gap-2">
                                    <span class="min-w-0 truncate"><span class="font-mono text-xs text-muted">{{ $slow['item']->code }}</span> {{ $slow['item']->name }}</span>
                                    <span class="num shrink-0 text-xs font-medium text-danger">{{ $slow['idle_days'] }} hari · {{ $short($slow['total_value']) }}</span>
                                </li>
                            @endforeach
                        </ul>
                    @else
                        <p class="text-xs text-muted">Tidak ada stok slow moving.</p>
                    @endif
                </div>
            </div>
        </section>
    </div>

    <section class="panel rise mt-3" style="--i: 14">
        <div class="panel-head">
            <h2 class="panel-title">Mutasi Stok Terbaru</h2>
            @if ($canReports)<a href="{{ route('inventory.reports.stock-card') }}" class="link text-xs font-medium">Buka kartu stok</a>@endif
        </div>
        @if ($overview['recent_movements']->isNotEmpty())
            <div class="table-wrap">
                <table class="table">
                    <thead><tr><th>Tanggal</th><th>Dokumen</th><th>Jenis</th><th>Barang</th><th>Gudang</th><th>Project / Teknisi</th><th class="text-right">Qty Dasar</th><th class="text-right">Nilai</th></tr></thead>
                    <tbody>
                        @foreach ($overview['recent_movements'] as $mov)
                            <tr>
                                <td class="whitespace-nowrap">{{ $mov->movement_date->format('d/m/Y') }}</td>
                                <td class="font-mono text-xs">{{ $mov->document_number }}</td>
                                <td><span class="pill">{{ \App\Models\InventoryMovement::TYPES[$mov->transaction_type] ?? $mov->transaction_type }}</span></td>
                                <td>{{ $mov->item?->name }}</td>
                                <td>{{ $mov->warehouse?->name }}</td>
                                <td class="text-xs text-muted">{{ collect([$mov->project?->name, $mov->employee?->full_name])->filter()->implode(' · ') ?: '—' }}</td>
                                <td @class(['num text-right font-semibold', 'text-ok' => $mov->signed_qty > 0, 'text-danger' => $mov->signed_qty < 0])>{{ $mov->signed_qty > 0 ? '+' : '' }}{{ number_format($mov->signed_qty, 0, ',', '.') }} {{ $mov->item?->baseUom?->code }}</td>
                                <td class="num text-right text-xs text-muted">{{ $money($mov->total_cost) }}</td>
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
