@php
    use App\Enums\AttendanceStatus;
    use App\Models\AttendanceCorrection;
    $record = $today->record;
    $step = ! $record?->check_in_at ? 'in' : (! $record->check_out_at ? 'out' : 'done');
    $clockLabel = $step === 'in' ? 'Absen masuk' : 'Absen pulang';
    $clockSites = $step === 'out' && $record->site ? collect([$record->site]) : $sites;
    $canClock = $step !== 'done' && $clockSites->isNotEmpty() && ($step !== 'in' || $checkIn['open']);
    $headline = match (true) {
        $step === 'done' => 'Absensi hari ini lengkap',
        $step === 'out' => 'Anda masuk pukul '.$record->check_in_at->format('H:i'),
        $today->status === AttendanceStatus::DayOff => 'Hari ini Anda libur',
        $today->status === AttendanceStatus::Holiday => $today->note,
        in_array($today->status, [AttendanceStatus::Leave, AttendanceStatus::Permit], true) => 'Anda tercatat '.mb_strtolower($today->status->label()).' hari ini',
        default => 'Anda belum absen masuk',
    };
    $statusColors = ['pending' => 'text-amber-ink', 'approved' => 'text-ok', 'rejected' => 'text-danger'];
@endphp
<x-layouts.app title="Absensi saya">
    <section class="relative overflow-hidden rounded-lg border border-line-2 bg-surface">
        <svg class="absolute inset-y-0 right-0 hidden h-full w-1/2 md:block" viewBox="0 0 600 200" preserveAspectRatio="none" fill="none" aria-hidden="true">
            <path d="M40 200C230 130 420 60 600 4" stroke="#eaf0fd" stroke-width="2" vector-effect="non-scaling-stroke" />
            <path d="M120 200C300 120 440 76 600 44" stroke="#a3b8ff" stroke-width="2" vector-effect="non-scaling-stroke" />
            <path d="M220 200C360 140 480 112 600 96" stroke="#dbe5fc" stroke-width="2" vector-effect="non-scaling-stroke" />
        </svg>
        <div class="relative flex flex-wrap items-center justify-between gap-3 p-4">
            <div>
                <p class="text-[13px] text-muted">{{ $today->date->translatedFormat('l, j F Y') }}</p>
                <h1 class="num text-xl font-bold tracking-tight">{{ $headline }}</h1>
                <p class="num mt-0.5 text-[13px] text-muted">
                    @if ($step === 'done')
                        Masuk {{ $record->check_in_at->format('H:i') }}, pulang {{ $record->check_out_at->format('H:i') }}.
                    @elseif ($today->shift)
                        Jam kerja {{ $today->shift->hours() }}, toleransi {{ $today->shift->late_tolerance_minutes }} menit.
                    @endif
                    @if ($record?->late_minutes)<span class="font-semibold text-amber-ink">Terlambat {{ $record->late_minutes }} menit.</span>@endif
                </p>
                @if ($step === 'in' && ! $checkIn['open'])<p class="mt-2 text-[13px] text-amber-ink">{{ $checkIn['message'] }}</p>@elseif ($step === 'in' && $checkIn['hours'])<p class="num mt-1 text-[12px] text-muted">Absen masuk bisa dilakukan pukul {{ $checkIn['hours'] }}.</p>@endif
                @if ($step !== 'done' && $clockSites->isEmpty())<p class="mt-2 text-[13px] text-amber-ink">Lokasi absen Anda belum diatur. Hubungi HR.</p>@endif
            </div>
            @if ($canClock)<button type="button" data-clock class="btn btn-primary h-10 w-full px-5 text-sm sm:w-auto"><x-icon name="camera" />{{ $clockLabel }}</button>@endif
        </div>
    </section>

    <div class="mt-3 grid grid-cols-1 items-start gap-3 xl:grid-cols-[minmax(0,1fr)_22rem]">
        <section class="panel min-w-0">
            <div class="panel-head">
                <div>
                    <h2 class="panel-title">Riwayat Kehadiran</h2>
                    <p class="num text-xs text-muted">Periode 21–20: {{ $periodLabel }}</p>
                </div>
                <x-month-nav :month="$month" route="hris.me" :max="$latest" />
            </div>
            <x-month-totals :totals="$totals" class="border-b border-line-2 px-4 py-3" />
            <x-attendance-days :days="$days" :employee="$employee" :correctable-from="$correctableFrom" :pending-dates="$pendingDates" />
        </section>
        <section class="panel">
            <div class="panel-head"><h2 class="panel-title">Koreksi</h2><button type="button" class="btn" data-open="correction">Ajukan koreksi</button></div>
            <ul class="divide-y divide-line-2 text-[13px]">
                @forelse ($corrections as $correction)
                    <li class="px-4 py-3">
                        <p class="num flex justify-between gap-3"><b>{{ $correction->work_date->translatedFormat('D, j M') }}</b><span class="font-semibold {{ $statusColors[$correction->status] }}">{{ AttendanceCorrection::STATUSES[$correction->status] }}</span></p>
                        <p class="num mt-0.5 text-muted">{{ substr($correction->check_in_time, 0, 5) }}{{ $correction->check_out_time ? '–'.substr($correction->check_out_time, 0, 5) : '' }}. {{ $correction->reason }}</p>
                        @if ($correction->review_note)<p class="mt-1">{{ $correction->reviewer?->name }}: {{ $correction->review_note }}</p>@endif
                    </li>
                @empty
                    <li class="px-4 py-5 leading-relaxed text-muted">Lupa absen atau aplikasi bermasalah? Ajukan jam yang benar, lalu atasan atau HR akan memeriksanya.</li>
                @endforelse
            </ul>
        </section>
    </div>

    <dialog id="correction" class="box" aria-label="Ajukan koreksi" @if ($errors->hasAny(['work_date', 'check_in_time', 'check_out_time', 'reason'])) data-autoopen @endif>
        <form method="POST" action="{{ route('hris.me.corrections.store') }}" class="p-4">
            @csrf
            <h2 class="text-base font-bold">Ajukan koreksi absensi</h2>
            <div class="mt-4 grid grid-cols-2 gap-4">
                <x-field name="work_date" label="Tanggal" class="col-span-2" :hint="$correctionRule"><x-input name="work_date" type="date" :min="$correctableFrom->toDateString()" :max="today()->toDateString()" required /></x-field>
                <x-field name="check_in_time" label="Jam masuk"><x-input name="check_in_time" type="time" :value="substr($today->shift?->start_time ?? '', 0, 5)" required /></x-field>
                <x-field name="check_out_time" label="Jam pulang"><x-input name="check_out_time" type="time" :value="substr($today->shift?->end_time ?? '', 0, 5)" /></x-field>
                <x-field name="reason" label="Alasan" class="col-span-2"><textarea id="reason" name="reason" rows="3" required minlength="5" maxlength="1000" class="input">{{ old('reason') }}</textarea></x-field>
            </div>
            <div class="mt-4 flex justify-end gap-2"><button type="button" class="btn" data-close>Batal</button><button class="btn btn-primary">Kirim koreksi</button></div>
        </form>
    </dialog>

    @if ($canClock)
        <dialog id="clock-dialog" class="box" aria-label="{{ $clockLabel }}">
            <form method="POST" enctype="multipart/form-data" action="{{ route($step === 'in' ? 'hris.me.check-in' : 'hris.me.check-out') }}" class="p-4">
                @csrf
                <input type="hidden" name="latitude"><input type="hidden" name="longitude"><input type="hidden" name="accuracy_meters">
                <h2 class="text-base font-bold">{{ $clockLabel }}</h2>
                <label class="label mt-4" for="work_site_id">Lokasi</label>
                <select id="work_site_id" name="work_site_id" class="input">
                    @foreach ($clockSites as $site)<option value="{{ $site->id }}" data-lat="{{ $site->latitude }}" data-lng="{{ $site->longitude }}" data-radius="{{ $site->geofence_radius_meters }}" data-name="{{ $site->name }}">{{ $site->name }}</option>@endforeach
                </select>
                <p class="mt-2 flex items-start justify-between gap-3 text-[13px]"><span data-position role="status">Mencari posisi Anda…</span><button type="button" data-relocate class="link shrink-0">Cari ulang</button></p>
                <p class="label mt-4">Foto wajah</p>
                <div class="overflow-hidden rounded-md bg-navy">
                    <video autoplay playsinline muted hidden class="aspect-[4/3] w-full -scale-x-100 object-cover"></video>
                    <img data-preview hidden alt="Foto yang akan dikirim" class="aspect-[4/3] w-full object-contain">
                </div>
                <div class="mt-2 flex gap-2">
                    <button type="button" data-shoot hidden class="btn"><x-icon name="camera" class="size-4" />Ambil foto</button>
                    <button type="button" data-retake hidden class="btn">Ulangi foto</button>
                </div>
                <div data-upload hidden><input type="file" name="photo" accept="image/*" capture="user" aria-label="Foto wajah" class="input"><p class="hint">Kamera tidak bisa dibuka langsung. Ambil atau pilih foto dari perangkat.</p></div>
                <div class="mt-4 flex justify-end gap-2"><button type="button" class="btn" data-close>Batal</button><button data-submit disabled class="btn btn-primary">Kirim {{ mb_strtolower($clockLabel) }}</button></div>
            </form>
        </dialog>
    @endif
</x-layouts.app>
