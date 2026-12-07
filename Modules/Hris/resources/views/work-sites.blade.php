@php
    $blank = ['site_id' => '', 'code' => '', 'name' => '', 'address' => '', 'latitude' => '', 'longitude' => '', 'geofence_radius_meters' => 100, 'is_active' => true, 'heading' => 'Tambah lokasi kerja'];
    $editing = old('site_id');
@endphp
<x-layouts.app title="Lokasi kerja">
    <x-page-head title="Lokasi kerja" meta="Karyawan hanya bisa absen di dalam radius lokasi yang ditugaskan kepadanya.">
        <button type="button" class="btn btn-primary" data-open="site" data-action="{{ route('hris.work-sites.store') }}" data-fill="{{ json_encode(['_method' => 'POST'] + $blank) }}"><x-icon name="plus" class="size-4" />Tambah lokasi</button>
    </x-page-head>
    @include('hris::_unassigned', [
        'employees' => $unplaced, 'title' => 'belum punya lokasi kerja', 'hint' => 'Mereka belum bisa absen sampai ditugaskan ke satu lokasi.',
        'action' => route('hris.work-sites.assign-unplaced'), 'field' => 'work_site_id', 'label' => 'Tugaskan yang dicentang ke',
        'options' => $sites->where('is_active', true)->pluck('name', 'id'), 'button' => 'Tugaskan',
    ])
    <div class="panel">
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>Lokasi</th><th>Alamat</th><th>Radius</th><th>Karyawan</th><th><span class="sr-only">Tindakan</span></th></tr></thead>
                <tbody>
                    @forelse ($sites as $site)
                        <tr>
                            <td><b>{{ $site->name }}</b><span class="block text-xs text-muted">{{ $site->code }}{{ $site->is_active ? '' : ', tidak dipakai' }}</span></td>
                            <td class="min-w-52">{{ $site->address ?? '–' }}<a class="link num block w-fit text-xs" target="_blank" rel="noopener" href="https://www.google.com/maps?q={{ $site->latitude }},{{ $site->longitude }}">{{ number_format($site->latitude, 5) }}, {{ number_format($site->longitude, 5) }}</a></td>
                            <td class="num whitespace-nowrap">{{ $site->geofence_radius_meters }} m</td>
                            <td class="num">
                                @if ($site->currentEmployees->isEmpty())
                                    <span class="text-muted">Belum ada</span>
                                @else
                                    <details>
                                        <summary class="link">{{ $site->currentEmployees->count() }} orang</summary>
                                        <ul class="mt-2 grid gap-1">@foreach ($site->currentEmployees as $employee)<li><a class="hover:underline" href="{{ route('hris.employees.edit', $employee) }}">{{ $employee->full_name }}</a></li>@endforeach</ul>
                                    </details>
                                @endif
                            </td>
                            <td class="text-right whitespace-nowrap">
                                @if ($site->is_active)<button type="button" class="btn" data-open="assign-{{ $site->id }}">Atur karyawan</button>@endif
                                <button type="button" class="btn" data-open="site" data-action="{{ route('hris.work-sites.update', $site) }}" data-fill="{{ json_encode(['_method' => 'PUT', 'site_id' => $site->id, 'heading' => 'Ubah '.$site->name] + $site->only(['code', 'name', 'address', 'latitude', 'longitude', 'geofence_radius_meters', 'is_active'])) }}">Ubah</button>
                                @can('hris.settings.delete')<form method="POST" action="{{ route('hris.work-sites.destroy', $site) }}" class="ml-1 inline-flex align-middle" data-confirm="Hapus {{ $site->name }}? Tindakan ini tidak bisa dibatalkan.">@csrf @method('DELETE')<button class="btn-icon border-transparent text-muted hover:text-danger" aria-label="Hapus {{ $site->name }}"><x-icon name="trash" class="size-4" /></button></form>@endcan
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="py-12! text-center text-muted">Belum ada lokasi. Tambahkan satu agar karyawan bisa absen.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <dialog id="site" class="box" aria-label="Lokasi kerja" @if ($errors->any() && ! $errors->hasAny(['employee_ids', 'work_site_id', 'delete'])) data-autoopen @endif>
        <form method="POST" action="{{ $editing ? route('hris.work-sites.update', $editing) : route('hris.work-sites.store') }}" class="p-4">
            @csrf
            <input type="hidden" name="_method" value="{{ $editing ? 'PUT' : 'POST' }}">
            <input type="hidden" name="site_id" value="{{ $editing }}">
            <h2 class="text-base font-bold" data-text="heading">{{ $editing ? 'Ubah lokasi kerja' : 'Tambah lokasi kerja' }}</h2>
            <div class="mt-4 grid grid-cols-2 gap-4">
                <x-field name="name" label="Nama lokasi" class="col-span-2"><x-input name="name" required /></x-field>
                <x-field name="code" label="Kode"><x-input name="code" required maxlength="30" /></x-field>
                <x-field name="geofence_radius_meters" label="Radius (meter)"><x-input name="geofence_radius_meters" type="number" min="20" max="5000" value="100" required /></x-field>
                <x-field name="address" label="Alamat" optional class="col-span-2"><x-input name="address" /></x-field>
                <x-field name="latitude" label="Latitude"><x-input name="latitude" required inputmode="text" placeholder="-6.2088" /></x-field>
                <x-field name="longitude" label="Longitude"><x-input name="longitude" required inputmode="text" placeholder="106.8456" /></x-field>
                <p class="col-span-2 text-[13px] text-muted"><button type="button" data-use-location class="link">Pakai posisi saya sekarang</button> <span data-location-note role="status">atau salin koordinat dari Google Maps.</span></p>
                <label class="col-span-2 flex items-center gap-2.5 text-[13px]"><input type="checkbox" class="check" name="is_active" value="1" @checked(old('_token') ? old('is_active') : true)> Lokasi masih dipakai</label>
            </div>
            <div class="mt-4 flex justify-end gap-2"><button type="button" class="btn" data-close>Batal</button><button class="btn btn-primary">Simpan lokasi</button></div>
        </form>
    </dialog>

    @foreach ($sites->where('is_active', true) as $site)
        @php($assigned = $site->currentEmployees->pluck('id')->all())
        <dialog id="assign-{{ $site->id }}" class="box" aria-label="Karyawan di {{ $site->name }}">
            <form method="POST" action="{{ route('hris.work-sites.assign', $site->id) }}" class="p-4">
                @csrf
                <h2 class="text-base font-bold">Karyawan di {{ $site->name }}</h2>
                <p class="mt-1 text-[13px] text-muted">Centang untuk menugaskan, hapus centang untuk melepas dari lokasi ini. Lokasi lain milik karyawan tidak berubah.</p>
                <div class="mt-3 flex items-center gap-2">
                    <input type="search" class="input input-sm" placeholder="Cari nama atau NIK" data-filter-list="assign-list-{{ $site->id }}" aria-label="Cari karyawan">
                    <span class="num shrink-0 text-xs text-muted" data-checked-count="assign-list-{{ $site->id }}">{{ count($assigned) }} dicentang</span>
                </div>
                <div id="assign-list-{{ $site->id }}" class="mt-2 max-h-80 overflow-y-auto rounded-md border border-line p-2">
                    @foreach ($employees->sortByDesc(fn ($employee) => in_array($employee->id, $assigned, true))->values() as $employee)
                        @php($has = in_array($employee->id, $assigned, true))
                        <label class="flex cursor-pointer items-center gap-3 rounded-full px-2.5 py-1.5 text-[13px] hover:bg-pill" data-filter-text="{{ mb_strtolower($employee->full_name.' '.$employee->employee_number) }}"><input type="checkbox" class="check" name="employee_ids[]" value="{{ $employee->id }}" @checked($has)>{{ $employee->full_name }}@if ($has)<span class="rounded-full bg-fiber-soft px-2 text-[11px] text-fiber-ink">bertugas</span>@endif <span class="num ml-auto text-xs text-muted">{{ $employee->employee_number }}</span></label>
                    @endforeach
                </div>
                <div class="mt-4 flex justify-end gap-2"><button type="button" class="btn" data-close>Batal</button><button class="btn btn-primary">Simpan</button></div>
            </form>
        </dialog>
    @endforeach
</x-layouts.app>
