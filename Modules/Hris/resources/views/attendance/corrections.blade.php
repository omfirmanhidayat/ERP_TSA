@php
    use App\Models\AttendanceCorrection;
    $clock = fn ($value) => $value ? substr($value, 0, 5) : 'kosong';
@endphp
<x-layouts.app title="Koreksi absensi">
    <x-page-head title="Koreksi absensi" />
    @can('hris.settings.manage')
        <form method="POST" action="{{ route('hris.attendance.corrections.settings') }}" class="panel mb-3 flex flex-wrap items-end gap-x-6 gap-y-3 px-4 py-3">
            @csrf
            @method('PUT')
            <div class="min-w-60 flex-1">
                <p class="font-medium">Batas pengajuan koreksi</p>
                <p class="text-sm text-muted">Karyawan bisa mengajukan koreksi sampai H+{{ $correctionDays }} dari tanggal absen. Lewat dari itu, tanggalnya tidak bisa dipilih di web maupun aplikasi Android.</p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <div class="flex items-center gap-1.5" role="group" aria-label="Pilihan cepat">
                    @foreach (App\Services\AttendanceCorrections::CHOICES as $choice)
                        <label class="choice px-3! py-1!"><input type="radio" class="sr-only" name="correction_days" value="{{ $choice }}" @checked($correctionDays === $choice)>H+{{ $choice }}</label>
                    @endforeach
                </div>
                <label class="flex items-center gap-1.5 text-sm">atau H+<input type="number" name="correction_days_custom" min="1" max="{{ App\Services\AttendanceCorrections::MAX_DAYS }}" class="input w-20" value="{{ old('correction_days_custom', in_array($correctionDays, App\Services\AttendanceCorrections::CHOICES, true) ? '' : $correctionDays) }}" placeholder="…" aria-label="Batas lain dalam hari"></label>
                <button class="btn btn-primary">Simpan</button>
            </div>
            @error('correction_days')<p class="error w-full">{{ $message }}</p>@enderror
        </form>
    @endcan
    <div class="panel">
        <nav class="tabs" aria-label="Status koreksi">
            @foreach (AttendanceCorrection::STATUSES as $key => $label)
                <a class="tab" href="{{ route('hris.attendance.corrections', ['status' => $key]) }}" @if ($status === $key) aria-current="true" @endif>{{ $label }} <span class="num">{{ $counts[$key] ?? 0 }}</span></a>
            @endforeach
        </nav>
        <ul class="divide-y divide-line-2 text-[13px]">
            @forelse ($corrections as $correction)
                @php($record = $records[$correction->employee_id.'|'.$correction->work_date->toDateString()] ?? null)
                <li class="grid gap-x-8 gap-y-3 px-4 py-3 lg:grid-cols-[13rem_14rem_minmax(0,1fr)_auto] lg:items-start">
                    <div class="flex gap-3">
                        <x-avatar :employee="$correction->employee" />
                        <div><a class="font-semibold hover:underline" href="{{ route('hris.employees.show', $correction->employee) }}">{{ $correction->employee->full_name }}</a><span class="block text-muted">{{ $correction->employee->unit?->name }}</span></div>
                    </div>
                    <div class="num">
                        <p class="font-semibold">{{ $correction->work_date->translatedFormat('l, j M Y') }}</p>
                        @if ($status === 'pending')<p class="mt-0.5 text-muted">Tercatat {{ $record?->check_in_at?->format('H:i') ?? 'kosong' }} – {{ $record?->check_out_at?->format('H:i') ?? 'kosong' }}</p>@endif
                        <p>Diminta <b>{{ $clock($correction->check_in_time) }} – {{ $clock($correction->check_out_time) }}</b></p>
                    </div>
                    <div class="leading-relaxed">
                        <p>{{ $correction->reason }}</p>
                        @if ($correction->reviewed_at)
                            <p class="mt-1 text-muted">{{ AttendanceCorrection::STATUSES[$correction->status] }} oleh {{ $correction->reviewer?->name ?? 'akun terhapus' }}, {{ $correction->reviewed_at->translatedFormat('j M Y') }}. {{ $correction->review_note }}</p>
                        @endif
                    </div>
                    @if ($status === 'pending')
                        <div class="flex gap-2">
                            <form method="POST" action="{{ route('hris.attendance.corrections.decide', $correction) }}">@csrf<input type="hidden" name="action" value="approved"><button class="btn btn-primary">Setujui</button></form>
                            <button type="button" class="btn btn-danger" data-open="reject-{{ $correction->id }}">Tolak</button>
                        </div>
                        <dialog id="reject-{{ $correction->id }}" class="box" aria-label="Tolak koreksi">
                            <form method="POST" action="{{ route('hris.attendance.corrections.decide', $correction) }}" class="p-4">
                                @csrf
                                <input type="hidden" name="action" value="rejected">
                                <h2 class="text-base font-bold">Tolak koreksi {{ $correction->employee->full_name }}</h2>
                                <label class="label mt-4" for="note-{{ $correction->id }}">Alasan penolakan</label>
                                <textarea id="note-{{ $correction->id }}" name="review_note" rows="3" required maxlength="500" class="input"></textarea>
                                <p class="hint">Alasan ini terlihat oleh karyawan.</p>
                                <div class="mt-4 flex justify-end gap-2"><button type="button" class="btn" data-close>Batal</button><button class="btn btn-danger">Tolak koreksi</button></div>
                            </form>
                        </dialog>
                    @endif
                </li>
            @empty
                <li class="px-4 py-12 text-center text-muted">{{ $status === 'pending' ? 'Tidak ada koreksi yang menunggu.' : 'Belum ada koreksi dengan status ini.' }}</li>
            @endforelse
        </ul>
        {{ $corrections->links() }}
    </div>
</x-layouts.app>
