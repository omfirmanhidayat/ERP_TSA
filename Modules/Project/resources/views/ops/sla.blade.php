@php
    $showAmounts = auth()->user()->can('project.amounts.view');
    $rupiah = fn ($value) => $showAmounts ? 'Rp'.number_format((int) $value, 0, ',', '.') : 'Rp •••';
    $target = $target !== null ? (float) $target : null;
    $percent = fn ($value) => $value === null ? '—' : rtrim(rtrim(number_format($value, 1, ',', '.'), '0'), ',').'%';
@endphp
<form method="GET" data-filter class="panel mb-3 flex flex-wrap items-center gap-2 p-3">
    <input type="hidden" name="tab" value="sla">
    <label class="text-[13px] font-semibold" for="sla-month">Bulan</label>
    <input id="sla-month" type="month" name="month" value="{{ $month->format('Y-m') }}" class="input input-sm w-auto">
    <button class="btn">Tampilkan</button>
    <span class="text-xs text-muted">Target SLA kontrak: {{ $target ? $percent($target) : 'belum diisi di Kontrak › Model tagih & tarif' }}</span>
</form>
<section class="mb-3 grid grid-cols-2 gap-3 lg:grid-cols-4" aria-label="SLA {{ $month->translatedFormat('F Y') }}">
    <x-stat label="Tiket masuk" icon="inbox" :value="$sla['tickets']" :order="0">{{ $sla['closed'] }} ditutup</x-stat>
    <x-stat label="MTTR" icon="clock" suffix="jam" :value="$sla['mttr_hours'] ?? 0" :order="1">Rata-rata lapor sampai selesai</x-stat>
    <x-stat label="Kepatuhan SLA" icon="check" suffix="%" :value="$sla['resolution_percent'] ?? 0" :order="2" :alert="$target && $sla['resolution_percent'] !== null && $sla['resolution_percent'] < $target">Respons {{ $percent($sla['response_percent']) }}</x-stat>
    <x-stat label="Penalti otomatis" icon="warn" prefix="Rp" :value="$showAmounts ? $sla['penalty'] : 0" :order="3" :alert="$sla['late'] > 0">{{ $sla['late'] }} tiket lewat SLA · {{ $sla['repeat'] }} repeat issue</x-stat>
</section>
<div class="grid gap-3 lg:grid-cols-2">
    <section class="panel">
        <div class="panel-head"><h2 class="panel-title">Tren 6 bulan</h2></div>
        <div class="table-wrap"><table class="table">
            <thead><tr><th>Bulan</th><th class="text-right">Tiket</th><th class="text-right">MTTR</th><th class="text-right">Kepatuhan</th><th class="text-right">Penalti</th></tr></thead>
            <tbody>
                @foreach ($trend as [$monthStart, $row])
                    <tr><td>{{ $monthStart->translatedFormat('M Y') }}</td><td class="num text-right">{{ $row['tickets'] }}</td><td class="num text-right">{{ $row['mttr_hours'] ?? '—' }}</td>
                        <td @class(['num text-right', 'text-danger' => $target && $row['resolution_percent'] !== null && $row['resolution_percent'] < $target])>{{ $percent($row['resolution_percent']) }}</td><td class="num text-right">{{ $rupiah($row['penalty']) }}</td></tr>
                @endforeach
            </tbody>
        </table></div>
    </section>
    <section class="panel">
        <div class="panel-head"><div><h2 class="panel-title">Repeat issue</h2><p class="text-xs text-muted">Pelanggan dengan lebih dari satu tiket dalam 30 hari.</p></div></div>
        <div class="table-wrap"><table class="table">
            <thead><tr><th>ID layanan</th><th>Pelanggan</th><th class="text-right">Tiket</th></tr></thead>
            <tbody>
                @forelse ($repeats as $repeat)
                    <tr><td class="num"><a class="link" href="{{ route('project.show', [$project, 'tab' => 'field', 'section' => 'orders', 'q' => $repeat->service_id]) }}">{{ $repeat->service_id }}</a></td><td>{{ $repeat->customer ?? '—' }}</td><td class="num text-right">{{ $repeat->total }}</td></tr>
                @empty
                    <tr><td colspan="3" class="py-6! text-center text-muted">Tidak ada repeat issue.</td></tr>
                @endforelse
            </tbody>
        </table></div>
    </section>
    <section class="panel lg:col-span-2">
        <div class="panel-head"><h2 class="panel-title">Tiket lewat SLA</h2></div>
        <div class="table-wrap"><table class="table">
            <thead><tr><th>Tiket</th><th>Batas SLA</th><th>Selesai</th><th class="text-right">Penalti</th></tr></thead>
            <tbody>
                @forelse ($late as $ticket)
                    <tr><td><a class="num link font-semibold" href="{{ route('project.orders.show', [$project, $ticket->id]) }}">{{ $ticket->number }}</a><span class="block text-xs text-muted">{{ $ticket->title }}{{ $ticket->customer ? ' · '.$ticket->customer : '' }}</span></td>
                        <td class="whitespace-nowrap">{{ \Carbon\CarbonImmutable::parse($ticket->due_at)->translatedFormat('j M H:i') }}</td>
                        <td class="whitespace-nowrap text-danger">{{ \Carbon\CarbonImmutable::parse($ticket->completed_at)->translatedFormat('j M H:i') }}</td>
                        <td class="num text-right">{{ $ticket->penalty_amount ? $rupiah($ticket->penalty_amount) : '—' }}</td></tr>
                @empty
                    <tr><td colspan="4" class="py-6! text-center text-muted">Semua tiket bulan ini selesai dalam SLA.</td></tr>
                @endforelse
            </tbody>
        </table></div>
    </section>
</div>
