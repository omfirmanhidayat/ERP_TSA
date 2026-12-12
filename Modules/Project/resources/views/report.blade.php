@php
    use App\Services\ProjectFieldWork;

    $points = collect($curve['points']);
    $count = max(1, $points->count() - 1);
    [$width, $height, $left, $bottom] = [640, 220, 36, 24];
    $x = fn (int $index) => round($left + ($width - $left - 8) * $index / $count, 1);
    $y = fn (int $value) => round(8 + ($height - $bottom - 8) * (100 - $value) / 100, 1);
    $line = fn (string $key) => $points->map(fn (array $point, int $index) => $point[$key] === null ? null : $x($index).','.$y($point[$key]))->filter()->implode(' ');
    $deviation = $curve['actual'] !== null && $curve['planned'] !== null ? $curve['actual'] - $curve['planned'] : null;
    $shortDate = fn (string $date) => \Carbon\CarbonImmutable::parse($date)->translatedFormat('j M');
    $number = fn ($value) => rtrim(rtrim(number_format((float) $value, 3, ',', '.'), '0'), ',');
    $monthStart = \Carbon\CarbonImmutable::parse($reportMonth.'-01');
@endphp
<section class="mb-3 grid grid-cols-2 gap-3 lg:grid-cols-4" aria-label="Ringkasan laporan">
    <x-stat label="Progres fisik" icon="check" suffix="%" :value="$curve['actual'] ?? 0" :order="0">{{ $curve['actual'] === null ? 'Belum ada pekerjaan bertarget' : 'Dari volume terpasang' }}</x-stat>
    <x-stat label="Rencana hari ini" icon="calendar" suffix="%" :value="$curve['planned'] ?? 0" :order="1">{{ $curve['planned'] === null ? 'Isi jadwal atau tanggal selesai' : 'Dari jadwal pekerjaan' }}</x-stat>
    <x-stat label="Deviasi" icon="flow" suffix="%" :value="$deviation ?? 0" :order="2" :alert="$deviation !== null && $deviation < -10">{{ $deviation === null ? '—' : ($deviation < 0 ? 'Terlambat dari rencana' : 'Sesuai atau lebih cepat') }}</x-stat>
    @if ($profit)
        <x-stat label="Margin" icon="wallet" suffix="%" :value="$profit['margin'] ?? 0" :order="3" :alert="$profit['profit'] < 0">Laba {{ $money($profit['profit']) }}</x-stat>
    @endif
</section>

