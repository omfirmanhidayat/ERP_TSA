@php
    use App\Enums\AttendanceStatus;
    $isToday = $date->isToday();
    $link = fn (array $change) => route('hris.attendance.index', array_filter([...request()->except('page'), ...$change], fn ($value) => $value !== null && $value !== ''));
@endphp
<x-layouts.app title="Kehadiran harian">
    <x-page-head title="Kehadiran harian" :meta="$date->translatedFormat('l, j F Y')">
        <form method="GET" data-filter class="flex items-center gap-1.5">
            @foreach (request()->only(['unit', 'status', 'q']) as $key => $value)<input type="hidden" name="{{ $key }}" value="{{ $value }}">@endforeach
            @unless ($isToday)<a href="{{ $link(['date' => null]) }}" class="btn">Hari ini</a>@endunless
            <a class="btn-icon" href="{{ $link(['date' => $date->subDay()->toDateString()]) }}" aria-label="Hari sebelumnya"><x-icon name="left" /></a>
            <input type="date" name="date" value="{{ $date->toDateString() }}" max="{{ today()->toDateString() }}" aria-label="Tanggal" class="input input-sm w-40">
            @if ($isToday)
                <span class="btn-icon pointer-events-none opacity-40"><x-icon name="right" /></span>
            @else
                <a class="btn-icon" href="{{ $link(['date' => $date->addDay()->toDateString()]) }}" aria-label="Hari berikutnya"><x-icon name="right" /></a>
            @endif
        </form>
    </x-page-head>

    @if ($missedCheckIns->isNotEmpty())
        <div class="panel mb-4 flex items-start gap-3 p-4 text-sm" role="status">
            <x-icon name="clock" class="size-5 shrink-0" />
            <p><strong>{{ $missedCheckIns->count() }} anggota tim melewati batas absen masuk.</strong>
                {{ $missedCheckIns->take(5)->pluck('employee.full_name')->join(', ') }}{{ $missedCheckIns->count() > 5 ? ' dan '.($missedCheckIns->count() - 5).' lainnya' : '' }}.</p>
        </div>
    @endif

    <div class="panel">
        <nav class="tabs" aria-label="Saring status">
            <a class="tab" href="{{ $link(['status' => null]) }}" @unless ($status) aria-current="true" @endunless>Semua <span class="num">{{ $total }}</span></a>
            @foreach ([...AttendanceStatus::workingDay(), AttendanceStatus::DayOff, AttendanceStatus::Holiday] as $option)
                @if ($totals[$option->value] > 0 || $status === $option)
                    <a class="tab" href="{{ $link(['status' => $option->value]) }}" @if ($status === $option) aria-current="true" @endif><span class="size-2 rounded-full dot-{{ $option->value }}"></span>{{ $option->label() }} <span class="num">{{ $totals[$option->value] }}</span></a>
                @endif
            @endforeach
        </nav>
        <form method="GET" data-filter class="flex flex-wrap items-center gap-2 border-b border-line-2 px-4 py-3">
            @foreach (request()->only(['date', 'status']) as $key => $value)<input type="hidden" name="{{ $key }}" value="{{ $value }}">@endforeach
            <label class="relative w-full sm:w-72"><span class="sr-only">Cari karyawan</span><x-icon name="search" class="absolute top-2.5 left-3 size-4 text-muted" /><input name="q" type="search" value="{{ request('q') }}" placeholder="Nama atau NIP" class="input input-sm pl-9"></label>
            <select name="unit" aria-label="Unit" class="input input-sm w-auto max-w-48">
                <option value="">Semua unit</option>
                @foreach ($units as $unit)<option value="{{ $unit->id }}" @selected(request('unit') == $unit->id)>{{ $unit->name }}</option>@endforeach
            </select>
            @if (request()->anyFilled(['q', 'unit']))<a href="{{ $link(['q' => null, 'unit' => null]) }}" class="btn border-transparent text-muted">Hapus saringan</a>@endif
        </form>
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>Karyawan</th><th>Jam kerja</th><th>Masuk</th><th>Pulang</th><th>Durasi</th><th>Lokasi</th><th>Status</th></tr></thead>
                <tbody>
                    @forelse ($rows as $row)
                        @php($record = $row->day->record)
                        <tr data-row>
                            <td>
                                <div class="flex items-center gap-3">
                                    <x-avatar :employee="$row->employee" />
                                    <div>
                                        <a data-main data-panel href="{{ route('hris.attendance.show', [$row->employee, $date->toDateString()]) }}" class="font-semibold whitespace-nowrap hover:underline">{{ $row->employee->full_name }}</a>
                                        <span class="block text-xs whitespace-nowrap text-muted">{{ $row->employee->unit?->name ?? 'Tanpa unit' }}</span>
                                    </div>
                                </div>
                            </td>
                            <td class="num whitespace-nowrap text-muted">{{ $row->day->shift?->hours() ?? '–' }}</td>
                            <td class="num whitespace-nowrap">
                                {{ $record?->check_in_at?->format('H:i') ?? '–' }}
                                @if ($record?->late_minutes)<span class="text-xs font-semibold text-amber-ink">+{{ $record->late_minutes }} m</span>@endif
                            </td>
                            <td class="num whitespace-nowrap">@if ($row->day->missingCheckOut())<span class="font-semibold text-danger">Tidak absen</span>@else{{ $record?->check_out_at?->format('H:i') ?? '–' }}@endif</td>
                            <td class="num whitespace-nowrap"><x-duration :minutes="$record?->workedMinutes()" /></td>
                            <td class="text-muted">{{ $record?->site?->name ?? '–' }}</td>
                            <td><x-attendance-status :status="$row->day->status" />@if ($row->day->note)<span class="block text-xs text-muted">{{ $row->day->note }}</span>@endif</td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="py-12! text-center text-muted">Tidak ada karyawan yang cocok dengan saringan ini.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        {{ $rows->links() }}
    </div>
</x-layouts.app>
