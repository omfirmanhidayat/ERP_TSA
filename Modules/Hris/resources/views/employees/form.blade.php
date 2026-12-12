@php
    use App\Models\Employee;
    use App\Models\Position;
    $isNew = ! $employee->exists;
    $legacyTitle = ! $employee->position_id && filled($employee->job_title) ? $employee->job_title : null;
    $heading = $isNew ? 'Tambah karyawan' : 'Ubah data '.$employee->full_name;
    $back = $isNew ? route('hris.employees.index') : route('hris.employees.show', $employee);
    $chosenSites = array_map('intval', old('_token') ? (array) old('work_site_ids', []) : $assignedSites);
    $selectedPosition = $positions->firstWhere('id', old('position_id', $employee->position_id));
    $selectedManager = (int) old('manager_id', $employee->manager_id);
    $needsManager = $selectedPosition?->requiresSupervisor()
        && ($isNew || $selectedPosition->id !== $employee->position_id || $employee->manager_id !== null);
    $managerOptions = $managers->mapWithKeys(fn ($manager) => [$manager->id => collect([$manager->full_name, $manager->job_title])->filter()->join(', ')]);
    $address = old('_token') ? collect(Employee::ADDRESS_PARTS)->mapWithKeys(fn ($part) => [$part => old('address_'.$part)])->all() : $employee->addressParts();
    $shiftOptions = $shifts->mapWithKeys(fn ($shift) => [$shift->id => $shift->name.', '.$shift->hours().', '.$shift->dayRange()]);
