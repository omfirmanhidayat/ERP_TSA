@props(['days', 'employee', 'correctableFrom' => null, 'pendingDates' => []])
@php
    use App\Enums\AttendanceStatus;
    $days = array_filter($days, fn ($day) => $day->status !== null);
@endphp
<div class="table-wrap">
    <table class="table">
        <thead><tr><th>Tanggal</th><th>Masuk</th><th>Pulang</th><th class="max-sm:hidden">Durasi</th><th>Status</th>@if ($correctableFrom)<th><span class="sr-only">Koreksi</span></th>@endif</tr></thead>
        <tbody>
            @forelse ($days as $key => $day)
                @php
                    $record = $day->record;
                    $off = ! $record && in_array($day->status, [AttendanceStatus::DayOff, AttendanceStatus::Holiday], true);
                    $needsFix = $day->status === AttendanceStatus::Absent || $day->missingCheckOut();
                @endphp
                <tr @class(['text-muted' => $off]) @unless ($off) data-row @endunless>
                    <td class="num whitespace-nowrap">
                        @if ($off)
                            {{ $day->date->translatedFormat('D, j M') }}
                        @else
                            <a data-main data-panel class="font-semibold hover:underline" href="{{ route('hris.attendance.show', [$employee, $key]) }}">{{ $day->date->translatedFormat('D, j M') }}</a>
                        @endif
                    </td>
                    <td class="num whitespace-nowrap">
                        {{ $record?->check_in_at?->format('H:i') ?? '–' }}
                        @if ($record?->late_minutes)<span class="text-xs font-semibold text-amber-ink">+{{ $record->late_minutes }} m</span>@endif
                    </td>
                    <td class="num whitespace-nowrap">
                        @if ($day->missingCheckOut())<span class="font-semibold text-danger">Tidak absen</span>@else{{ $record?->check_out_at?->format('H:i') ?? '–' }}@endif
                    </td>
                    <td class="num whitespace-nowrap max-sm:hidden"><x-duration :minutes="$record?->workedMinutes()" /></td>
                    <td><x-attendance-status :status="$day->status" />@if ($day->note)<span class="ml-2 text-muted">{{ $day->note }}</span>@endif</td>
                    @if ($correctableFrom)
                        <td class="text-right whitespace-nowrap">
                            @if (in_array($key, $pendingDates, true))
                                <span class="text-muted">Koreksi menunggu</span>
                            @elseif ($needsFix && $day->date->gte($correctableFrom))
                                <button type="button" class="link" data-open="correction" data-fill="{{ json_encode([
                                    'work_date' => $key,
                                    'check_in_time' => $record?->check_in_at?->format('H:i') ?? substr($day->shift?->start_time ?? '', 0, 5),
                                    'check_out_time' => substr($day->shift?->end_time ?? '', 0, 5),
                                ]) }}">Koreksi</button>
                            @endif
                        </td>
                    @endif
                </tr>
            @empty
                <tr><td colspan="{{ $correctableFrom ? 6 : 5 }}" class="py-10! text-center text-muted">Belum ada catatan pada bulan ini.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
