@php
    use App\Services\AccountingLedger;
    $money = fn ($amount) => 'Rp '.number_format((float) $amount, 0, ',', '.');
    $month = $trend[array_key_last($trend)];
    $profit = $month['revenue'] - $month['expense'];
    $overdue = $aging->except('current')->sum(fn ($bucket) => $bucket->sum());
    $peak = max(1, collect($trend)->max(fn ($point) => max(abs($point['revenue']), abs($point['expense']))));
    $page = fn ($section, $query = []) => route('accounting.section', [$section, ...$query]);
    $monthRange = ['from' => $month['from'], 'to' => $month['to']];
@endphp

<x-layouts.app title="Overview Accounting">
    <x-page-head title="Overview Accounting" :meta="'Posisi per '.$today->translatedFormat('j F Y')">
        <a class="btn" href="{{ route('accounting.reports') }}"><x-icon name="report" />Laporan keuangan</a>
    </x-page-head>

    @if ($includesExamples)
        <p class="announcement mb-3 px-4 py-3 text-sm" role="note"><strong>Memuat data contoh.</strong> Angka pada Overview dan laporan mencakup transaksi contoh yang tersimpan di buku besar.</p>
    @endif

    <section class="grid grid-cols-2 gap-3 lg:grid-cols-3 xl:grid-cols-6" aria-label="Ringkasan keuangan">
        <x-stat label="Kas & Bank" icon="bank" prefix="Rp" suffix="juta" :value="$cash / 1_000_000" :href="$page('cash-bank', $monthRange)">{{ $money($cash) }}</x-stat>
        <x-stat label="Piutang usaha" icon="arrow-in" prefix="Rp" suffix="juta" :value="($outstanding['invoice'] ?? 0) / 1_000_000" :href="$page('receivables')" :order="1">{{ $money($outstanding['invoice'] ?? 0) }}</x-stat>
        <x-stat label="Utang usaha" icon="arrow-out" prefix="Rp" suffix="juta" :value="($outstanding['bill'] ?? 0) / 1_000_000" :href="$page('payables')" :order="2">{{ $money($outstanding['bill'] ?? 0) }}</x-stat>
        <x-stat label="Laba bulan ini" icon="report" prefix="Rp" suffix="juta" :value="$profit / 1_000_000" :href="route('accounting.reports', ['statement' => 'profit', ...$monthRange])" :order="3" :alert="$profit < 0">{{ $money($profit) }}</x-stat>
        <x-stat label="Lewat jatuh tempo" icon="clock" prefix="Rp" suffix="juta" :value="$overdue / 1_000_000" :order="4" :alert="$overdue > 0">Utang dan piutang</x-stat>
        <x-stat label="Draf dokumen" icon="edit" :value="$drafts" :order="5" :alert="$drafts > 0">Invoice dan tagihan</x-stat>
    </section>

    <div class="mt-3 grid grid-cols-1 gap-3 xl:grid-cols-[minmax(0,1fr)_22rem]">
        <section class="panel overflow-hidden">
            <div class="panel-head">
                <h2 class="panel-title">Pendapatan & beban</h2>
                <div class="flex flex-wrap gap-3 text-xs text-muted">
                    <span><i class="mr-1 inline-block size-2 rounded-full bg-fiber"></i>Pendapatan</span>
                    <span><i class="mr-1 inline-block size-2 rounded-full bg-amber"></i>Beban</span>
                </div>
            </div>
            <div class="overflow-x-auto px-4 pt-4 pb-3">
                <div class="grid min-w-[18rem] grid-cols-6 gap-2">
                    @foreach ($trend as $point)
                        <a href="{{ route('accounting.reports', ['statement' => 'profit', 'from' => $point['from'], 'to' => $point['to']]) }}" class="group grid gap-2 text-center text-xs text-muted hover:text-fiber-ink" aria-label="{{ $point['label'] }} · Pendapatan {{ $money($point['revenue']) }} · Beban {{ $money($point['expense']) }}">
                            <span class="flex h-36 items-end justify-center gap-1 border-b border-line-2">
                                @foreach (['revenue' => 'bg-fiber', 'expense' => 'bg-amber'] as $key => $color)
                                    <span class="grow-y w-3 rounded-t sm:w-5 {{ $color }} {{ $point[$key] < 0 ? 'opacity-55' : '' }}" style="height: {{ abs($point[$key]) / $peak * 100 }}%" title="{{ $money($point[$key]) }}"></span>
                                @endforeach
                            </span>
                            <span>{{ $point['label'] }}</span>
                        </a>
                    @endforeach
                </div>
            </div>
        </section>

        <section class="panel">
            <div class="panel-head"><h2 class="panel-title">Arus kas bulan berjalan</h2><span class="text-xs text-muted">{{ $month['label'] }}</span></div>
            <dl class="grid gap-3 px-4 py-3 text-sm">
                @foreach (AccountingLedger::FLOWS as $key => $label)
                    <div class="flex justify-between gap-2"><dt class="text-muted">{{ $label }}</dt><dd class="num font-semibold">{{ $money($cashFlow[$key] ?? 0) }}</dd></div>
                @endforeach
                <div class="flex justify-between gap-2 border-t border-line-2 pt-3"><dt class="font-semibold">Perubahan kas bersih</dt><dd class="num font-semibold">{{ $money($cashFlow->sum()) }}</dd></div>
            </dl>
        </section>
    </div>

    <div class="mt-3 grid grid-cols-1 gap-3 xl:grid-cols-2">
        <section class="panel">
            <div class="panel-head"><h2 class="panel-title">Umur utang & piutang</h2></div>
            <div class="table-wrap"><table class="table">
                <thead><tr><th>Jatuh tempo</th><th class="text-right">Piutang</th><th class="text-right">Utang</th></tr></thead>
                <tbody>
                    @foreach (['current' => 'Belum lewat jatuh tempo', 'late_30' => 'Lewat 1–30 hari', 'late_60' => 'Lewat 31–60 hari', 'late_more' => 'Lewat lebih dari 60 hari'] as $bucket => $label)
                        <tr><td>{{ $label }}</td><td class="num text-right">{{ $money($aging[$bucket]['invoice'] ?? 0) }}</td><td class="num text-right">{{ $money($aging[$bucket]['bill'] ?? 0) }}</td></tr>
                    @endforeach
                </tbody>
            </table></div>
        </section>
        <section class="panel">
            <div class="panel-head"><h2 class="panel-title">Perlu ditindaklanjuti</h2><span class="text-xs text-muted">Lewat tempo atau 7 hari ke depan</span></div>
            <div class="table-wrap"><table class="table">
                <thead><tr><th>Dokumen</th><th>Jatuh tempo</th><th class="text-right">Sisa</th></tr></thead>
                <tbody>
                    @forelse ($dueSoon as $document)
                        <tr><td><a class="link" href="{{ route('accounting.documents.print', $document->id) }}">{{ $document->number }}</a><span class="block text-xs text-muted">{{ $document->party }}</span></td>
                            <td @class(['text-danger' => $document->due_date < $today->toDateString()])>{{ \Carbon\CarbonImmutable::parse($document->due_date)->translatedFormat('j M Y') }}</td>
                            <td class="num text-right">{{ $money($document->amount + $document->tax - $document->paid) }}</td></tr>
                    @empty
                        <tr><td colspan="3" class="text-muted">Belum ada dokumen yang perlu ditindaklanjuti.</td></tr>
                    @endforelse
                </tbody>
            </table></div>
        </section>
    </div>

    <section class="panel mt-3">
        <div class="panel-head"><h2 class="panel-title">Jurnal terbaru</h2><a class="link text-sm" href="{{ $page('ledger') }}">Buka Buku Besar</a></div>
        <div class="table-wrap"><table class="table">
            <thead><tr><th>Tanggal</th><th>Jurnal</th><th>Keterangan</th></tr></thead>
            <tbody>
                @forelse ($recentJournals as $journal)
                    <tr><td>{{ \Carbon\CarbonImmutable::parse($journal->date)->translatedFormat('j M Y') }}</td><td class="num">#{{ $journal->id }}</td><td>{{ $journal->description }}</td></tr>
                @empty
                    <tr><td colspan="3" class="text-muted">Belum ada jurnal yang diposting.</td></tr>
                @endforelse
            </tbody>
        </table></div>
    </section>
</x-layouts.app>
