@php
    use App\Models\Employee;
    $private = auth()->user()->can('viewPrivate', $employee);
    $left = $employee->contractDaysLeft();
    $work = [
        'NIP' => $employee->employee_number, 'Unit' => $employee->unit?->name,
        'Jabatan' => $employee->position ? $employee->position->name : ($employee->job_title ? $employee->job_title.' (jabatan lama, belum dipilih dari daftar)' : null),
        'Rank jabatan' => $employee->position ? $employee->position->rank.' · '.App\Models\Position::rankLabel($employee->position->rank) : null,
        'Jenis kepegawaian' => Employee::TYPES[$employee->employment_type] ?? $employee->employment_type,
        'Bergabung' => $employee->join_date->translatedFormat('j F Y').' ('.$employee->tenure().')',
        'Lulus probation' => $employee->probation_ends_on ? $employee->probation_ends_on->translatedFormat('j F Y').($employee->probation_ends_on->isFuture() ? ' (belum)' : '') : 'Belum',
    ];
    if ($employee->end_date) {
        $work[$employee->employment_status === 'resigned' ? 'Hari kerja terakhir' : 'Kontrak berakhir'] = $employee->end_date->translatedFormat('j F Y');
    }
    $work['Jam kerja'] = $employee->shift ? $employee->shift->name.', '.$employee->shift->hours().', '.$employee->shift->dayRange() : 'Mengikuti jam kerja utama';
    $work['Lokasi absen'] = $employee->currentSites->pluck('name')->join(', ');
    if ($employee->relationLoaded('projects')) {
        $work['Project'] = $employee->projects->pluck('label')->join(', ');
    }

    $sections = ['Pekerjaan' => $work, 'Kontak' => ['Telepon' => $employee->phone, 'Email' => $employee->email]];
    if ($private) {
        $sections['Kontak']['Alamat'] = $employee->address;
        $sections['Data pribadi'] = [
            'NIK' => $employee->identity_number,
            'Tanggal lahir' => auth()->user()->can('hris.employee.view') && $employee->birth_date ? $employee->birth_date->translatedFormat('j F Y').' ('.$employee->birth_date->age.' th)' : null,
            'Jenis kelamin' => Employee::GENDERS[$employee->gender] ?? null,
        ];
        $sections['Pajak, BPJS, rekening'] = [
            'Status pajak' => $employee->marital_tax_status, 'NPWP' => $employee->tax_number,
            'BPJS Kesehatan' => $employee->bpjs_health_number, 'BPJS Ketenagakerjaan' => $employee->bpjs_employment_number,
            'Rekening' => $employee->bank_account_number ? trim($employee->bank_name.' '.$employee->bank_account_number).($employee->bank_account_name ? ' a.n. '.$employee->bank_account_name : '') : null,
        ];
    }
    $team = $employee->subordinates->where('employment_status', 'active')->sortBy('full_name');
