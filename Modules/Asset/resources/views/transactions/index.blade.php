@php
    use App\Services\AssetLedger;
    [$title, , $reasons] = AssetLedger::TYPES[$type];
    $rupiah = fn ($value) => 'Rp '.number_format((float) $value, 0, ',', '.');
    $meta = [
        'in' => 'Pembelian, hibah, mutasi dari cabang lain, dan barang yang kembali dari perbaikan atau peminjaman.',
        'out' => 'Mutasi ke cabang lain, kirim perbaikan, dipinjamkan, dijual, atau dihapuskan.',
        'assignment' => 'Berita acara serah terima aset ke karyawan dan pengembaliannya.',
        'adjustment' => 'Koreksi kondisi, nilai buku, atau lokasi hasil stock opname, dan aset hilang yang ditemukan kembali.',
        'lost' => 'Laporan aset hilang. Nilai bukunya keluar dari daftar aset yang dimiliki.',
    ][$type];
    $valueLabel = in_array($type, ['in', 'adjustment'], true) ? 'Nilai' : ($type === 'out' ? 'Nilai jual' : ($type === 'lost' ? 'Ganti rugi' : null));
@endphp
<x-layouts.app :title="$title">
    <x-page-head :title="$title" :meta="$meta">
        @if (\App\Services\AssetAccess::transaction(auth()->user(), $type, write: true))
            @if ($type === 'assignment')
                <a class="btn btn-primary" href="{{ route('asset.transactions.create', ['type' => $type, 'reason' => 'assign']) }}"><x-icon name="plus" class="size-4" />Serahkan aset</a>
                <a class="btn" href="{{ route('asset.transactions.create', ['type' => $type, 'reason' => 'return']) }}">Catat pengembalian</a>
            @else
                <details data-menu class="relative">
                    <summary class="btn btn-primary"><x-icon name="plus" class="size-4" />Catat {{ mb_strtolower($title) }}<x-icon name="down" class="size-4" /></summary>
                    <div class="absolute right-0 z-20 mt-1 w-64 rounded-lg border border-line bg-surface p-1.5 shadow-lg shadow-navy/10">
                        @foreach ($reasons as $key => $label)
                            <a href="{{ route('asset.transactions.create', ['type' => $type, 'reason' => $key]) }}" class="block rounded-md px-3 py-2 text-[13px] font-medium hover:bg-mist">{{ $label }}</a>
                        @endforeach
                    </div>
                </details>
            @endif
        @endif
    </x-page-head>

    @if ($type === 'assignment')
        <section class="panel mb-3">
            <div class="panel-head"><h2 class="panel-title">Sedang dipakai karyawan</h2><span class="text-xs text-muted">{{ $holders->count() }} orang, {{ $holders->flatten()->count() }} unit</span></div>
            @if ($unassignedCount > 0)
                <p class="border-b border-line-2 px-4 py-3 text-sm text-muted">
                    {{ $unassignedCount }} unit berstatus dipakai tanpa pemakai tercatat.
                    @if (\App\Services\AssetAccess::transaction(auth()->user(), $type, write: true))
                        <a class="link" href="{{ route('asset.transactions.create', ['type' => 'assignment', 'reason' => 'return', 'holder' => 'unassigned']) }}">Periksa pengembalian</a>
                    @endif
                </p>
            @endif
            @if ($holders->isEmpty())
                <p class="px-4 py-6 text-[13px] text-muted">Belum ada aset yang dipegang karyawan.</p>
            @else
                <ul class="grid gap-px bg-line-2 sm:grid-cols-2 xl:grid-cols-3">
                    @foreach ($holders as $assets)
                        @php
                            $holder = $assets->first()->holder;
                            $grouped = $assets->groupBy(fn ($a) => $a->item->name)->map->count();
                        @endphp
                        <li class="flex gap-3 bg-surface px-4 py-2.5">
                            <x-avatar :employee="$holder" />
                            <div class="min-w-0 flex-1 text-[13px]">
                                <p class="flex justify-between gap-2"><b class="truncate">{{ $holder->full_name }}</b><span class="num shrink-0 text-xs text-muted">{{ $assets->count() }} unit</span></p>
                                <p class="truncate text-xs text-muted">{{ $holder->employee_number }}{{ $holder->unit ? ', '.$holder->unit->name : '' }}</p>
                                <p class="mt-1.5 flex flex-wrap gap-1">
                                    @foreach ($grouped as $itemName => $itemQty)<span class="pill pill-info text-[11px]">{{ $itemName }} &times; {{ $itemQty }}</span>@endforeach
                                </p>
                                <p class="mt-1 flex flex-wrap gap-1">
                                    @foreach ($assets as $asset)<a href="{{ route('asset.assets.show', $asset) }}" title="{{ $asset->item->name }}" class="num rounded bg-mist px-1.5 py-0.5 text-[11px] font-semibold hover:bg-fiber-soft">{{ $asset->asset_tag }}</a>@endforeach
                                </p>
                                @if (\App\Services\AssetAccess::transaction(auth()->user(), $type, write: true))
                                    <a class="link mt-2 inline-block text-xs" href="{{ route('asset.transactions.create', ['type' => 'assignment', 'reason' => 'return', 'holder' => $holder->id]) }}">Kembalikan aset</a>
                                @endif
                            </div>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>
    @endif

    <div class="panel">
        <div class="flex flex-wrap items-center gap-2 border-b border-line-2 px-4 py-3">
            <span class="text-[13px] font-semibold">{{ $transactions->count() }} dokumen</span>
            <form method="GET" class="flex items-center gap-2" role="search">
                <input type="hidden" name="month" value="{{ $month->format('Y-m') }}">
                <x-input name="q" type="search" :value="$search" placeholder="Nomor, referensi, atau nama" aria-label="Cari dokumen aset" maxlength="100" class="input-sm max-w-64" />
                <button class="btn" type="submit">Cari</button>
            </form>
            <div class="sm:ml-auto"><x-month-nav :month="$month" route="asset.transactions.index" :params="['type' => $type]" /></div>
        </div>
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>Dokumen</th><th>Alasan</th><th>Rincian</th><th class="text-right">Unit</th>@if ($valueLabel)<th class="text-right">{{ $valueLabel }}</th>@endif<th>Dicatat oleh</th></tr></thead>
                <tbody>
                    @forelse ($transactions as $transaction)
                        <tr data-row>
                            <td class="whitespace-nowrap"><a class="link num font-semibold" data-main href="{{ route('asset.transactions.show', $transaction) }}">{{ $transaction->number }}</a><span class="num block text-xs text-muted">{{ $transaction->transacted_on->translatedFormat('j M Y') }}</span></td>
                            <td class="whitespace-nowrap">{{ $reasons[$transaction->reason] ?? $transaction->reason }}</td>
                            <td class="min-w-52">
                                @if ($transaction->employee)<b>{{ $transaction->employee->full_name }}</b><span class="block text-xs text-muted">{{ $transaction->employee->employee_number }}</span>@endif
                                @if ($transaction->destination){{ $transaction->branch?->name ?? 'Cabang asal' }} → {{ $transaction->destination->name }}@elseif (! $transaction->employee && $transaction->branch){{ $transaction->branch->name }}@endif
                                @if ($transaction->counterparty)<span class="block text-xs text-muted">{{ $transaction->counterparty }}</span>@endif
                                @if ($transaction->reference)<span class="num block text-xs text-muted">Ref. {{ $transaction->reference }}</span>@endif
                            </td>
                            <td class="num text-right">{{ $transaction->lines_count }}</td>
                            @if ($valueLabel)<td class="num text-right whitespace-nowrap">{{ (float) $transaction->total_value != 0 ? $rupiah($transaction->total_value) : '–' }}</td>@endif
                            <td class="whitespace-nowrap text-muted">{{ $transaction->author?->name ?? '–' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="{{ $valueLabel ? 6 : 5 }}" class="py-12! text-center text-muted">Belum ada {{ mb_strtolower($title) }} pada {{ $month->translatedFormat('F Y') }}.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</x-layouts.app>