<section class="panel mb-4">
    <div class="panel-head">
        <div>
            <h2 class="panel-title">Kurva S · rencana vs aktual</h2>
            <p class="text-xs text-muted">Rencana dari jadwal pekerjaan di Timeline; aktual dari volume laporan progres harian terhadap target tiap pekerjaan.</p>
        </div>
        <button type="button" class="btn no-print" onclick="window.print()"><x-icon name="printer" class="size-4" />Cetak</button>
    </div>
    @if ($curve['planned'] === null && $curve['actual'] === null)
        <p class="p-6 text-center text-sm text-muted">Susun jadwal pekerjaan di Timeline dan daftar pekerjaan bertarget di tab Pekerjaan untuk melihat kurva S.</p>
    @else
        <div class="overflow-x-auto p-4">
            <svg viewBox="0 0 {{ $width }} {{ $height }}" class="h-auto w-full min-w-[32rem]" role="img" aria-label="Kurva S rencana dan aktual">
                @foreach ([0, 25, 50, 75, 100] as $tick)
                    <line x1="{{ $left }}" x2="{{ $width - 8 }}" y1="{{ $y($tick) }}" y2="{{ $y($tick) }}" class="stroke-line-2" stroke-width="1" />
                    <text x="{{ $left - 6 }}" y="{{ $y($tick) + 4 }}" text-anchor="end" class="fill-muted text-[10px]">{{ $tick }}%</text>
                @endforeach
                @foreach ($points as $index => $point)
                    @if ($index === 0 || $index === $count || $index % max(1, (int) ceil($count / 6)) === 0)
                        <text x="{{ $x($index) }}" y="{{ $height - 6 }}" text-anchor="middle" class="fill-muted text-[10px]">{{ $shortDate($point['date']) }}</text>
                    @endif
                @endforeach
                @if ($line('planned'))<polyline points="{{ $line('planned') }}" fill="none" class="stroke-muted" stroke-width="2" stroke-dasharray="5 4" />@endif
                @if ($line('actual'))<polyline points="{{ $line('actual') }}" fill="none" class="stroke-fiber" stroke-width="2.5" stroke-linejoin="round" />@endif
                @foreach ($points as $index => $point)
                    @if ($point['actual'] !== null)<circle cx="{{ $x($index) }}" cy="{{ $y($point['actual']) }}" r="2.5" class="fill-fiber"><title>{{ $shortDate($point['date']) }} · aktual {{ $point['actual'] }}%@if ($point['planned'] !== null) · rencana {{ $point['planned'] }}%@endif</title></circle>@endif
                @endforeach
            </svg>
            <p class="mt-2 flex flex-wrap gap-4 text-xs text-muted">
                <span class="inline-flex items-center gap-1.5"><span class="inline-block h-0.5 w-5 border-t-2 border-dashed border-muted"></span>Rencana</span>
                <span class="inline-flex items-center gap-1.5"><span class="inline-block h-0.5 w-5 bg-fiber"></span>Aktual</span>
            </p>
        </div>
        <details class="border-t border-line-2">
            <summary class="cursor-pointer px-4 py-2.5 text-sm font-semibold">Tabel kurva S</summary>
            <div class="table-wrap"><table class="table">
                <thead><tr><th>Tanggal</th><th class="text-right">Rencana</th><th class="text-right">Aktual</th><th class="text-right">Deviasi</th></tr></thead>
                <tbody>
                    @foreach ($points as $point)
                        <tr>
                            <td>{{ \Carbon\CarbonImmutable::parse($point['date'])->translatedFormat('j M Y') }}</td>
                            <td class="num text-right">{{ $point['planned'] === null ? '—' : $point['planned'].'%' }}</td>
                            <td class="num text-right">{{ $point['actual'] === null ? '—' : $point['actual'].'%' }}</td>
                            <td @class(['num text-right', 'text-danger' => $point['actual'] !== null && $point['planned'] !== null && $point['actual'] < $point['planned']])>{{ $point['actual'] !== null && $point['planned'] !== null ? ($point['actual'] - $point['planned']).'%' : '—' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table></div>
        </details>
    @endif
</section>

@if ($profit)
    <section class="panel mb-4">
        <div class="panel-head"><div><h2 class="panel-title">Profitabilitas</h2><p class="text-xs text-muted">Pendapatan dan beban dari jurnal Accounting yang diposting ke project ini.</p></div></div>
        <dl class="grid grid-cols-2 gap-px bg-line-2 sm:grid-cols-3 lg:grid-cols-5">
            @foreach ([
                'Nilai kontrak' => $profit['contract'], 'Pendapatan' => $profit['revenue'], 'Beban' => $profit['expense'], 'Laba kotor' => $profit['profit'], 'Pagu' => $profit['budget'],
                'Invoice terposting' => $profit['billed'], 'Sudah diterima' => $profit['received'], 'Piutang' => $profit['receivable'],
            ] as $label => $amount)
                <div class="bg-surface p-4"><dt class="text-xs text-muted">{{ $label }}</dt><dd @class(['num mt-1 font-semibold', 'text-danger' => $amount !== null && $amount < 0])>{{ $amount === null ? '—' : $money($amount) }}</dd></div>
            @endforeach
            <div class="bg-surface p-4"><dt class="text-xs text-muted">Margin</dt><dd class="num mt-1 font-semibold">{{ $profit['margin'] === null ? '—' : $profit['margin'].'%' }}</dd></div>
            <div class="bg-surface p-4"><dt class="text-xs text-muted">Serapan pagu</dt><dd class="num mt-1 font-semibold">{{ $profit['budget'] ? round(100 * $profit['expense'] / $profit['budget']).'%' : '—' }}</dd></div>
        </dl>
    </section>
@endif

@if ($cashflow !== null)
    <section class="panel mb-4">
        <div class="panel-head"><div><h2 class="panel-title">Arus kas project</h2><p class="text-xs text-muted">Kas masuk dan keluar per bulan dari jurnal akun kas dan bank yang diposting ke project.</p></div></div>
        <div class="table-wrap"><table class="table">
            <thead><tr><th>Bulan</th><th class="text-right">Kas masuk</th><th class="text-right">Kas keluar</th><th class="text-right">Bersih</th><th class="text-right">Kumulatif</th></tr></thead>
            <tbody>
                @forelse ($cashflow as $row)
                    <tr>
                        <td>{{ \Carbon\CarbonImmutable::parse($row['month'].'-01')->translatedFormat('F Y') }}</td>
                        <td class="num text-right">{{ $money($row['in']) }}</td>
                        <td class="num text-right">{{ $money($row['out']) }}</td>
                        <td @class(['num text-right', 'text-danger' => $row['net'] < 0])>{{ $money($row['net']) }}</td>
                        <td @class(['num text-right font-semibold', 'text-danger' => $row['balance'] < 0])>{{ $money($row['balance']) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="py-8! text-center text-muted">Belum ada transaksi kas yang diposting ke project ini.</td></tr>
                @endforelse
            </tbody>
        </table></div>
    </section>
@endif

@if ($crews !== null)
    <section class="panel mb-4">
        <div class="panel-head">
            <div><h2 class="panel-title">Produktivitas regu</h2><p class="text-xs text-muted">Laporan progres dan WO selesai per regu dalam satu bulan.</p></div>
            <form method="GET" action="{{ route('project.show', $project) }}" class="no-print flex items-center gap-2">
                <input type="hidden" name="tab" value="report">
                <label class="sr-only" for="report_month">Bulan</label>
                <input id="report_month" name="month" type="month" class="input input-sm" value="{{ $reportMonth }}" max="{{ today()->format('Y-m') }}" onchange="this.form.requestSubmit()">
            </form>
        </div>
        <div class="table-wrap"><table class="table">
            <thead><tr><th>Regu</th><th class="text-right">Anggota</th><th class="text-right">Hari aktif</th><th class="text-right">Laporan</th><th class="text-right">WO selesai</th><th class="text-right">WO / hari</th><th>Volume terpasang</th></tr></thead>
            <tbody>
                @forelse ($crews as $crew)
                    <tr>
                        <td><span class="font-semibold">{{ $crew->name }}</span><span class="block text-xs text-muted">{{ $crew->leader ?? 'Tanpa ketua' }}</span></td>
                        <td class="num text-right">{{ $crew->members }}</td>
                        <td class="num text-right">{{ $crew->days }}</td>
                        <td class="num text-right">{{ $crew->reports }}</td>
                        <td class="num text-right font-semibold">{{ $crew->orders }}</td>
                        <td class="num text-right">{{ $crew->per_day === null ? '—' : str_replace('.', ',', (string) $crew->per_day) }}</td>
                        <td class="text-sm">
                            @forelse ($crew->volumes as $volume)
                                <span class="block"><span class="num">{{ ProjectFieldWork::quantity($volume['milli']) }} {{ $volume['unit'] }}</span> <span class="text-muted">{{ $volume['name'] }}</span></span>
                            @empty
                                <span class="text-muted">—</span>
                            @endforelse
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="py-8! text-center text-muted">Belum ada regu. Bentuk regu di tab Tim.</td></tr>
                @endforelse
            </tbody>
        </table></div>
        <p class="border-t border-line-2 px-4 py-2.5 text-xs text-muted">Periode {{ $monthStart->translatedFormat('j M') }} – {{ $monthStart->endOfMonth()->translatedFormat('j M Y') }}.</p>
    </section>
@endif

@if ($materials !== null)
    <section class="panel">
        <div class="panel-head">
            <div><h2 class="panel-title">Material vs BOQ</h2><p class="text-xs text-muted">Pemakaian bersih dari Inventory dibanding volume BOQ di RAB.</p></div>
            <a class="btn no-print" href="{{ route('project.show', [$project, 'tab' => 'inventory']) }}">Rincian material</a>
        </div>
        <div class="table-wrap"><table class="table">
            <thead><tr><th>Barang</th><th class="text-right">BOQ</th><th class="text-right">Terpakai</th><th class="w-40">Pemakaian</th></tr></thead>
            <tbody>
                @forelse ($materials as $item)
                    @php($used = $item->planned ? (int) round(100 * $item->net / $item->planned) : null)
                    <tr>
                        <td><span class="font-semibold">{{ $item->name }}</span><span class="num block text-xs text-muted">{{ $item->code }}</span></td>
                        <td class="num text-right whitespace-nowrap">{{ $item->planned === null ? '—' : $number($item->planned).' '.$item->unit }}</td>
                        <td class="num text-right whitespace-nowrap">{{ $number($item->net) }} {{ $item->unit }}</td>
                        <td>@if ($used !== null)<div class="flex items-center gap-2"><div class="h-1.5 flex-1 rounded-full bg-mist"><div @class(['h-1.5 rounded-full', 'bg-danger' => $used > 100, 'bg-fiber' => $used <= 100]) style="width: {{ min(100, $used) }}%"></div></div><span class="num text-xs">{{ $used }}%</span></div>@else<span class="text-xs text-muted">Tidak ada di BOQ</span>@endif</td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="py-8! text-center text-muted">Belum ada material yang keluar ke project ini.</td></tr>
                @endforelse
            </tbody>
        </table></div>
    </section>
@endif
