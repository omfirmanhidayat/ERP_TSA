@php
    use App\Enums\AttendanceStatus;
    $legend = [AttendanceStatus::Present, AttendanceStatus::Late, AttendanceStatus::Leave, AttendanceStatus::Permit, AttendanceStatus::Absent, AttendanceStatus::Holiday];
@endphp
<x-layouts.app title="Rekap bulanan">
    <x-page-head :title="'Rekap '.$month->translatedFormat('F Y')" :meta="$from->translatedFormat($from->year === $to->year ? 'j F' : 'j F Y').' – '.$to->translatedFormat('j F Y')">
        <x-month-nav :month="$month" route="hris.attendance.recap" :max="$latest" />
        <a class="btn" href="{{ route('hris.attendance.export', [...request()->only(['unit', 'q', 'period']), 'month' => $month->format('Y-m')]) }}"><x-icon name="download" class="size-4" />Unduh Excel</a>
    </x-page-head>
    <div class="panel">
        <form method="GET" data-filter class="flex flex-wrap items-center gap-2 border-b border-line-2 px-4 py-3">
            <input type="hidden" name="month" value="{{ $month->format('Y-m') }}">
            <select name="period" aria-label="Periode" class="input input-sm w-auto">
                @foreach ($periods as $key => $label)<option value="{{ $key === 'month' ? '' : $key }}" @selected($cycle === ($key === '21-20'))>{{ $label }}</option>@endforeach
            </select>
            <label class="relative w-full sm:w-64"><span class="sr-only">Cari karyawan</span><x-icon name="search" class="absolute top-2.5 left-3 size-4 text-muted" /><input name="q" type="search" value="{{ request('q') }}" placeholder="Nama atau NIP" class="input input-sm pl-9"></label>
            <select name="unit" aria-label="Unit" class="input input-sm w-auto max-w-48">
                <option value="">Semua unit</option>
                @foreach ($units as $unit)<option value="{{ $unit->id }}" @selected(request('unit') == $unit->id)>{{ $unit->name }}</option>@endforeach
            </select>
            <ul class="flex flex-wrap gap-x-4 gap-y-1 text-xs text-muted lg:ml-auto">
                @foreach ($legend as $status)
                    <li class="flex items-center gap-1.5"><span class="flex size-5 items-center justify-center rounded-sm text-[11px] font-bold cell-{{ $status->value }}">{{ $status->code() }}</span>{{ $status->label() }}</li>
                @endforeach
            </ul>
        </form>
        @if ($employees->isEmpty())
            <p class="px-4 py-12 text-center text-[13px] text-muted">Tidak ada karyawan yang cocok.</p>
        @else
            <div class="table-wrap">
                <table class="recap">
                    <thead>
                        <tr class="text-muted">
                            <th class="sticky-col w-24 min-w-24 border-r-0 py-2 font-semibold whitespace-nowrap">NIP</th>
                            <th class="sticky-col left-24 min-w-40 py-2 pl-3 font-semibold">Karyawan</th>
                            <th class="px-2.5! text-left font-semibold whitespace-nowrap">Tanggal bergabung</th>
                            @foreach (['Hadir', 'Telat', 'Cuti', 'Izin', 'Alpa', 'Jam'] as $label)<th @class(['px-2.5! font-semibold', 'border-r border-line' => $loop->last])>{{ $label }}</th>@endforeach
                            @foreach ($dates as $date)
                                <th @class(['num py-1.5 font-medium', 'bg-mist' => $date->isSunday(), 'text-fiber' => $date->isToday(), 'border-l border-line' => $cycle && $date->day === 1]) title="{{ $date->translatedFormat('l, j F Y') }}"><span class="block text-[11px]">{{ mb_substr($date->translatedFormat('D'), 0, 1) }}</span><b @class(['block', 'text-ink' => ! $date->isToday()])>{{ $date->day }}</b></th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($employees as $employee)
                            @php($sum = $totals[$employee->id])
                            <tr>
                                <td class="sticky-col num w-24 min-w-24 border-r-0 text-[13px] whitespace-nowrap">{{ $employee->employee_number }}</td>
                                <th scope="row" class="sticky-col left-24 pl-3 text-[13px] font-semibold whitespace-nowrap"><a class="hover:underline" href="{{ route('hris.employees.show', ['employee' => $employee, 'tab' => 'attendance', 'month' => $month->format('Y-m')]) }}">{{ $employee->full_name }}</a></th>
                                <td class="num px-2.5! text-left whitespace-nowrap">{{ $employee->join_date?->translatedFormat('j M Y') ?? '–' }}</td>
                                <td class="num px-2.5! font-bold">{{ $sum['present'] + $sum['late'] }}</td>
                                @foreach (['late', 'leave', 'permit'] as $key)<td class="num px-2.5!">{{ $sum[$key] ?: '–' }}</td>@endforeach
                                <td @class(['num px-2.5!', 'font-bold text-danger' => $sum['absent']])>{{ $sum['absent'] ?: '–' }}</td>
                                <td class="num border-r border-line px-2.5!">{{ intdiv($sum['worked_minutes'], 60) }}</td>
                                @foreach ($board[$employee->id] as $key => $day)
                                    <td>
                                        @if ($day->status && $day->status !== AttendanceStatus::DayOff)
                                            <a data-panel class="day cell-{{ $day->status->value }}" href="{{ route('hris.attendance.show', [$employee, $key]) }}" title="{{ $day->date->translatedFormat('j M') }}: {{ $day->status->label() }}{{ $day->record?->check_in_at ? ', '.$day->record->check_in_at->format('H:i').'–'.($day->record->check_out_at?->format('H:i') ?? '?') : '' }}">{{ $day->status->code() }}</a>
                                        @else
                                            <span @class(['day block', 'cell-off' => $day->status])></span>
                                        @endif
                                    </td>
                                @endforeach
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
</x-layouts.app>
