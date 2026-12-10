@php
    $planned = $comparison->sum('planned');
    $actual = $comparison->sum('actual');
@endphp
<div class="mb-3 grid grid-cols-2 gap-3 lg:grid-cols-3">
    @foreach (['Total RAB' => $planned, 'Beban aktual' => $actual, 'Sisa RAB' => $planned - $actual] as $label => $amount)
        <div class="panel min-w-0 p-4"><p class="text-sm text-muted">{{ $label }}</p><strong class="num mt-1 block break-words text-xl">{{ $money($amount) }}</strong></div>
    @endforeach
</div>
<section class="panel">
    <div class="panel-head"><h2 class="panel-title">Realisasi per akun beban</h2><span class="text-xs text-muted">Jurnal Project terposting s.d. {{ \Carbon\CarbonImmutable::parse($asOf)->translatedFormat('j M Y') }}</span></div>
    <div class="table-wrap"><table class="table">
        <thead><tr><th>Akun beban</th><th class="text-right">RAB</th><th class="text-right">Aktual</th><th class="text-right">Sisa</th></tr></thead>
        <tbody>
            @forelse ($comparison as $row)
                @php $balance = $row['actual'] === null ? null : $row['planned'] - $row['actual']; @endphp
                <tr>
                    <td>{{ $row['label'] }}@if (! $row['planned'] && $row['actual'])<span class="block text-xs text-muted">Belum dianggarkan pada akun ini</span>@endif</td>
                    <td class="num text-right whitespace-nowrap">{{ $money($row['planned']) }}</td>
                    <td class="num text-right whitespace-nowrap">{{ $row['actual'] === null ? '—' : $money($row['actual']) }}</td>
                    <td @class(['num text-right whitespace-nowrap', 'text-danger' => $balance < 0])>{{ $balance === null ? '—' : $money($balance) }}</td>
                </tr>
            @empty
                <tr><td colspan="4" class="text-muted">Belum ada RAB atau jurnal beban untuk project ini.</td></tr>
            @endforelse
        </tbody>
    </table></div>
</section>
