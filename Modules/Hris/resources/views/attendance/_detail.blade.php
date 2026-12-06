@php
    $record = $day->record;
@endphp
<div class="flex items-start justify-between gap-3 border-b border-line-2 px-4 py-3">
    <div>
        <h2 class="text-base font-bold"><a class="hover:underline" href="{{ route('hris.employees.show', $employee) }}">{{ $employee->full_name }}</a></h2>
        <p class="mt-0.5 text-[13px] text-muted">{{ $day->date->translatedFormat('l, j F Y') }}</p>
    </div>
    @isset($standalone)
        <a class="btn-icon border-transparent" href="{{ route('hris.index') }}" aria-label="Ke beranda"><x-icon name="x" /></a>
    @else
        <button type="button" data-close class="btn-icon border-transparent" aria-label="Tutup"><x-icon name="x" /></button>
    @endisset
</div>
<div class="grid gap-3 p-4 text-[13px]">
    <div class="flex items-center justify-between gap-3">
        <p class="flex flex-wrap items-center gap-x-1.5">
            <x-attendance-status :status="$day->status" class="font-semibold" />
            @if ($record?->late_minutes)<span class="num text-muted">{{ $record->late_minutes }} menit</span>@elseif ($day->note)<span class="text-muted">{{ $day->note }}</span>@endif
        </p>
        @if ($day->shift)<p class="num text-muted">Jadwal {{ $day->shift->hours() }}</p>@endif
    </div>

    @if ($record)
        <div class="grid grid-cols-2 gap-3">
            @foreach (['in' => 'Masuk', 'out' => 'Pulang'] as $moment => $label)
                @php
                    $time = $record->{"check_{$moment}_at"};
                    $latitude = $record->{"check_{$moment}_latitude"};
                    $longitude = $record->{"check_{$moment}_longitude"};
                @endphp
                <section class="rounded-md border border-line-2 p-3">
                    <p class="text-muted">{{ $label }}</p>
                    <p class="num mt-0.5 text-xl font-bold tracking-tight">{{ $time?->format('H:i') ?? '–' }}</p>
                    @if ($record->{"check_{$moment}_photo_path"})
                        <a href="{{ route('hris.attendance.photo', [$record, $moment]) }}" target="_blank"><img class="mt-2 aspect-[4/5] w-full rounded object-cover" src="{{ route('hris.attendance.photo', [$record, $moment]) }}" alt="Foto absen {{ mb_strtolower($label) }}"></a>
                    @elseif ($time)
                        <p class="mt-2 text-xs text-muted">Tanpa foto</p>
                    @endif
                    @if ($latitude && $longitude)
                        <p class="num mt-2 text-xs text-muted">
                            @if ($record->site){{ $record->site->distanceTo($latitude, $longitude) }} m dari titik lokasi.@endif
                            <a class="link block w-fit" target="_blank" rel="noopener" href="https://www.google.com/maps?q={{ $latitude }},{{ $longitude }}">Lihat peta</a>
                        </p>
                    @endif
                </section>
            @endforeach
        </div>
        <dl class="grid gap-2">
            <div class="grid grid-cols-[6rem_minmax(0,1fr)]"><dt class="text-muted">Durasi</dt><dd class="num"><x-duration :minutes="$record->workedMinutes()" /></dd></div>
            <div class="grid grid-cols-[6rem_minmax(0,1fr)]"><dt class="text-muted">Lokasi</dt><dd>{{ $record->site?->name ?? 'Tidak tercatat' }}</dd></div>
            <div class="grid grid-cols-[6rem_minmax(0,1fr)]"><dt class="text-muted">Sumber</dt><dd>{{ $record->sourceLabel() }}{{ $record->editor ? ', oleh '.$record->editor->name : '' }}</dd></div>
            @if ($record->notes)<div class="grid grid-cols-[6rem_minmax(0,1fr)]"><dt class="text-muted">Catatan</dt><dd>{{ $record->notes }}</dd></div>@endif
        </dl>
    @else
        <p class="text-muted">Tidak ada absen masuk atau pulang pada tanggal ini.</p>
    @endif

    @if ($canEdit)
        <details class="border-t border-line-2 pt-4">
            <summary class="link inline-block">{{ $record ? 'Ubah jam' : 'Isi absensi manual' }}</summary>
            <form method="POST" action="{{ route('hris.attendance.update', [$employee, $day->date->toDateString()]) }}" class="mt-4 grid grid-cols-2 gap-3">
                @csrf
                @method('PUT')
                <x-field name="check_in" label="Masuk"><x-input name="check_in" type="time" :value="$record?->check_in_at?->format('H:i') ?? substr($day->shift?->start_time ?? '', 0, 5)" required /></x-field>
                <x-field name="check_out" label="Pulang"><x-input name="check_out" type="time" :value="$record?->check_out_at?->format('H:i')" /></x-field>
                <x-field name="notes" label="Alasan" class="col-span-2"><textarea id="notes" name="notes" rows="2" required maxlength="500" class="input">{{ old('notes') }}</textarea></x-field>
                <div class="col-span-2"><button class="btn btn-primary">Simpan</button></div>
            </form>
        </details>
    @endif
</div>
