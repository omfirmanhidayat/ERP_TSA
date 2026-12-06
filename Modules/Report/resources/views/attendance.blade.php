@php $filters = ['q', 'unit', 'position']; @endphp
<x-layouts.app title="Laporan kehadiran">
    <x-page-head :title="'Laporan kehadiran '.$month->translatedFormat('F Y')" meta="Ringkasan kehadiran setiap karyawan dalam sebulan. Hari kerja dihitung sampai hari ini: hadir, terlambat, cuti, izin, dan tanpa keterangan. Libur dan hari yang belum lewat tidak dihitung.">
        <x-month-nav :month="$month" route="report.attendance" />
        <a href="{{ route('report.attendance.export', [...request()->only($filters), 'month' => $month->format('Y-m')]) }}" class="btn"><x-icon name="download" class="size-4" />Unduh Excel</a>
    </x-page-head>

    <div class="mb-3 grid grid-cols-2 gap-3 lg:grid-cols-4">
        <x-stat label="Tingkat kehadiran" icon="check" :value="$stats['rate']" suffix="%" :order="0">{{ $stats['employees'] }} karyawan</x-stat>
        <x-stat label="Terlambat" icon="clock" :value="$stats['late']" suffix="kali" :order="1">{{ number_format($stats['late_minutes'], 0, ',', '.') }} menit total</x-stat>
        <x-stat label="Cuti dan izin" icon="calendar" :value="$stats['excused']" suffix="hari" :order="2">disetujui</x-stat>
        <x-stat label="Tanpa keterangan" icon="warn" :value="$stats['absent']" suffix="hari" :order="3" :alert="$stats['absent'] > 0">tidak absen dan tanpa pengajuan</x-stat>
    </div>

    <div class="panel">
        <form method="GET" data-filter class="flex flex-wrap items-center gap-2 border-b border-line-2 px-4 py-3">
            <input type="hidden" name="month" value="{{ $month->format('Y-m') }}">
            @include('report::_employee-filters')
            @if (request()->hasAny($filters))<a href="{{ route('report.attendance', ['month' => $month->format('Y-m')]) }}" class="text-[13px] font-semibold text-fiber hover:underline">Hapus saringan</a>@endif
            <a href="{{ route('hris.attendance.recap', ['month' => $month->format('Y-m')]) }}" class="text-[13px] font-semibold text-fiber hover:underline sm:ml-auto">Lihat kisi harian</a>
        </form>
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>Karyawan</th><th>Jabatan</th><th class="text-right">Hari kerja</th><th class="text-right">Hadir</th><th class="text-right">Terlambat</th><th class="text-right">Cuti</th><th class="text-right">Izin</th><th class="text-right">Tanpa ket.</th><th class="text-right">Jam kerja</th><th class="w-40">Kehadiran</th></tr></thead>
                <tbody>
                    @forelse ($rows as $row)
                        <tr>
                            <td class="min-w-44"><a class="font-semibold hover:underline" href="{{ route('hris.employees.show', ['employee' => $row->employee, 'tab' => 'attendance', 'month' => $month->format('Y-m')]) }}">{{ $row->employee->full_name }}</a><span class="block text-xs text-muted">{{ $row->employee->employee_number }} · {{ $row->employee->unit?->name ?? 'Tanpa unit' }}</span></td>
                            <td>{{ $row->employee->position?->name ?? $row->employee->job_title ?? '–' }}</td>
                            <td class="num text-right">{{ $row->due }}</td>
                            <td class="num text-right font-semibold">{{ $row->attended }}</td>
                            <td class="num text-right">{{ $row->totals['late'] ?: '–' }}@if ($row->totals['late_minutes'])<span class="block text-xs text-muted">{{ $row->totals['late_minutes'] }} mnt</span>@endif</td>
                            <td class="num text-right">{{ $row->totals['leave'] ?: '–' }}</td>
                            <td class="num text-right">{{ $row->totals['permit'] ?: '–' }}</td>
                            <td @class(['num text-right', 'font-bold text-danger' => $row->totals['absent']])>{{ $row->totals['absent'] ?: '–' }}</td>
                            <td class="num text-right">{{ number_format($row->totals['worked_minutes'] / 60, 1, ',', '.') }}</td>
                            <td>
                                @if ($row->rate === null)
                                    <span class="text-xs text-muted">Belum ada hari kerja</span>
                                @else
                                    <span class="flex items-center gap-2"><span class="h-1.5 flex-1 overflow-hidden rounded-full bg-line-2"><span @class(['block h-full rounded-full', 'bg-ok' => $row->rate >= 95, 'bg-amber' => $row->rate < 95 && $row->rate >= 80, 'bg-danger' => $row->rate < 80]) style="width: {{ $row->rate }}%"></span></span><span class="num w-12 text-right text-xs font-semibold">{{ number_format($row->rate, 1, ',', '.') }}%</span></span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="10" class="py-12! text-center text-muted">Tidak ada karyawan{{ request()->hasAny($filters) ? ' yang cocok dengan saringan' : '' }}.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</x-layouts.app>
