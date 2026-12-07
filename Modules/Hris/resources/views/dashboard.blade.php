@php
    use App\Enums\AttendanceStatus;
    $attended = $totals['present'] + $totals['late'];
    $away = $totals['leave'] + $totals['permit'];
    $decisions = $approvals->count() + $corrections->count();
    $series = ['present' => 'Tepat waktu', 'late' => 'Terlambat', 'excused' => 'Cuti atau izin', 'absent' => 'Tanpa keterangan'];
    $peak = max(1, collect($trend)->max('total') ?? 1);
    $latePeak = max(1, collect($trend)->max(fn ($point) => $point->counts['late']) ?? 1);
    $number = fn (float $value) => rtrim(rtrim(number_format($value, 1, ',', '.'), '0'), ',');
    $rate = fn (array $points) => ($total = collect($points)->sum('total')) ? round(collect($points)->sum(fn ($point) => $point->counts['present'] + $point->counts['late']) / $total * 100) : 0;
    $slices = [
        ['Tepat waktu', $totals['present'], 'present', route('hris.attendance.index', ['status' => 'present'])],
        ['Terlambat', $totals['late'], 'late', route('hris.attendance.index', ['status' => 'late'])],
        ['Cuti atau izin', $away, 'excused', route('hris.attendance.index', ['status' => $totals['leave'] ? 'leave' : 'permit'])],
        ['Belum absen', $totals['waiting'], 'waiting', route('hris.attendance.index', ['status' => 'waiting'])],
        ['Tanpa keterangan', $totals['absent'], 'absent', route('hris.attendance.index', ['status' => 'absent'])],
    ];
    $turned = 0;