@endphp
<x-layouts.app :title="$heading">
    <x-page-head :title="$heading" :back="$back" :back-label="$isNew ? 'Karyawan' : $employee->full_name" />

    <form method="POST" action="{{ $isNew ? route('hris.employees.store') : route('hris.employees.update', $employee) }}" enctype="multipart/form-data" data-employee-form class="max-w-4xl">
        @csrf
        @unless ($isNew) @method('PUT') @endunless
        @if ($candidate = $candidate ?? null)
            <input type="hidden" name="recruitment_candidate_id" value="{{ $candidate->id }}">
            <div class="panel mb-3 flex flex-wrap items-center gap-3 px-5 py-4 text-sm">
                <x-icon name="user" class="size-5 text-fiber-ink" />
                <span class="min-w-0 flex-1">Data diisi dari rekrutmen <span class="font-medium">{{ $candidate->application_id }}</span>{{ $candidate->vacancy ? ' · '.$candidate->vacancy : '' }}{{ $candidate->placement ? ' · '.$candidate->placement : '' }}. Periksa kembali, lalu lengkapi jabatan, unit, shift, dan lokasi kerja.{{ $candidate->isImage('foto') ? ' Pas foto dari lamaran dipakai sebagai foto profil bila tidak diunggah foto lain.' : '' }}</span>
                <a href="{{ route('hris.recruitment.show', $candidate) }}" class="btn">Lihat lamaran</a>
            </div>
        @endif
        @error('recruitment_candidate_id')<p class="error mb-3">Calon karyawan ini sudah didata atau tidak dilanjutkan.</p>@enderror

        <div class="panel divide-y divide-line">
            <section class="form-section">
                <div><h2 class="panel-title">Pekerjaan</h2><p class="hint">Menentukan tim, absensi, dan penggajian. @if ($isNew)Kolom bertanda * wajib diisi.@endif</p></div>
                <div class="grid gap-4 sm:grid-cols-2">
                    <x-field name="full_name" :required-label="$isNew" label="Nama lengkap" class="sm:col-span-2" hint="Sesuai KTP, tanpa gelar bila tidak perlu."><x-input name="full_name" :value="$employee->full_name" required minlength="3" maxlength="100" autocomplete="name" :autofocus="$isNew" /></x-field>
                    <x-field name="employee_number" :required-label="$isNew" label="NIP" :hint="$isNew ? 'Terisi otomatis melanjutkan NIP terakhir. Juga menjadi username dan kata sandi awal akun login.' : 'Huruf besar dan angka, contoh TSA105.'"><x-input name="employee_number" :value="$employee->employee_number" required maxlength="20" class="uppercase" /></x-field>
                    @php
                        $currentProject = $employee->exists && app(\App\Services\ProjectRequirements::class)->required('employee')
                            ? $employee->projects()->open()->orderBy('projects.id')->value('projects.id')
                            : null;
                    @endphp
                    <x-project-field flow="employee" :value="$currentProject" empty="Tanpa penugasan baru" hint="Memilih project baru menambah penugasan karyawan." />
                    <x-field name="position_id" :required-label="$isNew" label="Jabatan" :hint="$legacyTitle ? 'Jabatan lama: '.$legacyTitle.'. Pilih jabatan yang sesuai dari daftar.' : 'Jabatan level C (rank 1–2) hanya untuk satu orang.'">
                        <select id="position_id" name="position_id" required class="input" data-position-select @error('position_id') aria-invalid="true" @enderror>
                            <option value="">Pilih jabatan</option>
                            @foreach ($positions->groupBy('rank') as $rank => $group)
                                <optgroup label="Rank {{ $rank }} · {{ Position::rankLabel($rank) }}">
                                    @foreach ($group as $position)
                                        @php $takenBy = $employee->position_id !== $position->id ? ($levelCHolders[$position->id] ?? null) : null; @endphp
                                        <option value="{{ $position->id }}" data-parent="{{ $position->parent_id }}" data-supervisor="{{ (int) $position->requiresSupervisor() }}" data-unit="{{ $position->organizational_unit_id }}" @disabled($takenBy) @selected((string) old('position_id', $employee->position_id) === (string) $position->id)>{{ $position->name }}{{ $takenBy ? ' · diisi '.$takenBy : '' }}</option>
                                    @endforeach
                                </optgroup>
                            @endforeach
                        </select>
                    </x-field>
                    <x-field name="organizational_unit_id" :required-label="$isNew" label="Unit" hint="Otomatis mengikuti unit jabatan. Atur unit tiap jabatan di Pengaturan › Jabatan & unit."><x-select name="organizational_unit_id" :options="$units->pluck('name', 'id')" :value="$employee->organizational_unit_id" empty="Pilih unit" required data-unit-select />@unless ($errors->has('organizational_unit_id'))<p class="error" data-unit-warning hidden></p>@endunless @can('hris.settings.manage')<a href="{{ route('hris.positions.index') }}" class="hint underline" data-unit-fix hidden>Buka Jabatan & unit</a>@endcan</x-field>
                    <x-field name="manager_id" label="Atasan langsung" :required-label="$isNew" hint="Wajib untuk jabatan di bawah pimpinan tertinggi. Pilihan mengikuti struktur di Pengaturan › Jabatan & unit.">
                        <select id="manager_id" name="manager_id" class="input" data-manager-select
                                data-new="{{ (int) $isNew }}" data-current-position="{{ $employee->position_id }}" data-current-manager="{{ $employee->manager_id }}"
                                @required($needsManager) @error('manager_id') aria-invalid="true" @enderror>
                            <option value="">{{ $selectedPosition && ! $selectedPosition->requiresSupervisor() ? 'Jabatan puncak tanpa atasan' : 'Pilih atasan langsung' }}</option>
                            @foreach ($managers as $manager)
                                @php
                                    $legacy = $employee->position_id === $selectedPosition?->id && $employee->manager_id === $manager->id;
                                    $eligible = $selectedPosition?->parent_id && $manager->position_id === $selectedPosition->parent_id && $manager->employment_status === 'active';
                                @endphp
                                <option value="{{ $manager->id }}" data-position="{{ $manager->position_id }}" data-active="{{ (int) ($manager->employment_status === 'active') }}"
                                    @disabled(! $eligible && ! $legacy) @if (! $eligible && ! $legacy) hidden @endif
                                    @selected($selectedManager === $manager->id)>{{ $managerOptions[$manager->id] }}</option>
                            @endforeach
                        </select>
                        <p class="hint" data-manager-message hidden></p>
                    </x-field>
                    <x-field name="employment_type" label="Jenis kepegawaian"><x-select name="employment_type" :options="Employee::TYPES" :value="$employee->employment_type" /></x-field>
                    <x-field name="employment_status" label="Status" :hint="$isNew ? null : 'Nonaktif dan Resign langsung menutup akses login.'"><x-select name="employment_status" :options="Employee::STATUSES" :value="$employee->employment_status" /></x-field>
                    <x-field name="join_date" :required-label="$isNew" label="Tanggal bergabung"><x-input name="join_date" type="date" :value="$employee->join_date?->format('Y-m-d')" required /></x-field>
                    <x-field name="probation_ends_on" label="Lulus probation" optional hint="Kosongkan bila belum lulus. Dipakai bila BPJS atau PPh 21 hanya untuk yang sudah lulus probation."><x-input name="probation_ends_on" type="date" :value="$employee->probation_ends_on?->format('Y-m-d')" /></x-field>
                    <div>
                        <label class="label" for="end_date" data-end-label>Kontrak berakhir</label>
                        <x-input name="end_date" type="date" :value="$employee->end_date?->format('Y-m-d')" />
                        @error('end_date')<p class="error">{{ $message }}</p>@else<p class="hint">Kosongkan untuk karyawan tetap.</p>@enderror
                    </div>
                </div>
            </section>

            <section class="form-section">
                <div><h2 class="panel-title">Absensi</h2><p class="hint">Absen hanya diterima di dalam radius lokasi yang dipilih.</p></div>
                <div class="grid gap-4">
                    <x-field name="work_shift_id" :required-label="$isNew" label="Jam kerja" class="sm:max-w-sm"><x-select name="work_shift_id" :options="$shiftOptions" :value="$employee->work_shift_id ?? $shifts->first()?->id" empty="Pilih jam kerja" :required="$isNew" /></x-field>
                    <fieldset @if ($isNew) data-require-work-site @endif>
                        <legend class="label">Lokasi absen @if ($isNew)<span class="text-danger" aria-hidden="true">*</span>@endif</legend>
                        @forelse ($sites as $site)
                            <label class="flex cursor-pointer items-center gap-3 py-1.5 text-sm">
                                <input type="checkbox" class="check" name="work_site_ids[]" value="{{ $site->id }}" @checked(in_array($site->id, $chosenSites, true))>
                                {{ $site->name }} <span class="num text-xs text-muted">radius {{ $site->geofence_radius_meters }} m</span>
                            </label>
                        @empty
                            <p class="text-[13px] text-muted">Belum ada lokasi kerja. <a class="link" href="{{ route('hris.work-sites.index') }}">Tambah lokasi</a></p>
                        @endforelse
                        @error('work_site_ids')<p class="error">{{ $message }}</p>@enderror
                        @error('work_site_ids.*')<p class="error">{{ $message }}</p>@enderror
                    </fieldset>
                </div>
            </section>

            <section class="form-section">
                <div><h2 class="panel-title">Data pribadi</h2><p class="hint">Isi NIK sesuai KTP. Data pribadi lain bisa dilengkapi nanti.</p></div>
                <div class="grid gap-4 sm:grid-cols-2">
                    <div class="flex items-center gap-4 sm:col-span-2">
                        @if ($employee->exists)<x-avatar :employee="$employee" class="size-16! text-lg!" />@endif
                        <x-field name="photo" label="Foto profil" optional hint="JPG, PNG, atau WebP, paling besar 5 MB. Otomatis diperkecil. Karyawan juga bisa menggantinya sendiri di menu akun." class="min-w-0 flex-1">
                            <input id="photo" type="file" name="photo" accept="image/jpeg,image/png,image/webp" class="input py-1.5 text-[13px]">
                        </x-field>
                    </div>
                    <x-field name="phone" label="Nomor HP / WhatsApp" hint="Diawali 08 atau +62, 10–13 angka. Contoh: 0812 3456 7890.">
                        <x-input name="phone" type="tel" :value="$employee->phone" inputmode="tel" maxlength="17" placeholder="08xx xxxx xxxx" autocomplete="tel" data-digits="+" />
                    </x-field>
                    <x-field name="email" label="Email" hint="Contoh: nama@perusahaan.co.id"><x-input name="email" type="email" :value="$employee->email" maxlength="255" placeholder="nama@contoh.co.id" autocomplete="email" /></x-field>
                    <x-field name="identity_number" :required-label="$isNew" label="NIK (KTP)" hint="16 angka sesuai KTP.">
                        <x-input name="identity_number" :value="$employee->identity_number" inputmode="numeric" maxlength="16" pattern="\d{16}" :required="$isNew" placeholder="3275xxxxxxxxxxxx" data-digits />
                    </x-field>
                    <x-field name="gender" label="Jenis kelamin"><x-select name="gender" :options="Employee::GENDERS" :value="$employee->gender" empty="Belum diisi" /></x-field>
                    <x-field name="birth_date" label="Tanggal lahir" hint="Minimal 15 tahun."><x-input name="birth_date" type="date" :value="$employee->birth_date?->format('Y-m-d')" :max="today()->subYears(15)->format('Y-m-d')" min="1940-01-02" /></x-field>
                </div>
            </section>

            <section class="form-section">
                <div><h2 class="panel-title">Alamat</h2><p class="hint">Sesuai KTP atau domisili. Boleh dilengkapi nanti; bila diisi, lengkapi sampai kode pos.</p></div>
                <div class="grid gap-4 sm:grid-cols-6">
                    @if ($address['street'] && ! $address['city'])
                        <p class="hint sm:col-span-6">Alamat lama belum terpisah per bagian. Biarkan bila tidak diubah, atau pecah ke kolom di bawah.</p>
                    @endif
                    <x-field name="address_street" label="Jalan, nomor rumah, blok" class="sm:col-span-6"><x-input name="address_street" :value="$address['street']" maxlength="200" placeholder="Jl. Mawar No. 5, Blok C2" autocomplete="address-line1" /></x-field>
                    <x-field name="address_rt" label="RT" optional class="sm:col-span-1"><x-input name="address_rt" :value="$address['rt']" inputmode="numeric" maxlength="3" placeholder="001" data-digits /></x-field>
                    <x-field name="address_rw" label="RW" optional class="sm:col-span-1"><x-input name="address_rw" :value="$address['rw']" inputmode="numeric" maxlength="3" placeholder="002" data-digits /></x-field>
                    <x-field name="address_village" label="Kelurahan / desa" class="sm:col-span-2"><x-input name="address_village" :value="$address['village']" maxlength="80" placeholder="Jakasampurna" /></x-field>
                    <x-field name="address_district" label="Kecamatan" class="sm:col-span-2"><x-input name="address_district" :value="$address['district']" maxlength="80" placeholder="Bekasi Barat" /></x-field>
                    <x-field name="address_city" label="Kota / kabupaten" class="sm:col-span-2"><x-input name="address_city" :value="$address['city']" maxlength="80" placeholder="Kota Bekasi" autocomplete="address-level2" /></x-field>
                    <x-field name="address_province" label="Provinsi" class="sm:col-span-2"><x-select name="address_province" :options="array_combine(Employee::PROVINCES, Employee::PROVINCES)" :value="$address['province']" empty="Pilih provinsi" /></x-field>
                    <x-field name="address_postal_code" label="Kode pos" class="sm:col-span-2"><x-input name="address_postal_code" :value="$address['postal_code']" inputmode="numeric" maxlength="5" pattern="\d{5}" placeholder="17145" autocomplete="postal-code" data-digits /></x-field>
                </div>
            </section>

            <section class="form-section">
                <div><h2 class="panel-title">Pajak, BPJS, rekening</h2><p class="hint">Hanya terlihat oleh HR dan karyawan itu sendiri. Tanda titik, strip, dan spasi boleh ditulis; yang disimpan angkanya.</p></div>
                <div class="grid gap-4 sm:grid-cols-2">
                    <x-field name="marital_tax_status" label="Status PTKP" hint="TK = tidak kawin, K = kawin; angka = jumlah tanggungan."><x-select name="marital_tax_status" :options="array_combine(Employee::TAX_STATUSES, Employee::TAX_STATUSES)" :value="$employee->marital_tax_status" empty="Belum diisi" /></x-field>
                    <x-field name="tax_number" label="NPWP" hint="15 angka (99.999.999.9-999.999) atau 16 angka NIK."><x-input name="tax_number" :value="$employee->tax_number" inputmode="numeric" maxlength="20" placeholder="99.999.999.9-999.999" data-digits=".-" /></x-field>
                    <x-field name="bpjs_health_number" label="No. BPJS Kesehatan" hint="13 angka, tertera di kartu KIS/JKN."><x-input name="bpjs_health_number" :value="$employee->bpjs_health_number" inputmode="numeric" maxlength="13" placeholder="0001234567890" data-digits /></x-field>
                    <x-field name="bpjs_employment_number" label="No. BPJS Ketenagakerjaan (KPJ)" hint="Biasanya 11 angka."><x-input name="bpjs_employment_number" :value="$employee->bpjs_employment_number" inputmode="numeric" maxlength="11" placeholder="12345678901" data-digits /></x-field>
                    <x-field name="bank_name" :required-label="$isNew" label="Bank">
                        <select id="bank_name" name="bank_name" class="input" @required($isNew) @error('bank_name') aria-invalid="true" @enderror>
                            <option value="">Belum diisi</option>
                            @php $bank = old('bank_name', $employee->bank_name); @endphp
                            @if ($employee->bank_name && ! array_key_exists($employee->bank_name, Employee::BANKS))
                                <option value="{{ $employee->bank_name }}" @selected($bank === $employee->bank_name)>{{ $employee->bank_name }} (data lama)</option>
                            @endif
                            @foreach (Employee::BANKS as $value => $name)
                                <option value="{{ $value }}" @selected($bank === $value)>{{ $name }}</option>
                            @endforeach
                        </select>
                    </x-field>
                    <x-field name="bank_account_number" :required-label="$isNew" label="Nomor rekening" hint="6–20 angka, tanpa spasi."><x-input name="bank_account_number" :value="$employee->bank_account_number" :required="$isNew" inputmode="numeric" maxlength="20" placeholder="1234567890" data-digits /></x-field>
                    <x-field name="bank_account_name" :required-label="$isNew" label="Nama pemilik rekening" class="sm:col-span-2" hint="Sesuai buku tabungan."><x-input name="bank_account_name" :value="$employee->bank_account_name" :required="$isNew" maxlength="100" /></x-field>
                </div>
            </section>
        </div>
        <div class="sticky bottom-0 mt-4 flex gap-2 border-t border-line bg-mist py-3">
            <button class="btn btn-primary">{{ $isNew ? 'Simpan karyawan' : 'Simpan perubahan' }}</button>
            <a href="{{ $back }}" class="btn">Batal</a>
        </div>
    </form>
</x-layouts.app>
