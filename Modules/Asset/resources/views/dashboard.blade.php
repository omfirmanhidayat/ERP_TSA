@php
    use App\Models\Asset;
    use App\Services\AssetLedger;
    $rupiah = fn ($value) => 'Rp '.number_format((float) $value, 0, ',', '.');
    $short = fn ($value) => $value <= 0 ? '0' : ($value >= 1_000_000_000 ? rtrim(rtrim(number_format($value / 1_000_000_000, 2, ',', '.'), '0'), ',').' M' : ($value >= 1_000_000 ? rtrim(rtrim(number_format($value / 1_000_000, 1, ',', '.'), '0'), ',').' jt' : number_format($value / 1000, 0, ',', '.').' rb'));
    $heldKeys = Asset::HELD;
    $units = $statuses->sum();
    $branchPeak = max(1, $branches->max(fn ($row) => $row->counts->only($heldKeys)->sum()) ?? 1);
    $categoryPeak = max(1, $categories->max('book') ?? 1);
    $depreciationPeak = max(1, $depreciation->max('amount'));
    $waiting = $requests['pending'] + $requests['waiting'];
    $attention = $shortages->count() + $warranties->count() + $repairs->count();
    $turned = 0;
@endphp
<x-layouts.app title="Overview aset">
    <x-page-head title="Overview aset" :meta="'Posisi per '.$today->translatedFormat('l, j F Y').'. Nilai buku dihitung dari depresiasi yang sudah dicatat.'">
        @can('asset.export')<a href="{{ route('asset.assets.export', ['status' => 'held']) }}" class="btn"><x-icon name="download" class="size-4" />Unduh daftar aset</a>@endcan
        @can('asset.transactions.in.record')<a href="{{ route('asset.transactions.create', 'in') }}" class="btn btn-primary"><x-icon name="plus" class="size-4" />Catat aset masuk</a>@endcan
    </x-page-head>

    <section class="grid grid-cols-2 gap-3 lg:grid-cols-3 xl:grid-cols-6" aria-label="Ringkasan">
        <x-stat label="Aset dimiliki" icon="tag" :value="$total" suffix="unit" :href="auth()->user()->can('asset.view') ? route('asset.assets.index', ['status' => 'held']) : null" :order="0">harga perolehan {{ $short($cost) }}</x-stat>
        <x-stat label="Nilai buku" icon="bank" :value="round($book / 1_000_000, 1)" prefix="Rp" suffix="juta" :order="1">
            {{ $cost > 0 ? round($book / $cost * 100) : 0 }}% dari harga perolehan
        </x-stat>
        <x-stat label="Tersedia" icon="box" :value="$statuses['available']" :href="auth()->user()->can('asset.view') ? route('asset.assets.index', ['status' => 'available']) : null" :order="2">
            <span class="mt-1.5 block h-1.5 overflow-hidden rounded-full bg-fiber-soft"><span class="grow-x block h-full rounded-full bg-as-available" style="width: {{ $total ? $statuses['available'] / $total * 100 : 0 }}%"></span></span>
        </x-stat>
        <x-stat label="Dipakai karyawan" icon="handover" :value="$statuses['assigned']" :href="\App\Services\AssetAccess::transaction(auth()->user(), 'assignment') ? route('asset.transactions.index', 'assignment') : null" :order="3">
            <span class="mt-1.5 block h-1.5 overflow-hidden rounded-full bg-mist"><span class="grow-x block h-full rounded-full bg-as-assigned" style="width: {{ $total ? $statuses['assigned'] / $total * 100 : 0 }}%"></span></span>
        </x-stat>
        <x-stat label="Hilang tahun ini" icon="warn" :value="$lost['count']" suffix="unit" :href="auth()->user()->can('asset.view') ? route('asset.assets.index', ['status' => 'lost']) : null" :order="4" :alert="$lost['count'] > 0">
            {{ $lost['count'] ? 'nilai buku '.$short($lost['value']) : 'tidak ada laporan' }}
        </x-stat>
        <x-stat label="Permintaan karyawan" icon="inbox" :value="$waiting" :href="\App\Services\AssetAccess::seesRequests(auth()->user()) ? route('asset.requests') : null" :order="5" :alert="$waiting > 0">
            {{ $requests['pending'] }} perlu disetujui, {{ $requests['waiting'] }} siap diserahkan
        </x-stat>
    </section>

    <div class="mt-3 grid gap-3 lg:grid-cols-[minmax(0,1fr)_20rem]">
        <section class="panel rise" style="--i: 6">
            <div class="panel-head">
                <h2 class="panel-title">Aset per cabang</h2>
                <ul class="flex flex-wrap gap-x-3 gap-y-1 text-xs text-muted" aria-label="Keterangan warna">
                    @foreach ($heldKeys as $key)<li class="flex items-center gap-1.5"><x-asset-status :status="$key" dot />{{ Asset::STATUSES[$key] }}</li>@endforeach
                </ul>
            </div>
            @if ($branches->isEmpty())
                <p class="px-4 py-6 text-[13px] text-muted">Belum ada cabang. Tambahkan di <a class="link" @if (\App\Services\AssetAccess::master(auth()->user(), 'branches')) href="{{ route('asset.branches') }}" @endif>Aset cabang</a>.</p>
            @else
                <ul class="grid gap-3 px-4 py-3.5">
                    @foreach ($branches as $row)
                        @php $held = $row->counts->only($heldKeys)->sum(); @endphp
                        <li>
                            <div class="flex items-baseline justify-between gap-3">
                                <a @if (auth()->user()->can('asset.view')) href="{{ route('asset.assets.index', ['branch' => $row->branch->id, 'status' => 'held']) }}" @endif class="min-w-0 truncate text-[13px] hover:underline">
                                    <b>{{ $row->branch->name }}</b> <span class="text-xs text-muted">{{ $row->branch->is_warehouse ? 'Gudang utama' : ($row->branch->city ?? $row->branch->code) }}</span>
                                </a>
                                <span class="num shrink-0 text-[13px]"><b>{{ $held }}</b> unit <span class="text-xs text-muted">· {{ $short($row->book) }}</span></span>
                            </div>
                            <span class="mt-1.5 flex h-3 items-stretch gap-[2px]" role="img" aria-label="{{ $row->branch->name }}: {{ $row->counts->only($heldKeys)->filter()->map(fn ($count, $key) => $count.' '.mb_strtolower(Asset::STATUSES[$key]))->join(', ') ?: 'belum ada aset' }}">
                                @foreach ($heldKeys as $key)
                                    @if ($row->counts[$key] > 0)
                                        <a @if (auth()->user()->can('asset.view')) href="{{ route('asset.assets.index', ['branch' => $row->branch->id, 'status' => $key]) }}" @endif title="{{ Asset::STATUSES[$key] }}: {{ $row->counts[$key] }}"
                                            class="grow-x min-w-1.5 bg-as-{{ $key }} first:rounded-l last:rounded-r transition-opacity hover:opacity-75" style="--i: {{ $loop->parent->index }}; width: {{ $row->counts[$key] / $branchPeak * 100 }}%"></a>
                                    @endif
                                @endforeach
                                @if ($held === 0)<span class="w-full rounded bg-mist"></span>@endif
                            </span>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>

        <section class="panel rise" style="--i: 7">
            <div class="panel-head"><h2 class="panel-title">Status semua unit</h2></div>
            @if ($units === 0)
                <p class="px-4 py-6 text-[13px] text-muted">Belum ada aset tercatat.</p>
            @else
                <div class="flex flex-col items-center gap-3 p-4">
                    <div class="relative size-34">
                        <svg viewBox="0 0 120 120" class="size-full -rotate-90" role="img" aria-label="{{ $statuses->filter()->map(fn ($count, $key) => Asset::STATUSES[$key].' '.$count)->join(', ') }}">
                            <circle cx="60" cy="60" r="50" fill="none" stroke="var(--color-mist)" stroke-width="13" />
                            @foreach ($statuses as $key => $count)
                                @if ($count > 0)
                                    @php
                                        $share = $count / $units * 100;
                                        $gap = $count < $units ? 0.7 : 0;
                                        $offset = $turned;
                                        $turned += $share;
                                    @endphp
                                    <circle class="ring-part" cx="60" cy="60" r="50" fill="none" pathLength="100" stroke-width="13" stroke="var(--color-as-{{ $key }})"
                                        stroke-dasharray="{{ max(0.4, $share - $gap) }} 100" stroke-dashoffset="{{ -$offset }}"><title>{{ Asset::STATUSES[$key] }}: {{ $count }}</title></circle>
                                @endif
                            @endforeach
                        </svg>
                        <p class="absolute inset-0 flex flex-col items-center justify-center leading-none"><span class="num text-2xl font-bold" data-count>{{ $units }}</span><span class="mt-1 text-xs text-muted">unit tercatat</span></p>
                    </div>
                    <ul class="grid w-full text-[13px]">
                        @foreach ($statuses as $key => $count)
                            <li><a @if (auth()->user()->can('asset.view')) href="{{ route('asset.assets.index', ['status' => $key]) }}" @endif class="flex items-center gap-2 rounded px-1 py-[3px] hover:bg-mist"><x-asset-status :status="$key" dot />{{ Asset::STATUSES[$key] }}<b class="num ml-auto">{{ $count }}</b></a></li>
                        @endforeach
                    </ul>
                </div>
            @endif
        </section>
    </div>

    <section class="panel rise mt-3" style="--i: 8">
        <div class="panel-head">
            <h2 class="panel-title">Aset tersedia <span class="num ml-1 text-xs font-medium text-muted">{{ $statuses['available'] }} unit, {{ $availableItems->count() }} jenis barang</span></h2>
            <a @if (auth()->user()->can('asset.view')) href="{{ route('asset.assets.index', ['status' => 'available']) }}" @endif class="text-xs font-semibold text-fiber hover:underline">Lihat semua</a>
        </div>
        @if ($availableItems->isEmpty())
            <p class="px-4 py-6 text-[13px] text-muted">Tidak ada aset yang siap dipakai. Semua unit sedang dipakai, dikirim, atau diperbaiki.</p>
        @else
            <div class="table-wrap max-h-[26rem] overflow-y-auto">
                <table class="table">
                    <thead class="sticky top-0 z-10 bg-surface"><tr><th>Barang</th><th>Ada di</th><th>Nomor aset</th><th class="text-right">Jumlah</th></tr></thead>
                    <tbody>
                        @foreach ($availableItems as $row)
                            <tr>
                                <td class="min-w-52"><a class="font-semibold hover:underline" @if (auth()->user()->can('asset.view')) href="{{ route('asset.assets.index', ['item' => $row->item->id, 'status' => 'available']) }}" @endif>{{ $row->item->name }}</a><span class="block text-xs text-muted">{{ $row->item->category->name }}{{ $row->item->brand ? ', '.trim($row->item->brand.' '.$row->item->model) : '' }}</span></td>
                                <td class="min-w-40"><span class="flex flex-wrap gap-1">@foreach ($row->branches as $branch => $count)<span class="rounded bg-mist px-1.5 py-0.5 text-xs">{{ $branch }} <b class="num">{{ $count }}</b></span>@endforeach</span></td>
                                <td class="min-w-48">
                                    <span class="flex flex-wrap gap-1">
                                        @foreach ($row->units->take(4) as $unit)<a @if (auth()->user()->can('asset.view')) href="{{ route('asset.assets.show', $unit) }}" @endif title="{{ $unit->branch->name }}{{ $unit->condition !== 'good' ? ', '.mb_strtolower(Asset::CONDITIONS[$unit->condition]) : '' }}" class="num rounded border border-line-2 px-1.5 py-0.5 text-[11px] font-semibold hover:border-fiber hover:text-fiber">{{ $unit->asset_tag }}</a>@endforeach
                                        @if ($row->units->count() > 4)<a @if (auth()->user()->can('asset.view')) href="{{ route('asset.assets.index', ['item' => $row->item->id, 'status' => 'available']) }}" @endif class="px-1 text-[11px] font-semibold text-fiber hover:underline">+{{ $row->units->count() - 4 }} lagi</a>@endif
                                    </span>
                                </td>
                                <td @class(['num text-right font-bold', 'text-amber-ink' => $row->item->min_stock > 0 && $row->units->count() < $row->item->min_stock])>{{ $row->units->count() }}@if ($row->item->min_stock > 0)<span class="block text-xs font-normal text-muted">min. {{ $row->item->min_stock }}</span>@endif</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>

    <div class="mt-3 grid gap-3 lg:grid-cols-2">
        <section class="panel rise" style="--i: 8">
            <div class="panel-head"><h2 class="panel-title">Nilai buku per kategori</h2><a @if (\App\Services\AssetAccess::master(auth()->user(), 'categories')) href="{{ route('asset.categories') }}" @endif class="text-xs font-semibold text-fiber hover:underline">Kategori</a></div>
            @if ($categories->isEmpty())
                <p class="px-4 py-6 text-[13px] text-muted">Belum ada aset yang dimiliki.</p>
            @else
                <ul class="grid gap-2.5 px-4 py-3.5">
                    @foreach ($categories as $row)
                        <li>
                            <a @if (auth()->user()->can('asset.view')) href="{{ route('asset.assets.index', ['category' => $row->category->id, 'status' => 'held']) }}" @endif class="group block">
                                <span class="flex items-baseline justify-between gap-3 text-[13px]"><span class="truncate group-hover:underline"><b>{{ $row->category->name }}</b> <span class="text-xs text-muted">{{ $row->count }} unit</span></span><span class="num shrink-0 font-semibold">{{ $short($row->book) }}</span></span>
                                <span class="mt-1 block h-1.5 overflow-hidden rounded-full bg-mist"><span class="grow-x block h-full rounded-full bg-fiber" style="--i: {{ $loop->index }}; width: {{ $row->book / $categoryPeak * 100 }}%"></span></span>
                            </a>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>

        <section class="panel rise" style="--i: 9">
            <div class="panel-head">
                <h2 class="panel-title">Depresiasi 12 bulan terakhir</h2>
                <a @if (\App\Services\AssetAccess::depreciation(auth()->user())) href="{{ route('asset.depreciation') }}" @endif class="text-xs font-semibold text-fiber hover:underline">Depresiasi</a>
            </div>
            @if ($depreciation->sum('amount') <= 0)
                <p class="px-4 py-6 text-[13px] text-muted">Belum ada depresiasi yang dicatat.</p>
            @else
                <div class="px-4 pt-4 pb-3">
                    <div class="relative flex h-40 items-stretch gap-1.5 pl-10">
                        <div class="pointer-events-none absolute inset-x-0 top-0 bottom-6" aria-hidden="true">
                            @foreach ([0, 0.5, 1] as $step)
                                <span class="absolute right-0 left-10 border-t border-line-2" style="top: {{ $step * 100 }}%"></span>
                                <span class="num absolute left-0 -translate-y-1/2 text-xs text-muted" style="top: {{ $step * 100 }}%">{{ $short($depreciationPeak * (1 - $step)) }}</span>
                            @endforeach
                        </div>
                        @foreach ($depreciation as $point)
                            <div class="group relative flex min-w-0 flex-1 flex-col items-center" tabindex="0" aria-label="{{ $point->label }} {{ $point->year }}: {{ $rupiah($point->amount) }}">
                                <span class="absolute inset-x-0 top-0 bottom-6 flex items-end justify-center">
                                    @if ($point->amount > 0)<span class="grow-y w-3.5 rounded-t bg-fiber transition-opacity group-hover:opacity-75 sm:w-5" style="--i: {{ $loop->index }}; height: {{ $point->amount / $depreciationPeak * 100 }}%"></span>@endif
                                </span>
                                <span @class(['num mt-auto h-6 pt-1.5 text-xs text-muted', 'max-sm:invisible' => $loop->remaining % 2])>{{ $point->label }}</span>
                                <span class="pointer-events-none absolute top-0 z-10 hidden w-40 rounded-md bg-navy px-3 py-2 text-xs leading-5 text-white group-hover:block group-focus-visible:block {{ $loop->index < 6 ? 'left-full' : 'right-full' }}">
                                    <b class="block">{{ $point->label }} {{ $point->year }}</b><span class="num">{{ $point->amount > 0 ? $rupiah($point->amount) : 'Belum dicatat' }}</span>
                                </span>
                            </div>
                        @endforeach
                    </div>
                </div>
            @endif
        </section>
    </div>

    <div class="mt-3 grid gap-3 lg:grid-cols-[minmax(0,1fr)_22rem]">
        <section class="panel rise" style="--i: 10">
            <div class="panel-head"><h2 class="panel-title">Transaksi terakhir</h2></div>
            <div class="table-wrap">
                <table class="table">
                    <thead><tr><th>Dokumen</th><th>Jenis</th><th>Cabang atau karyawan</th><th class="text-right">Unit</th></tr></thead>
                    <tbody>
                        @forelse ($recent as $transaction)
                            <tr>
                                <td class="whitespace-nowrap"><a class="link num font-semibold" href="{{ route('asset.transactions.show', $transaction) }}">{{ $transaction->number }}</a><span class="num block text-xs text-muted">{{ $transaction->transacted_on->translatedFormat('j M Y') }}</span></td>
                                <td class="min-w-36">{{ AssetLedger::TYPES[$transaction->type][0] }}<span class="block text-xs text-muted">{{ AssetLedger::TYPES[$transaction->type][2][$transaction->reason] ?? $transaction->notes }}</span></td>
                                <td class="min-w-36">{{ $transaction->employee?->full_name ?? $transaction->branch?->name ?? $transaction->counterparty ?? '–' }}</td>
                                <td class="num text-right">{{ $transaction->lines_count }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="py-10! text-center text-muted">Belum ada transaksi.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>

        <section class="panel rise" style="--i: 11">
            <div class="panel-head"><h2 class="panel-title">Perlu perhatian</h2>@if ($attention)<span class="num rounded bg-amber-soft px-1.5 text-xs leading-5 font-bold text-amber-ink">{{ $attention }}</span>@endif</div>
            @if ($attention === 0)
                <p class="px-4 py-6 text-[13px] text-muted">Stok aman, tidak ada garansi yang segera habis, dan tidak ada aset di perbaikan.</p>
            @else
                <div class="divide-y divide-line-2 text-[13px]">
                    @if ($shortages->isNotEmpty())
                        <div class="px-4 py-3">
                            <p class="mb-1.5 text-xs font-semibold text-muted">Stok di bawah minimum</p>
                            <ul class="grid gap-1">
                                @foreach ($shortages as $row)
                                    <li class="flex justify-between gap-3"><a class="truncate hover:underline" @if (auth()->user()->can('asset.view')) href="{{ route('asset.assets.index', ['item' => $row->item->id, 'status' => 'available']) }}" @endif>{{ $row->item->name }}</a><span class="num shrink-0 font-semibold text-amber-ink">{{ $row->available }} / {{ $row->item->min_stock }}</span></li>
                                @endforeach
                            </ul>
                        </div>
                    @endif
                    @if ($warranties->isNotEmpty())
                        <div class="px-4 py-3">
                            <p class="mb-1.5 text-xs font-semibold text-muted">Garansi habis dalam 60 hari</p>
                            <ul class="grid gap-1">
                                @foreach ($warranties as $asset)
                                    <li class="flex justify-between gap-3"><a class="truncate hover:underline" @if (auth()->user()->can('asset.view')) href="{{ route('asset.assets.show', $asset) }}" @endif><span class="num">{{ $asset->asset_tag }}</span> {{ $asset->item->name }}</a><span class="num shrink-0 text-muted">{{ $asset->warranty_until->translatedFormat('j M') }}</span></li>
                                @endforeach
                            </ul>
                        </div>
                    @endif
                    @if ($repairs->isNotEmpty())
                        <div class="px-4 py-3">
                            <p class="mb-1.5 text-xs font-semibold text-muted">Sedang diperbaiki</p>
                            <ul class="grid gap-1">
                                @foreach ($repairs as $asset)
                                    <li class="flex justify-between gap-3"><a class="truncate hover:underline" @if (auth()->user()->can('asset.view')) href="{{ route('asset.assets.show', $asset) }}" @endif><span class="num">{{ $asset->asset_tag }}</span> {{ $asset->item->name }}</a><span class="shrink-0 text-muted">{{ $asset->branch->code }}</span></li>
                                @endforeach
                            </ul>
                        </div>
                    @endif
                </div>
            @endif
        </section>
    </div>
</x-layouts.app>
