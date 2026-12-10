@php
    $rupiah = fn ($amount) => 'Rp '.number_format((float) $amount, 0, ',', '.');
    $count = fn ($value) => number_format((float) $value, 0, ',', '.');
    $monthQuery = ['month' => $month->format('Y-m')];
    $requestIcons = ['leave' => 'calendar', 'permit' => 'door', 'overtime' => 'moon'];
@endphp
<x-layouts.app title="Overview">
    <x-page-head :title="'Overview '.$month->translatedFormat('F Y')" meta="Ringkasan semua laporan dalam satu halaman: organisasi, kehadiran, foto absensi, cuti, izin, lembur, kasbon, dan payroll. Ketuk kartu untuk membuka laporan lengkapnya.">
        <x-month-nav :month="$month" route="report.index" />
    </x-page-head>

    @if ($attendance)
        <section class="mb-5">
            <div class="mb-2 flex items-center justify-between gap-3"><h2 class="text-base font-medium">Kehadiran</h2><a class="link text-sm" href="{{ route('report.attendance', $monthQuery) }}">Laporan kehadiran</a></div>
            <div class="grid grid-cols-2 gap-3 lg:grid-cols-4">
                <x-stat label="Tingkat kehadiran" icon="check" :value="$attendance['stats']['rate']" suffix="%" :href="route('report.attendance', $monthQuery)" :order="0">{{ $attendance['stats']['employees'] }} karyawan</x-stat>
                <x-stat label="Terlambat" icon="clock" :value="$attendance['stats']['late']" suffix="kali" :href="route('report.attendance', $monthQuery)" :order="1">{{ $count($attendance['stats']['late_minutes']) }} menit total</x-stat>
                <x-stat label="Cuti dan izin" icon="calendar" :value="$attendance['stats']['excused']" suffix="hari" :href="route('report.attendance', $monthQuery)" :order="2">disetujui</x-stat>
                <x-stat label="Tanpa keterangan" icon="warn" :value="$attendance['stats']['absent']" suffix="hari" :href="route('report.attendance', $monthQuery)" :order="3" :alert="$attendance['stats']['absent'] > 0">tidak absen dan tanpa pengajuan</x-stat>
            </div>
            <div class="mt-3 grid gap-3 lg:grid-cols-[minmax(0,1.3fr)_minmax(0,1fr)]">
                <div class="panel">
                    <div class="panel-head"><h3 class="panel-title">Perlu perhatian</h3><span class="text-xs text-muted">paling sering tanpa keterangan atau terlambat</span></div>
                    <ul class="divide-y divide-line-2 text-sm">
                        @forelse ($attendance['watch'] as $row)
                            <li class="flex items-center gap-3 px-4 py-2.5">
                                <x-avatar :employee="$row->employee" />
                                <a class="min-w-0 flex-1" href="{{ route('hris.employees.show', ['employee' => $row->employee, 'tab' => 'attendance', 'month' => $month->format('Y-m')]) }}"><span class="block truncate font-medium hover:underline">{{ $row->employee->full_name }}</span><span class="block truncate text-xs text-muted">{{ $row->employee->position?->name ?? $row->employee->job_title ?? 'Tanpa jabatan' }} · {{ $row->employee->unit?->name ?? 'Tanpa unit' }}</span></a>
                                <span class="num shrink-0 text-right text-xs"><span @class(['block', 'font-medium text-danger' => $row->totals['absent']])>{{ $row->totals['absent'] }} tanpa ket.</span><span class="block text-muted">{{ $row->totals['late'] }} terlambat</span></span>
                            </li>
                        @empty
                            <li class="px-4 py-5 text-muted">Tidak ada yang tanpa keterangan atau terlambat bulan ini.</li>
                        @endforelse
                    </ul>
                </div>
                <a href="{{ route('report.photos', ['date' => $photoDay->toDateString()]) }}" class="panel block transition-[border-color,translate] hover:-translate-y-0.5 hover:border-fiber/50">
                    <div class="panel-head"><h3 class="panel-title">Foto absensi</h3><span class="text-xs text-muted">{{ $photoDay->translatedFormat('l, j M Y') }}</span></div>
                    <dl class="grid grid-cols-2 gap-px bg-line-2 text-sm">
                        @foreach ([['Sudah absen masuk', $attendance['photos']['checked_in'], false], ['Foto masuk', $attendance['photos']['in_photos'], false], ['Foto pulang', $attendance['photos']['out_photos'], false], ['Belum absen pulang', $attendance['photos']['not_out'], $attendance['photos']['not_out'] > 0]] as [$label, $value, $alert])
                            <div class="bg-surface px-4 py-3"><dt class="text-xs text-muted">{{ $label }}</dt><dd @class(['num text-xl font-medium', 'text-amber-ink' => $alert])>{{ $count($value) }}</dd></div>
                        @endforeach
                    </dl>
                </a>
            </div>
        </section>
    @endif

    @if ($requests)
        <section class="mb-5">
            <h2 class="mb-2 text-base font-medium">Cuti, izin, dan lembur</h2>
            <div class="grid gap-3 md:grid-cols-3">
                @foreach ($requests as $type => $stats)
                    <a href="{{ route('report.requests', ['type' => $type, ...$monthQuery]) }}" class="panel block px-4 py-3 transition-[border-color,translate] hover:-translate-y-0.5 hover:border-fiber/50">
                        <span class="flex items-center justify-between text-[13px] text-muted">{{ $stats['title'] }}<x-icon :name="$requestIcons[$type]" class="size-4 text-fiber" /></span>
                        <span class="num mt-1 block text-2xl font-bold tracking-tight">{{ $count($stats['total']) }} <span class="text-sm font-semibold text-muted">pengajuan</span></span>
                        <span class="mt-2 flex flex-wrap gap-1.5 text-xs">
                            <span class="rounded-full bg-fiber-soft px-2 py-0.5 text-fiber-ink">{{ $stats['approved'] }} disetujui</span>
                            <span @class(['rounded-full px-2 py-0.5', 'bg-amber/15 text-amber-ink' => $stats['pending'], 'bg-pill text-muted' => ! $stats['pending']])>{{ $stats['pending'] }} menunggu</span>
                            <span class="rounded-full bg-pill px-2 py-0.5 text-muted">{{ $stats['rejected'] }} ditolak/batal</span>
                        </span>
                        <span class="num mt-2 block text-xs text-muted">{{ rtrim(rtrim(number_format((float) $stats['size'], 1, ',', '.'), '0'), ',') }} {{ $type === 'overtime' ? 'jam' : 'hari' }} disetujui · {{ $stats['people'] }} karyawan</span>
                    </a>
                @endforeach
            </div>
        </section>
    @endif

    @if ($payroll)
        <section class="mb-5">
            <div class="mb-2 flex items-center justify-between gap-3"><h2 class="text-base font-medium">Kasbon dan payroll</h2><a class="link text-sm" href="{{ route('report.cash-payroll', $monthQuery) }}">Laporan kasbon dan payroll</a></div>
            <div class="grid grid-cols-2 gap-3 lg:grid-cols-4">
                <x-stat label="Kasbon disetujui" icon="wallet" :value="$payroll['stats']['advances'] / 1000000" prefix="Rp" suffix="jt" :href="route('report.cash-payroll', $monthQuery)" :order="0">{{ $payroll['stats']['advance_count'] }} kasbon · {{ $payroll['stats']['pending'] }} menunggu</x-stat>
                <x-stat label="Kasbon dipotong gaji" icon="receipt" :value="$payroll['stats']['deducted'] / 1000000" prefix="Rp" suffix="jt" :href="route('report.cash-payroll', $monthQuery)" :order="1">dari gaji bulan ini</x-stat>
                <x-stat label="Sisa kasbon" icon="scale" :value="$payroll['stats']['outstanding'] / 1000000" prefix="Rp" suffix="jt" :href="route('report.cash-payroll', $monthQuery)" :order="2" :alert="$payroll['stats']['outstanding'] > 0">angsuran belum dipotong, semua bulan</x-stat>
                <x-stat label="Gaji bersih" icon="bank" :value="$payroll['stats']['net'] / 1000000" prefix="Rp" suffix="jt" :href="route('report.cash-payroll', $monthQuery)" :order="3">{{ $payroll['stats']['people'] }} karyawan · PPh 21 {{ $rupiah($payroll['stats']['tax']) }}</x-stat>
            </div>
            <p class="mt-2 text-xs text-muted">
                @forelse ($payroll['periods'] as $period)
                    Periode {{ $period->period_code }}: {{ App\Models\PayrollPeriod::STATUSES[$period->status] ?? $period->status }}@if (! $loop->last) · @endif
                @empty
                    Belum ada periode gaji yang berakhir di bulan ini.
                @endforelse
            </p>
        </section>
    @endif

    @if ($organization)
        <section class="mb-5">
            <div class="mb-2 flex items-center justify-between gap-3"><h2 class="text-base font-medium">Organisasi</h2><span class="text-xs text-muted">keadaan saat ini</span></div>
            <div class="grid grid-cols-2 gap-3 lg:grid-cols-4">
                <x-stat label="Karyawan aktif" icon="users" :value="$organization['employees']" :href="route('report.structure.employees')" :order="0">{{ $organization['without_manager'] }} tanpa atasan langsung</x-stat>
                <x-stat label="Jabatan" icon="tag" :value="$organization['positions']" :href="route('report.ranks')" :order="1">{{ $organization['ranks'] }} tingkat rank</x-stat>
                <x-stat label="Jabatan terisi" icon="check" :value="$organization['filled']" :suffix="'/ '.$organization['positions']" :href="route('report.structure.positions')" :order="2">{{ max(0, $organization['positions'] - $organization['filled']) }} jabatan kosong</x-stat>
                <x-stat label="Belum punya jabatan" icon="warn" :value="$organization['unassigned']" :href="route('report.structure.positions')" :order="3" :alert="$organization['unassigned'] > 0">karyawan aktif</x-stat>
            </div>
        </section>
    @endif
    @if ($projects)
        <section class="mb-5">
            <div class="mb-2 flex items-center justify-between gap-3"><h2 class="text-base font-medium">Project</h2><a class="link text-sm" href="{{ route('report.projects') }}">Laporan Project</a></div>
            <div class="grid grid-cols-2 gap-3 lg:grid-cols-4">
                <x-stat label="Total project" icon="flow" :value="$projects->sum()" :href="route('report.projects')" :order="0" />
                <x-stat label="Berjalan" icon="clock" :value="$projects['active'] ?? 0" :href="route('report.projects', ['status' => 'active'])" :order="1" />
                <x-stat label="Perencanaan" icon="calendar" :value="$projects['planning'] ?? 0" :href="route('report.projects', ['status' => 'planning'])" :order="2" />
                <x-stat label="Selesai" icon="check" :value="$projects['completed'] ?? 0" :href="route('report.projects', ['status' => 'completed'])" :order="3" />
            </div>
        </section>
    @endif
</x-layouts.app>