@endphp
<x-layouts.app :title="$employee->full_name">
    @can('viewAny', Employee::class)
        <a href="{{ route('hris.employees.index') }}" class="mb-3 inline-flex items-center gap-1 text-[13px] font-medium text-muted hover:text-ink"><x-icon name="left" class="size-4" />{{ auth()->user()->can('hris.employee.view') ? 'Karyawan' : 'Tim saya' }}</a>
    @endcan
    <div class="panel">
        <div class="flex flex-wrap items-center gap-4 px-4 pt-5 pb-3">
            <x-avatar :employee="$employee" class="size-14! text-lg!" />
            <div class="min-w-0 flex-1">
                <h1 class="text-[22px] leading-tight font-bold tracking-tight">{{ $employee->full_name }}</h1>
                <p class="mt-1 text-[13px] text-muted">
                    {{ collect([$employee->job_title, $employee->unit?->name])->filter()->join(', ') }}
                    @if ($employee->employment_status !== 'active')
                        <b class="ml-1 text-danger">{{ Employee::STATUSES[$employee->employment_status] }}</b>
                    @elseif ($left !== null && $left <= 45)
                        <b class="num ml-1 {{ $left <= 14 ? 'text-danger' : 'text-amber-ink' }}">{{ $left < 0 ? 'Kontrak lewat '.abs($left).' hari' : 'Kontrak berakhir '.$left.' hari lagi' }}</b>
                    @endif
                </p>
            </div>
            @if ($application ?? null)<a href="{{ route('hris.recruitment.show', $application) }}" class="btn"><x-icon name="image" class="size-4" />Berkas lamaran</a>@endif
            @can('update', $employee)
                <a href="{{ route('hris.employees.edit', $employee) }}" class="btn"><x-icon name="edit" class="size-4" />Ubah data</a>
            @endcan
            @if (auth()->id() === $employee->user_id)<a href="{{ route('hris.me.profile') }}" class="btn"><x-icon name="edit" class="size-4" />Ubah kontak &amp; data pribadi</a>@endif
            @can('delete', $employee)
                <form method="POST" action="{{ route('hris.employees.destroy', $employee) }}" data-confirm="Hapus {{ $employee->full_name }} dari daftar karyawan? Akun login dan role-nya ikut dihapus. Riwayat absensi, pengajuan, dan slip gaji tetap tersimpan." data-confirm-button="Hapus karyawan">@csrf @method('DELETE')<button class="btn text-danger"><x-icon name="trash" class="size-4" />Hapus</button></form>
            @endcan
        </div>
        <nav class="tabs" aria-label="Bagian data">
            @foreach ($tabs as $key => $label)
                <a class="tab" href="{{ route('hris.employees.show', ['employee' => $employee, 'tab' => $key]) }}" @if ($tab === $key) aria-current="true" @endif>{{ $label }}</a>
            @endforeach
        </nav>

        @if ($tab === 'profile')
            <div class="grid lg:grid-cols-[minmax(0,1fr)_18rem]">
                <div class="divide-y divide-line-2">
                    @foreach ($sections as $heading => $items)
                        <section class="grid gap-x-6 gap-y-3 p-4 sm:grid-cols-[11rem_minmax(0,1fr)]">
                            <h2 class="panel-title">{{ $heading }}</h2>
                            <dl class="grid content-start gap-y-2.5 text-[13px]">
                                @foreach ($items as $label => $value)
                                    <div class="grid grid-cols-[9.5rem_minmax(0,1fr)] gap-3"><dt class="text-muted">{{ $label }}</dt><dd class="break-words {{ $value ? '' : 'text-muted' }}">{{ $value ?: 'Belum diisi' }}</dd></div>
                                @endforeach
                            </dl>
                        </section>
                    @endforeach
                </div>
                <aside class="border-t border-line-2 p-4 text-[13px] lg:border-t-0 lg:border-l">
                    <h2 class="panel-title mb-3">Posisi dalam tim</h2>
                    <p class="text-muted">Atasan langsung</p>
                    @if ($employee->manager)
                        <p class="mt-1">
                            @can('view', $employee->manager)
                                <a class="font-semibold hover:underline" href="{{ route('hris.employees.show', $employee->manager) }}">{{ $employee->manager->full_name }}</a>
                            @else
                                <b>{{ $employee->manager->full_name }}</b>
                            @endcan
                            <span class="block text-muted">{{ $employee->manager->job_title }}</span>
                        </p>
                    @else
                        <p class="mt-1">Tidak ada</p>
                    @endif
                    @if ($team->isNotEmpty())
                        <p class="mt-4 text-muted">Bawahan langsung ({{ $team->count() }})</p>
                        <ul class="mt-1.5 grid gap-1.5">
                            @foreach ($team as $member)
                                <li>@can('view', $member)<a class="hover:underline" href="{{ route('hris.employees.show', $member) }}">{{ $member->full_name }}</a>@else {{ $member->full_name }} @endcan</li>
                            @endforeach
                        </ul>
                    @endif
                </aside>
            </div>
        @elseif ($tab === 'attendance')
            <div class="flex flex-wrap items-center justify-between gap-3 border-b border-line-2 px-4 py-3">
                <x-month-nav :month="$month" route="hris.employees.show" :params="['employee' => $employee->id]" />
                <x-month-totals :totals="$totals" />
            </div>
            <x-attendance-days :days="$days" :employee="$employee" />
        @elseif ($tab === 'salary')
            @include('hris::employees._salary')
        @elseif ($tab === 'account')
            @php
                $account = $employee->user;
                $suggestedRole = $account?->getRoleNames()->first() ?? ($team->isNotEmpty() ? 'Atasan' : 'Karyawan');
                $setsRole = App\Http\Controllers\HrisEmployeeAccountController::setsRole(auth()->user(), $account, collect($roles));
            @endphp
            <form method="POST" action="{{ route('hris.employees.account', $employee) }}" class="grid max-w-2xl gap-4 p-4 sm:grid-cols-2" autocomplete="off">
                @csrf
                @method('PUT')
                @unless ($account)
                    <p class="text-[13px] text-muted sm:col-span-2">Karyawan ini belum punya akun. Username dan kata sandi awalnya mengikuti NIP; ubah bila perlu, lalu sampaikan langsung ke yang bersangkutan.</p>
                @endunless
                <x-field name="username" label="Username"><x-input name="username" :value="$account?->username ?? App\Services\EmployeeAccounts::usernameFor($employee->employee_number)" required autocapitalize="none" /></x-field>
                <x-field name="account_email" label="Email"><x-input name="account_email" type="email" :value="$account?->email ?? $employee->email" required /></x-field>
                @if ($setsRole)
                    <x-field name="role" label="Role"><x-select name="role" :options="array_combine($roles, $roles)" :value="$suggestedRole" /></x-field>
                @endif
                <x-field name="password" :label="$account ? 'Kata sandi baru' : 'Kata sandi'" optional :hint="$account ? 'Kosongkan bila tidak diganti. Minimal 6 karakter, berisi huruf dan angka.' : 'Kosongkan untuk memakai NIP ('.$employee->employee_number.').'"><x-input name="password" type="password" autocomplete="new-password" /></x-field>
                @if ($setsRole)
                <dl class="grid gap-2 rounded-md bg-mist px-4 py-3 text-[13px] sm:col-span-2">
                    <div class="flex gap-3"><dt class="w-24 shrink-0 font-semibold">Karyawan</dt><dd class="text-muted">Absen, mengajukan koreksi, melihat data sendiri.</dd></div>
                    <div class="flex gap-3"><dt class="w-24 shrink-0 font-semibold">Atasan</dt><dd class="text-muted">Ditambah melihat absensi tim dan memutuskan koreksi mereka.</dd></div>
                    <div class="flex gap-3"><dt class="w-24 shrink-0 font-semibold">HR Admin</dt><dd class="text-muted">Mengelola semua karyawan, absensi, dan pengaturan HRIS.</dd></div>
                    <div class="flex gap-3"><dt class="w-24 shrink-0 font-semibold">Lainnya</dt><dd class="text-muted">Lihat dan atur aksesnya di <a class="link" href="{{ route('access.index') }}">Role & akses</a>.</dd></div>
                </dl>
                @endif
                <div class="sm:col-span-2"><button class="btn btn-primary">{{ $account ? 'Simpan akun' : 'Buat akun' }}</button></div>
            </form>
        @elseif ($tab === 'sites')
            <form method="POST" action="{{ route('hris.employees.sites', $employee) }}" class="grid gap-4 p-4">
                @csrf @method('PUT')
                <div>
                    <h2 class="panel-title">Lokasi kerja</h2>
                    <p class="mt-1 text-[13px] text-muted">Karyawan hanya bisa absen di lokasi yang dicentang. Lokasi yang dilepas tetap tercatat di riwayat sampai kemarin.</p>
                </div>
                <div class="grid gap-2 sm:grid-cols-2 lg:grid-cols-3">
                    @forelse ($sites as $site)
                        <label class="flex items-start gap-2.5 rounded-md border border-line-2 p-3 text-[13px] hover:border-fiber/50">
                            <input type="checkbox" class="check mt-0.5" name="work_site_ids[]" value="{{ $site->id }}" @checked(in_array($site->id, array_map('intval', (array) old('work_site_ids', $assignedSites)), true))>
                            <span><b class="block">{{ $site->name }}</b><span class="num text-xs text-muted">{{ $site->code }} · radius {{ $site->geofence_radius_meters }} m</span></span>
                        </label>
                    @empty
                        <p class="text-[13px] text-muted">Belum ada lokasi kerja aktif.</p>
                    @endforelse
                </div>
                @error('work_site_ids')<p class="error">{{ $message }}</p>@enderror
                <div class="flex flex-wrap items-center gap-3">
                    <button class="btn btn-primary">Simpan lokasi kerja</button>
                    @can('hris.settings.manage')<a href="{{ route('hris.work-sites.index') }}" class="link text-[13px]">Atur daftar lokasi</a>@endcan
                </div>
            </form>
            @if ($siteHistory->isNotEmpty())
                <div class="table-wrap border-t border-line-2">
                    <table class="table">
                        <thead><tr><th>Riwayat lokasi</th><th>Mulai</th><th>Sampai</th></tr></thead>
                        <tbody>
                            @foreach ($siteHistory as $row)
                                <tr @class(['text-muted' => $row->effective_until && $row->effective_until < today()->toDateString()])>
                                    <td>{{ $row->name }}</td>
                                    <td class="num">{{ Carbon\Carbon::parse($row->effective_from)->translatedFormat('j M Y') }}</td>
                                    <td class="num">{{ $row->effective_until ? Carbon\Carbon::parse($row->effective_until)->translatedFormat('j M Y') : 'Sekarang' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        @elseif ($tab === 'shift')
            <form method="POST" action="{{ route('hris.employees.shift', $employee) }}" class="grid gap-4 p-4">
                @csrf @method('PUT')
                <div>
                    <h2 class="panel-title">Jam kerja</h2>
                    <p class="mt-1 text-[13px] text-muted">Keterlambatan dan hari kerja dihitung dari jam kerja ini. Absensi yang sudah tercatat tidak berubah.</p>
                </div>
                <div class="grid gap-2 sm:grid-cols-2 lg:grid-cols-3">
                    @foreach ($shifts as $shift)
                        <label class="flex items-start gap-2.5 rounded-md border border-line-2 p-3 text-[13px] hover:border-fiber/50">
                            <input type="radio" class="check mt-0.5" name="work_shift_id" value="{{ $shift->id }}" @checked((int) old('work_shift_id', $employee->work_shift_id) === $shift->id)>
                            <span><b class="block">{{ $shift->name }}@if ($shift->is_default) <span class="font-normal text-muted">· utama</span>@endif</b><span class="num text-xs text-muted">{{ $shift->hours() }} · {{ $shift->dayRange() }} · toleransi {{ $shift->late_tolerance_minutes }} menit</span></span>
                        </label>
                    @endforeach
                    <label class="flex items-start gap-2.5 rounded-md border border-dashed border-line-2 p-3 text-[13px]">
                        <input type="radio" class="check mt-0.5" name="work_shift_id" value="" @checked(! old('work_shift_id', $employee->work_shift_id))>
                        <span><b class="block">Ikut jam kerja utama</b><span class="text-xs text-muted">Ikut berubah bila jam kerja utama diganti</span></span>
                    </label>
                </div>
                @error('work_shift_id')<p class="error">{{ $message }}</p>@enderror
                <div class="flex flex-wrap items-center gap-3">
                    <button class="btn btn-primary">Simpan jam kerja</button>
                    @can('hris.settings.manage')<a href="{{ route('hris.work-shifts.index') }}" class="link text-[13px]">Atur daftar jam kerja</a>@endcan
                </div>
            </form>
        @endif
    </div>
</x-layouts.app>
