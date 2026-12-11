@php
    $planned = (float) $comparison->sum('planned');
    $actual = (float) $comparison->sum('actual');
    $remaining = $planned - $actual;
    $absorption = $planned > 0 ? round($actual / $planned * 100, 1) : 0;
@endphp
<div class="mb-3 grid grid-cols-2 gap-3 lg:grid-cols-4">
    <x-stat label="Total RAB" icon="wallet" prefix="Rp" :value="$planned" :order="0">{{ $comparison->where('planned', '>', 0)->count() }} pos teranggarkan</x-stat>
    <x-stat label="Beban Aktual" icon="bank" prefix="Rp" :value="$actual" :order="1">s.d. {{ \Carbon\CarbonImmutable::parse($asOf)->translatedFormat('j M Y') }}</x-stat>
    <x-stat label="Sisa RAB" icon="scale" prefix="Rp" :value="$remaining" :order="2" :alert="$remaining < 0">{{ $remaining < 0 ? 'Melebihi anggaran' : 'Dalam batas anggaran' }}</x-stat>
    <x-stat label="Serapan Anggaran" icon="activity" suffix="%" :value="$absorption" :order="3" :alert="$absorption > 100">{{ $absorption > 100 ? 'Over budget' : 'Realisasi terhadap RAB' }}</x-stat>
</div>

<section class="panel">
    <div class="panel-head">
        <h2 class="panel-title">Realisasi per akun beban</h2>
        <span class="text-xs text-muted">Jurnal Project terposting s.d. {{ \Carbon\CarbonImmutable::parse($asOf)->translatedFormat('j M Y') }}</span>
    </div>
    <div class="table-wrap"><table class="table">
        <thead><tr><th>Akun beban</th><th class="text-right">RAB</th><th class="text-right">Aktual</th><th class="text-right">Sisa</th><th class="w-36 text-right">Serapan</th></tr></thead>
        <tbody>
            @forelse ($comparison as $row)
                @php
                    $balance = $row['actual'] === null ? null : $row['planned'] - $row['actual'];
                    $pct = $row['planned'] > 0 && $row['actual'] !== null ? round($row['actual'] / $row['planned'] * 100, 1) : null;
                @endphp
                <tr>
                    <td>{{ $row['label'] }}@if (! $row['planned'] && $row['actual'])<span class="block text-xs text-muted">Belum dianggarkan pada akun ini</span>@endif</td>
                    <td class="num text-right whitespace-nowrap">{{ $money($row['planned']) }}</td>
                    <td class="num text-right whitespace-nowrap">{{ $row['actual'] === null ? '—' : $money($row['actual']) }}</td>
                    <td @class(['num text-right whitespace-nowrap', 'text-danger font-semibold' => $balance !== null && $balance < 0])>{{ $balance === null ? '—' : $money($balance) }}</td>
                    <td class="num text-right whitespace-nowrap">
                        @if ($pct !== null)
                            <div class="flex items-center justify-end gap-2">
                                <span class="h-1.5 w-16 overflow-hidden rounded-full bg-mist"><span class="block h-full rounded-full {{ $pct > 100 ? 'bg-danger' : 'bg-fiber' }}" style="width: {{ min(100, max(0, $pct)) }}%"></span></span>
                                <span @class(['text-xs font-medium', 'text-danger' => $pct > 100])>{{ number_format($pct, 1, ',', '.') }}%</span>
                            </div>
                        @else
                            <span class="text-muted">—</span>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="5" class="py-12! text-center text-muted">Belum ada RAB atau jurnal beban untuk project ini.</td></tr>
            @endforelse
        </tbody>
        @if ($comparison->isNotEmpty())
            <tfoot class="border-t border-line-2 bg-mist/40 font-semibold">
                <tr>
                    <td>Total</td>
                    <td class="num text-right whitespace-nowrap">{{ $money($planned) }}</td>
                    <td class="num text-right whitespace-nowrap">{{ $money($actual) }}</td>
                    <td @class(['num text-right whitespace-nowrap', 'text-danger' => $remaining < 0])>{{ $money($remaining) }}</td>
                    <td class="num text-right whitespace-nowrap">{{ number_format($absorption, 1, ',', '.') }}%</td>
                </tr>
            </tfoot>
        @endif
    </table></div>
</section>