@endphp
<x-layouts.app title="Overview">
    <x-page-head title="Overview" :meta="$today->translatedFormat('l, j F Y')">
        <a href="{{ route('hris.attendance.index') }}" class="btn">Absensi hari ini</a>
        @can('create', App\Models\Employee::class)
            <a href="{{ route('hris.employees.create') }}" class="btn btn-primary"><x-icon name="plus" class="size-4" />Tambah karyawan</a>
        @endcan
    </x-page-head>

    @if ($myDay?->status === AttendanceStatus::Waiting)
        <div class="mb-3 flex flex-wrap items-center justify-between gap-3 rounded-lg border border-fiber/25 bg-fiber-soft px-4 py-2.5">
            <p class="text-[13px]">Anda belum absen masuk. Jam kerja Anda <span class="num font-semibold">{{ $myDay->shift->hours() }}</span>.</p>
            <a href="{{ route('hris.me') }}" class="btn btn-primary">Absen sekarang</a>
        </div>
    @endif

    <section class="grid grid-cols-2 gap-3 lg:grid-cols-4" aria-label="Ringkasan">
        <x-stat label="Karyawan aktif" icon="users" :value="$headcount['active']" :href="route('hris.employees.index')" :order="0">
            {{ $headcount['joined'] ? $headcount['joined'].' baru dalam 30 hari' : $headcount['contract'].' dengan kontrak' }}
        </x-stat>
        <x-stat label="Hadir hari ini" icon="check" :value="$attended" :suffix="'/ '.$scheduled" :href="route('hris.attendance.index')" :order="1">
            <span class="mt-1.5 block h-1.5 overflow-hidden rounded-full bg-fiber-soft"><span class="grow-x block h-full rounded-full bg-fiber" style="width: {{ $scheduled ? $attended / $scheduled * 100 : 0 }}%"></span></span>
        </x-stat>
        <x-stat label="Terlambat" icon="clock" :value="$totals['late']" :href="route('hris.attendance.index', ['status' => 'late'])" :order="2">
            {{ $totals['late'] ? 'Rata-rata '.round($totals['late_minutes'] / $totals['late']).' menit' : 'Tidak ada hari ini' }}
            <x-slot:side>
                <span class="flex h-8 items-end gap-[3px]" role="img" aria-label="Jumlah terlambat {{ count($trend) }} hari kerja terakhir: {{ collect($trend)->map(fn ($point) => $point->counts['late'])->join(', ') }}">
                    @foreach ($trend as $point)<span class="grow-y w-1 rounded-t-[2px] bg-st-late" style="--i: {{ $loop->index }}; height: {{ max(6, $point->counts['late'] / $latePeak * 100) }}%"></span>@endforeach
                </span>
            </x-slot:side>
        </x-stat>
        <x-stat label="Cuti dan izin" icon="calendar" :value="$away" :href="route('hris.attendance.index', ['status' => $totals['leave'] ? 'leave' : 'permit'])" :order="3">
            {{ $away ? $totals['leave'].' cuti, '.$totals['permit'].' izin' : 'Tidak ada hari ini' }}
        </x-stat>
        <x-stat label="Perlu keputusan" icon="inbox" :value="$decisions" :href="$approvals->isEmpty() && $corrections->isNotEmpty() ? route('hris.attendance.corrections') : route('hris.approvals.inbox')" :order="4" :alert="$decisions > 0">
            {{ $decisions ? $approvals->count().' pengajuan, '.$corrections->count().' koreksi' : 'Semua sudah diputuskan' }}
        </x-stat>
        <x-stat label="Kontrak berakhir" icon="receipt" :value="$contractCount" :href="$contracts->isNotEmpty() ? '#kontrak' : null" :order="5">dalam 45 hari</x-stat>
        <x-stat label="Lembur bulan ini" icon="moon" :value="$overtime[0]" suffix="jam" :order="6">{{ $number($overtime[1]) }} jam bulan lalu</x-stat>
        @if ($payroll)
            <x-stat :label="'Gaji '.$payroll->ends_on->translatedFormat('M Y')" icon="bank" :value="round($payroll->items_sum_net_amount / 1_000_000, 1)" prefix="Rp" suffix="juta" :href="route('hris.payroll.show', $payroll)" :order="7">
                {{ $payroll->items_count }} karyawan, <x-payroll-status :status="$payroll->status" />
            </x-stat>
        @else
            <x-stat label="Tingkat kehadiran" icon="grid" :value="$rate($trend)" suffix="%" :href="route('hris.attendance.recap')" :order="7">{{ count($trend) }} hari kerja terakhir</x-stat>
        @endif
    </section>

    <div class="mt-3 grid grid-cols-1 items-stretch gap-3 xl:grid-cols-[minmax(0,1fr)_21rem]">
        <section class="panel rise flex min-w-0 flex-col" style="--i: 8">
            <div class="panel-head">
                <h2 class="panel-title">Kehadiran {{ count($trend) }} hari kerja terakhir</h2>
                <ul class="flex flex-wrap gap-x-3.5 gap-y-1 text-xs text-muted">
                    @foreach ($series as $key => $label)
                        <li class="flex items-center gap-1.5"><span class="size-2 rounded-full dot-{{ $key }}"></span>{{ $label }}</li>
                    @endforeach
                </ul>
            </div>
            @if (count($trend) > 1)
                <div class="flex flex-1 flex-col px-4 pt-4 pb-2">
                    <div class="relative flex min-h-48 flex-1 pl-7">
                        <div class="pointer-events-none absolute inset-x-0 top-0 bottom-6" aria-hidden="true">
                            @foreach ([0, 0.5, 1] as $step)
                                <span class="absolute right-0 left-7 border-t border-line-2" style="top: {{ $step * 100 }}%"></span>
                                <span class="num absolute left-0 -translate-y-1/2 text-xs text-muted" style="top: {{ $step * 100 }}%">{{ round($peak * (1 - $step)) }}</span>
                            @endforeach
                        </div>
                        @foreach ($trend as $point)
                            <a href="{{ route('hris.attendance.index', ['date' => $point->date->toDateString()]) }}" class="group relative flex min-w-0 flex-1 flex-col items-center"
                                aria-label="{{ $point->date->translatedFormat('l, j F') }}: {{ collect($series)->map(fn ($label, $key) => $point->counts[$key].' '.mb_strtolower($label))->join(', ') }}">
                                <span class="grow-y absolute inset-x-0 top-0 bottom-6 flex flex-col items-center justify-end gap-0.5" style="--i: {{ $loop->index }}">
                                    @foreach (['absent', 'excused', 'late', 'present'] as $key)
                                        @if ($point->counts[$key] > 0)
                                            <span class="w-3.5 first:rounded-t sm:w-5 transition-opacity dot-{{ $key }} group-hover:opacity-75" style="height: {{ $point->counts[$key] / $peak * 100 }}%"></span>
                                        @endif
                                    @endforeach
                                </span>
                                <span @class(['num mt-auto h-6 pt-1.5 text-xs whitespace-nowrap text-muted', 'max-sm:invisible' => $loop->remaining % 2])>{{ $point->date->format('j/n') }}</span>
                                <span class="pointer-events-none absolute top-0 z-10 hidden w-44 rounded-md bg-navy px-3 py-2 text-xs leading-5 text-white group-hover:block group-focus-visible:block {{ $loop->index < $loop->count / 2 ? 'left-full' : 'right-full' }}">
                                    <b class="block">{{ $point->date->translatedFormat('l, j M') }}</b>
                                    @foreach ($series as $key => $label)
                                        <span class="flex justify-between"><span>{{ $label }}</span><span class="num">{{ $point->counts[$key] }}</span></span>
                                    @endforeach
                                </span>
                            </a>
                        @endforeach
                    </div>
                </div>
            @else
                <p class="px-4 py-6 text-[13px] text-muted">Grafik muncul setelah ada dua hari kerja yang tercatat.</p>
            @endif
        </section>

        <section class="panel rise" style="--i: 9">
            <div class="panel-head"><h2 class="panel-title">Status hari ini</h2></div>
            @if ($scheduled === 0)
                <p class="px-4 py-6 text-[13px] text-muted">Tidak ada yang dijadwalkan bekerja hari ini.</p>
            @else
                <div class="flex flex-col items-center gap-3 p-4">
                    <div class="relative size-34">
                        <svg viewBox="0 0 120 120" class="size-full -rotate-90" role="img" aria-label="{{ collect($slices)->map(fn ($slice) => $slice[0].' '.$slice[1])->join(', ') }}">
                            <circle cx="60" cy="60" r="50" fill="none" stroke="var(--color-mist)" stroke-width="13" />
                            @foreach ($slices as [$label, $count, $key])
                                @if ($count > 0)
                                    @php
                                        $share = $count / $scheduled * 100;
                                        $gap = $count < $scheduled ? 0.7 : 0;
                                    @endphp
                                    <circle class="ring-part" cx="60" cy="60" r="50" fill="none" pathLength="100" stroke-width="13" stroke="var(--color-st-{{ $key === 'waiting' ? 'idle' : $key }})"
                                        stroke-dasharray="{{ max(0.4, $share - $gap) }} 100" stroke-dashoffset="{{ -$turned }}"><title>{{ $label }}: {{ $count }}</title></circle>
                                    @php
                                        $turned += $share;
                                    @endphp
                                @endif
                            @endforeach
                        </svg>
                        <p class="absolute inset-0 flex flex-col items-center justify-center leading-none"><span class="num text-2xl font-bold"><span data-count>{{ round($attended / $scheduled * 100) }}</span>%</span><span class="mt-1 text-xs text-muted">sudah masuk</span></p>
                    </div>
                    <ul class="grid w-full gap-x-5 text-[13px]">
                        @foreach ($slices as [$label, $count, $key, $url])
                            <li><a href="{{ $url }}" class="flex items-center gap-2 rounded px-1 py-[3px] hover:bg-mist"><span class="size-2 rounded-full dot-{{ $key }}"></span>{{ $label }}<b class="num ml-auto">{{ $count }}</b></a></li>
                        @endforeach
                    </ul>
                </div>
            @endif
        </section>
    </div>

    <div class="mt-3 grid grid-cols-1 items-start gap-3 xl:grid-cols-[minmax(0,1fr)_21rem]">
        <div class="grid min-w-0 grid-cols-1 gap-3">
            <section class="panel rise min-w-0" style="--i: 10">
                <div class="panel-head">
                    <h2 class="panel-title">Belum masuk dan terlambat</h2>
                    <span class="num text-[13px] text-muted">{{ $missing->count() }} belum masuk, {{ $late->count() }} terlambat</span>
                </div>
                @if ($missing->isEmpty() && $late->isEmpty())
                    <p class="px-4 py-5 text-[13px] text-muted">Semua yang dijadwalkan sudah masuk tepat waktu.</p>
                @else
                    <div class="table-wrap">
                        <table class="table">
                            <thead><tr><th>Karyawan</th><th>Unit</th><th>Jam kerja</th><th>Keterangan</th><th>Telepon</th></tr></thead>
                            <tbody>
                                @foreach ($missing->concat($late)->take(8) as $row)
                                    <tr data-row>
                                        <td><a data-main data-panel href="{{ route('hris.attendance.show', [$row->employee, $today->toDateString()]) }}" class="font-semibold whitespace-nowrap hover:underline">{{ $row->employee->full_name }}</a></td>
                                        <td class="text-muted">{{ $row->employee->unit?->name ?? '–' }}</td>
                                        <td class="num whitespace-nowrap text-muted">{{ $row->day->shift?->hours() }}</td>
                                        <td><span class="flex items-center gap-1.5 whitespace-nowrap"><x-attendance-status :status="$row->day->status" />@if ($row->day->record?->late_minutes)<span class="num text-muted">{{ $row->day->record->late_minutes }} menit</span>@endif</span></td>
                                        <td class="num whitespace-nowrap text-muted">{{ $row->employee->phone ?? '–' }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </section>

            <div class="grid grid-cols-1 items-start gap-3 md:grid-cols-2">
                <section class="panel rise" style="--i: 11">
                    <div class="panel-head"><h2 class="panel-title">Menunggu keputusan Anda</h2>@if ($approvals->isNotEmpty())<a href="{{ route('hris.approvals.inbox') }}" class="link text-[13px]">Buka semua</a>@elseif ($corrections->isNotEmpty())<a href="{{ route('hris.attendance.corrections') }}" class="link text-[13px]">Buka semua</a>@endif</div>
                    <ul class="divide-y divide-line-2 text-[13px]">
                        @foreach ($approvals->take(4) as $item)
                            <li><a href="{{ route('hris.approvals.inbox') }}" class="block px-4 py-2 hover:bg-mist"><span class="flex justify-between gap-3"><b class="truncate">{{ $item->employee->full_name }}</b><span class="shrink-0 text-muted">{{ $item->label }}</span></span><span class="num block truncate text-muted">{{ $item->detail }}</span></a></li>
                        @endforeach
                        @foreach ($corrections->take(max(1, 5 - $approvals->count())) as $correction)
                            <li><a href="{{ route('hris.attendance.corrections') }}" class="block px-4 py-2 hover:bg-mist"><span class="flex justify-between gap-3"><b class="truncate">{{ $correction->employee->full_name }}</b><span class="shrink-0 text-muted">Koreksi absensi</span></span><span class="block truncate text-muted">{{ $correction->work_date->translatedFormat('j M') }}, {{ $correction->reason }}</span></a></li>
                        @endforeach
                        @if ($decisions === 0)<li class="px-4 py-5 text-muted">Tidak ada yang menunggu.</li>@endif
                    </ul>
                </section>
                <section class="panel rise" style="--i: 12">
                    <div class="panel-head"><h2 class="panel-title">Dua minggu ke depan</h2></div>
                    <ul class="divide-y divide-line-2 text-[13px]">
                        @forelse ($agenda as $item)
                            <li class="flex items-center gap-3 px-4 py-2">
                                <span class="num w-12 shrink-0 text-muted">{{ $item->date->isToday() ? 'Hari ini' : $item->date->translatedFormat('j M') }}</span>
                                <b class="min-w-0 truncate">{{ $item->title }}</b><span class="ml-auto shrink-0 text-muted">{{ $item->text }}</span>
                            </li>
                        @empty
                            <li class="px-4 py-5 text-muted">Tidak ada libur, cuti, atau ulang tahun.</li>
                        @endforelse
                    </ul>
                </section>
            </div>
        </div>

        <div class="grid min-w-0 grid-cols-1 items-start gap-3 md:grid-cols-2 xl:grid-cols-1">
            @if ($units->count() > 1)
                <section class="panel rise" style="--i: 11">
                    <div class="panel-head"><h2 class="panel-title">Sudah masuk per unit</h2></div>
                    <ul class="grid gap-2.5 px-4 py-3">
                        @foreach ($units as $unit)
                            <li class="text-[13px]">
                                <a href="{{ route('hris.attendance.index', ['unit' => $unit->id]) }}" class="flex justify-between gap-3 hover:underline"><span class="truncate">{{ $unit->name }}</span><span class="num text-muted">{{ $unit->attended }}/{{ $unit->scheduled }}</span></a>
                                <span class="mt-1 block h-1.5 overflow-hidden rounded-full bg-fiber-soft"><span class="grow-x block h-full rounded-full bg-fiber" style="--i: {{ $loop->index }}; width: {{ $unit->attended / $unit->scheduled * 100 }}%"></span></span>
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endif

            @if ($contracts->isNotEmpty())
                <section class="panel rise scroll-mt-16" id="kontrak" style="--i: 12">
                    <div class="panel-head"><h2 class="panel-title">Kontrak segera berakhir</h2></div>
                    <ul class="divide-y divide-line-2">
                        @foreach ($contracts as $employee)
                            @php
                                $left = $employee->contractDaysLeft();
                            @endphp
                            <li class="flex items-baseline justify-between gap-3 px-4 py-2 text-[13px]">
                                <span class="min-w-0">
                                    <a class="font-semibold hover:underline" href="{{ route('hris.employees.show', $employee) }}">{{ $employee->full_name }}</a>
                                    <span class="block truncate text-muted">{{ $employee->job_title }}</span>
                                </span>
                                <span class="num shrink-0 {{ $left <= 14 ? 'font-semibold text-danger' : 'text-muted' }}">{{ $left < 0 ? 'lewat '.abs($left).' hari' : ($left === 0 ? 'hari ini' : $left.' hari lagi') }}</span>
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endif

            @if ($gaps)
                <section class="panel rise" style="--i: 13">
                    <div class="panel-head"><h2 class="panel-title">Data yang perlu dilengkapi</h2></div>
                    <ul class="divide-y divide-line-2">
                        @foreach ($gaps as $key => $gap)
                            <li><a href="{{ route('hris.employees.index', ['missing' => $key]) }}" class="flex items-center justify-between px-4 py-2 text-[13px] hover:bg-mist"><span><b class="num">{{ $gap['count'] }}</b> karyawan {{ $gap['label'] }}</span><x-icon name="right" class="size-4 text-muted" /></a></li>
                        @endforeach
                    </ul>
                </section>
            @endif
        </div>
    </div>
</x-layouts.app>
