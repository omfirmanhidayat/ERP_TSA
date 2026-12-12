@php
    use App\Models\WorkShift;
    $editing = old('shift_id');
    $holidayError = $errors->hasAny(['holiday_date', 'holiday_name', 'employee_ids', 'work_shift_id', 'delete']);
    $oldDays = array_map('intval', (array) old('work_days', [1, 2, 3, 4, 5, 6]));
@endphp
<x-layouts.app title="Jam kerja dan libur">
    <x-page-head title="Jam kerja dan libur" />
    @include('hris::_unassigned', [
        'employees' => $unassigned, 'title' => 'belum punya jam kerja', 'hint' => 'Sementara mengikuti jam kerja utama. Tetapkan agar keterlambatan dihitung dari jam yang benar.',
        'action' => route('hris.work-shifts.assign'), 'field' => 'work_shift_id', 'label' => 'Tetapkan jam kerja',
        'options' => $shifts->where('is_active', true)->mapWithKeys(fn ($shift) => [$shift->id => $shift->name.', '.$shift->hours()]), 'button' => 'Tetapkan',
    ])
    <div class="grid grid-cols-1 gap-4">
        <section class="panel min-w-0">
            <div class="panel-head">
                <h2 class="panel-title">Jam kerja</h2>
                <button type="button" class="btn btn-primary" data-open="shift" data-action="{{ route('hris.work-shifts.store') }}" data-fill="{{ json_encode(['_method' => 'POST', 'shift_id' => '', 'heading' => 'Tambah jam kerja', 'code' => '', 'name' => '', 'start_time' => '09:00', 'end_time' => '17:00', 'late_tolerance_minutes' => 30, 'check_in_opens_minutes' => 60, 'check_in_closes_hours' => 4, 'work_days[]' => [1, 2, 3, 4, 5, 6], 'day_off' => '7', 'is_default' => false]) }}"><x-icon name="plus" class="size-4" />Tambah jam kerja</button>
            </div>
            <div class="table-wrap">
                <table class="table">
                    <thead>
                        <tr>
                            <th>Nama</th>
                            <th>Jam kerja</th>
                            <th>Hari kerja</th>
                            <th>Toleransi terlambat</th>
                            <th>Absen masuk dibuka</th>
                            <th>Batas absen masuk</th>
                            <th>Dipakai</th>
                            <th><span class="sr-only">Tindakan</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($shifts as $shift)
                            <tr>
                                <td><b>{{ $shift->name }}</b><span class="block text-xs text-muted">{{ $shift->is_default ? 'Jam kerja utama' : $shift->code }}</span></td>
                                <td class="num whitespace-nowrap">{{ $shift->hours() }}</td>
                                <td class="whitespace-nowrap">{{ $shift->dayRange() }}</td>
                                <td class="num whitespace-nowrap">{{ $shift->late_tolerance_minutes }} menit</td>
                                <td class="num whitespace-nowrap">
                                    @if ($shift->checkInOpensTime() !== null)
                                        <b>{{ $shift->checkInOpensTime() }}</b>
                                        <span class="block text-xs text-muted">{{ $shift->check_in_opens_minutes }} mnt sebelum</span>
                                    @else
                                        <span class="text-muted">Kapan saja</span>
                                    @endif
                                </td>
                                <td class="num whitespace-nowrap">
                                    @if ($shift->checkInClosesTime() !== null)
                                        <b>{{ $shift->checkInClosesTime() }}</b>
                                        <span class="block text-xs text-muted">{{ $shift->checkInClosesHoursLabel() }} setelah</span>
                                    @else
                                        <span class="text-muted">Tanpa batas</span>
                                    @endif
                                </td>
                                <td class="num whitespace-nowrap">{{ $shift->employees_count }} orang</td>
                                <td class="text-right whitespace-nowrap"><button type="button" class="btn" data-open="shift" data-action="{{ route('hris.work-shifts.update', $shift) }}" data-fill="{{ json_encode(['_method' => 'PUT', 'shift_id' => $shift->id, 'heading' => 'Ubah '.$shift->name, 'code' => $shift->code, 'name' => $shift->name, 'start_time' => substr($shift->start_time, 0, 5), 'end_time' => substr($shift->end_time, 0, 5), 'late_tolerance_minutes' => $shift->late_tolerance_minutes, 'check_in_opens_minutes' => $shift->check_in_opens_minutes, 'check_in_closes_hours' => $shift->check_in_closes_minutes !== null ? $shift->check_in_closes_minutes / 60 : '', 'work_days[]' => $shift->work_days, 'day_off' => $shift->dayOff() ?? '', 'is_default' => $shift->is_default]) }}">Ubah</button>@can('hris.settings.delete')<form method="POST" action="{{ route('hris.work-shifts.destroy', $shift) }}" class="ml-1 inline-flex align-middle" data-confirm="Hapus {{ $shift->name }}? Tindakan ini tidak bisa dibatalkan.">@csrf @method('DELETE')<button class="btn-icon border-transparent text-muted hover:text-danger" aria-label="Hapus {{ $shift->name }}"><x-icon name="trash" class="size-4" /></button></form>@endcan</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>

        <section class="panel min-w-0">
            <div class="panel-head">
                <h2 class="panel-title">Hari libur {{ today()->year }}</h2>
                <span class="num text-xs text-muted">{{ $holidays->count() }} hari libur terdaftar</span>
            </div>
            <form method="POST" action="{{ route('hris.holidays.store') }}" class="grid grid-cols-1 gap-3 border-b border-line-2 bg-mist/40 p-4 sm:grid-cols-[12rem_minmax(0,1fr)_auto] sm:items-end">
                @csrf
                <x-field name="holiday_date" label="Tanggal"><x-input name="holiday_date" type="date" required /></x-field>
                <x-field name="holiday_name" label="Keterangan"><x-input name="holiday_name" placeholder="Contoh: Hari Kemerdekaan RI" required /></x-field>
                <button class="btn btn-primary whitespace-nowrap"><x-icon name="plus" class="size-4" />Tambah hari libur</button>
            </form>
            <div class="table-wrap">
                <table class="table">
                    <thead>
                        <tr>
                            <th>Tanggal</th>
                            <th>Hari</th>
                            <th>Keterangan</th>
                            <th>Status</th>
                            <th><span class="sr-only">Tindakan</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($holidays as $holiday)
                            @php
                                $isPast = $holiday->holiday_date->lt(today());
                                $isToday = $holiday->holiday_date->isToday();
                            @endphp
                            <tr class="{{ $isPast ? 'text-muted' : '' }}">
                                <td class="num font-medium whitespace-nowrap">{{ $holiday->holiday_date->translatedFormat('j M Y') }}</td>
                                <td class="whitespace-nowrap">{{ $holiday->holiday_date->translatedFormat('l') }}</td>
                                <td>{{ $holiday->name }}</td>
                                <td class="whitespace-nowrap">
                                    @if ($isToday)
                                        <span class="font-semibold text-ok">Hari ini</span>
                                    @elseif ($isPast)
                                        <span class="text-xs text-muted">Sudah lewat</span>
                                    @else
                                        <span class="font-semibold text-fiber">Mendatang</span>
                                    @endif
                                </td>
                                <td class="text-right whitespace-nowrap">
                                    <form method="POST" action="{{ route('hris.holidays.destroy', $holiday) }}" class="inline-flex align-middle" data-confirm="Hapus {{ $holiday->name }} dari hari libur? Karyawan tanpa absensi pada tanggal itu akan terhitung tanpa keterangan.">
                                        @csrf
                                        @method('DELETE')
                                        <button class="btn-icon border-transparent text-muted hover:text-danger" aria-label="Hapus {{ $holiday->name }}"><x-icon name="trash" class="size-4" /></button>
                                    </form>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="py-10 text-center text-muted">Belum ada hari libur tahun ini. Tambahkan tanggal libur nasional atau cuti bersama di atas.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>
    </div>

    <dialog id="shift" class="box" aria-label="Jam kerja" @if ($errors->any() && ! $holidayError) data-autoopen @endif>
        <form method="POST" action="{{ $editing ? route('hris.work-shifts.update', $editing) : route('hris.work-shifts.store') }}" class="p-4">
            @csrf
            <input type="hidden" name="_method" value="{{ $editing ? 'PUT' : 'POST' }}">
            <input type="hidden" name="shift_id" value="{{ $editing }}">
            <h2 class="text-base font-bold" data-text="heading">{{ $editing ? 'Ubah jam kerja' : 'Tambah jam kerja' }}</h2>
            <div class="mt-4 grid grid-cols-2 gap-4">
                <x-field name="name" label="Nama"><x-input name="name" required /></x-field>
                <x-field name="code" label="Kode"><x-input name="code" required maxlength="30" /></x-field>
                <x-field name="start_time" label="Masuk"><x-input name="start_time" type="time" required /></x-field>
                <x-field name="end_time" label="Pulang"><x-input name="end_time" type="time" required /></x-field>
                <x-field name="day_off" label="Libur 1 hari" class="col-span-2" hint="Pilih hari liburnya, hari lain otomatis jadi hari kerja. Untuk libur lebih dari satu hari, centang sendiri di bawah.">
                    <select name="day_off" class="input max-w-56" data-day-off>
                        <option value="">Atur sendiri</option>
                        @foreach (WorkShift::DAY_NAMES as $number => $day)<option value="{{ $number }}" @selected((string) old('day_off', $editing ? '' : '7') === (string) $number)>Libur {{ $day }}</option>@endforeach
                    </select>
                </x-field>
                <fieldset class="col-span-2">
                    <legend class="label">Hari kerja</legend>
                    <div class="flex flex-wrap gap-x-4 gap-y-2">@foreach (WorkShift::DAYS as $number => $day)<label class="flex items-center gap-2 text-[13px]"><input type="checkbox" class="check" name="work_days[]" value="{{ $number }}" @checked(in_array($number, $oldDays, true))>{{ $day }}</label>@endforeach</div>
                    @error('work_days')<p class="error">{{ $message }}</p>@enderror
                </fieldset>
                <x-field name="late_tolerance_minutes" label="Toleransi terlambat (menit)" class="col-span-2" hint="Lewat dari toleransi, keterlambatan dihitung sejak jam masuk."><x-input name="late_tolerance_minutes" type="number" min="0" max="120" required class="input max-w-32" /></x-field>
                <x-field name="check_in_opens_minutes" label="Absen masuk dibuka (menit sebelum jam masuk)" hint="Kosongkan bila boleh absen kapan saja sebelum jam masuk."><x-input name="check_in_opens_minutes" type="number" min="0" max="720" class="input max-w-32" /></x-field>
                <x-field name="check_in_closes_hours" label="Batas absen masuk (jam setelah jam masuk)" hint="Lewat dari batas ini tombol absen masuk hilang. Kosongkan bila tanpa batas."><x-input name="check_in_closes_hours" type="number" min="0.5" max="12" step="0.5" class="input max-w-32" /></x-field>
                <label class="col-span-2 flex items-center gap-2.5 text-[13px]"><input type="checkbox" class="check" name="is_default" value="1" @checked(old('is_default'))> Jadikan jam kerja utama</label>
            </div>
            <div class="mt-4 flex justify-end gap-2"><button type="button" class="btn" data-close>Batal</button><button class="btn btn-primary">Simpan jam kerja</button></div>
        </form>
    </dialog>
</x-layouts.app>
