@php
    use App\Services\AccountingStatements;
    $format = fn ($amount) => $amount === null ? '' : match (true) {
        $amount < 0 => '(Rp '.number_format(-$amount, 0, ',', '.').')',
        $amount > 0 => 'Rp '.number_format($amount, 0, ',', '.'),
        default => '–',
    };
    $query = ['from' => $from->toDateString(), 'to' => $to->toDateString(), 'zeros' => (int) $zeros];
    $hasTotal = $statement === 'profit';
@endphp

<x-layouts.app title="Financial Reports">
    <div class="no-print">
        <x-page-head title="Financial Reports" meta="Bandingkan tiap bulan dari jurnal yang sudah diposting.">
            <a class="btn" href="{{ route('accounting.section', 'fixed-assets') }}">Register aset</a>
            <button class="btn" type="button" onclick="window.print()"><x-icon name="printer" />Cetak / Simpan PDF</button>
        </x-page-head>

        <nav class="tabs panel mb-3" aria-label="Jenis laporan keuangan">
            @foreach (['balance' => 'Neraca', 'profit' => 'Laba Rugi', 'cash' => 'Arus Kas'] as $key => $label)
                <a class="tab" href="{{ route('accounting.reports', [...$query, 'statement' => $key]) }}" @if ($key === $statement) aria-current="true" @endif>{{ $label }}</a>
            @endforeach
        </nav>

        <form method="GET" action="{{ route('accounting.reports') }}" class="panel mb-4 flex flex-wrap items-end gap-3 p-4">
            <input type="hidden" name="statement" value="{{ $statement }}">
            <x-field name="start_month" label="Bulan awal laporan"><x-input name="start_month" type="month" :value="$from->format('Y-m')" required /></x-field>
            <x-field name="end_month" label="Bulan akhir laporan"><x-input name="end_month" type="month" :value="$to->format('Y-m')" required /></x-field>
            @if ($statement !== 'cash')
                <label class="mb-1 flex items-center gap-2 text-sm"><input type="checkbox" class="check" name="zeros" value="1" @checked($zeros)>Tampilkan akun nol</label>
            @endif
            <button class="btn">Tampilkan</button>
        </form>
    </div>

    <article class="panel print-sheet accounting-print accounting-statement {{ count($periods) > 8 ? 'accounting-statement-wide' : '' }}">
        @include('accounting::print-letterhead', ['heading' => AccountingStatements::TITLES[$statement], 'dataNotice' => $includesExamples ? 'Memuat data contoh' : null])
        <div class="border-b border-line-2 px-5 py-3 text-[13px] text-muted sm:px-8">
            <div class="font-semibold text-ink">{{ $from->translatedFormat('d M Y') }} – {{ $to->translatedFormat('d M Y') }}</div>
            <div>Seluruh perusahaan · IDR</div>
        </div>

        <div class="table-wrap">
            <table class="table">
                <caption class="sr-only">{{ AccountingStatements::TITLES[$statement] }} dalam rupiah</caption>
                <thead>
                    <tr>
                        <th scope="col" class="w-52">Uraian</th>
                        @foreach ($periods as $period)
                            <th scope="col" class="num text-right whitespace-nowrap">{{ $period }}</th>
                        @endforeach
                        @if ($hasTotal)<th scope="col" class="num text-right whitespace-nowrap">Total</th>@endif
                    </tr>
                </thead>
                <tbody>
                    @foreach ($rows as $row)
                        <tr @class([
                            'bg-mist text-headline' => $row['style'] === 'section',
                            'bg-pearl font-semibold' => $row['style'] === 'group',
                            'border-t border-line font-semibold' => $row['style'] === 'subtotal',
                            'border-y border-line bg-fiber-soft font-semibold' => $row['style'] === 'total',
                        ])>
                            <th scope="row" @class(['min-w-48 whitespace-normal text-left text-ink!', 'ps-8! font-normal' => $row['style'] === 'account'])>{{ $row['label'] }}</th>
                            @foreach ($row['values'] as $value)
                                <td class="num text-right whitespace-nowrap">{{ $format($value) }}</td>
                            @endforeach
                            @if ($hasTotal)
                                <td class="num text-right whitespace-nowrap font-semibold">{{ $row['values'][0] === null ? '' : $format($row['total']) }}</td>
                            @endif
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <footer class="px-4 py-3 text-xs text-muted sm:px-6">
            {{ match ($statement) {
                'balance' => 'Saldo aset, liabilitas, dan ekuitas pada akhir setiap kolom. Laba tahun ini bersifat kumulatif sejak Januari.',
                'profit' => 'Pendapatan dan beban selama bulan yang ditampilkan. Kolom Total menjumlahkan seluruh bulan pada periode pilihan.',
                'cash' => 'Perubahan saldo kas menurut klasifikasi jurnal. Mutasi antar akun kas dan bank tidak mengubah total kas.',
            } }}
        </footer>
    </article>

    <style>
        .accounting-statement th, .accounting-statement td { padding-inline: 0.55rem; }
        @media print {
            @page accounting-statement { size: A4 landscape; }
            @page accounting-statement-wide { size: A3 landscape; }
            body:has(.accounting-statement) { page: accounting-statement; }
            body:has(.accounting-statement-wide) { page: accounting-statement-wide; }
            .accounting-statement .table :is(th, td) {
                padding: 2pt 4pt !important; min-width: 0; font-size: 8pt; line-height: 1.25; color: black;
            }

        }
    </style>
</x-layouts.app>
