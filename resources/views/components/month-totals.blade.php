@props(['totals'])
<dl {{ $attributes->merge(['class' => 'num flex flex-wrap gap-x-6 gap-y-1 text-[13px]']) }}>
    <div class="flex gap-1.5"><dt class="text-muted">Hadir</dt><dd class="font-bold">{{ $totals['present'] + $totals['late'] }} hari</dd></div>
    <div class="flex gap-1.5"><dt class="text-muted">Terlambat</dt><dd class="font-bold">{{ $totals['late'] }} kali @if ($totals['late_minutes'])<span class="font-normal text-muted">({{ $totals['late_minutes'] }} menit)</span>@endif</dd></div>
    <div class="flex gap-1.5"><dt class="text-muted">Cuti dan izin</dt><dd class="font-bold">{{ $totals['leave'] + $totals['permit'] }}</dd></div>
    <div class="flex gap-1.5"><dt class="text-muted">Tanpa keterangan</dt><dd class="font-bold {{ $totals['absent'] ? 'text-danger' : '' }}">{{ $totals['absent'] }}</dd></div>
    <div class="flex gap-1.5"><dt class="text-muted">Total kerja</dt><dd class="font-bold">{{ intdiv($totals['worked_minutes'], 60) }} jam</dd></div>
</dl>
