@php
    use App\Services\EmployeeRequests;
    use Illuminate\Support\Carbon;
    $isRequest = $type !== null;
    $employeeOptions = $employees->mapWithKeys(fn ($employee) => [$employee->id => $employee->full_name.' ('.$employee->employee_number.')']);
    $typeOptions = $types->mapWithKeys(fn ($type) => [$type->id => $type->name.(isset($type->rule) ? ' · '.mb_strtolower($type->rule) : '').(($type->requires_attachment ?? false) ? ' (wajib lampiran)' : '')]);
    $date = fn ($value) => $value ? Carbon::parse($value)->translatedFormat('j M Y') : '–';
    $unitTypes = ['company' => 'Perusahaan', 'division' => 'Divisi', 'department' => 'Departemen', 'team' => 'Tim'];
    $action = ['leave' => 'Catat cuti', 'permit' => 'Catat izin', 'overtime' => 'Catat lembur', 'organization' => 'Tambah unit'][$slug];
@endphp
<x-layouts.app :title="$title">
    <x-page-head :title="$title">
        @if ($canManage)
            <button type="button" class="btn btn-primary" data-open="entry"><x-icon name="plus" class="size-4" />{{ $action }}</button>
        @endif
    </x-page-head>

    <div class="panel">
        <form method="GET" class="flex flex-wrap gap-2 border-b border-line-2 px-4 py-3" role="search">
            <x-input name="q" type="search" :value="$search" :placeholder="$isRequest ? 'Nama, NIP, atau alasan' : 'Nama atau kode unit'" aria-label="Cari" maxlength="100" class="input-sm max-w-sm" />
            <button class="btn" type="submit">Cari</button>
        </form>
        <div class="table-wrap">
            <table class="table">
                @if ($isRequest)
                    <thead><tr><th>Karyawan</th><th>Jenis</th><th>Rincian</th><th>Alasan</th><th>Diajukan</th><th>Status</th></tr></thead>
                    <tbody>
                        @forelse ($records as $row)
                            <tr>
                                <td class="whitespace-nowrap"><b>{{ $row->full_name }}</b><span class="num block text-xs text-muted">{{ $row->employee_number }}</span></td>
                                <td class="whitespace-nowrap">{{ $row->type_name ?? 'Lembur' }}</td>
                                <td class="num whitespace-nowrap">{{ $row->display_detail }}@if ($row->pay)<span class="block text-xs text-muted">{{ $row->pay }}</span>@endif</td>
                                <td class="min-w-56 text-muted">{{ $row->reason }}@if ($row->attachment_path ?? null) <a class="link whitespace-nowrap" href="{{ route('hris.requests.attachment', [$type, $row->id]) }}" target="_blank">Lampiran</a>@endif</td>
                                <td class="num whitespace-nowrap text-muted">{{ $date($row->created_at) }}</td>
                                <td class="min-w-40"><x-request-status :status="$row->status" /><x-approval-trail :trail="$row->trail" /></td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="py-12! text-center text-muted">Belum ada pengajuan.</td></tr>
                        @endforelse
                    </tbody>
                @else
                    <thead><tr><th>Unit</th><th>Kode</th><th>Di bawah</th><th>Jenis</th></tr></thead>
                    <tbody>
                        @forelse ($records as $unit)
                            <tr><td><a class="font-semibold hover:underline" href="{{ route('hris.employees.index', ['unit' => $unit->id]) }}">{{ $unit->name }}</a></td><td>{{ $unit->code }}</td><td>{{ $unit->parent?->name ?? '–' }}</td><td>{{ $unitTypes[$unit->unit_type] ?? ucfirst($unit->unit_type) }}</td></tr>
                        @empty
                            <tr><td colspan="4" class="py-12! text-center text-muted">Belum ada unit.</td></tr>
                        @endforelse
                    </tbody>
                @endif
            </table>
        </div>
    </div>

    @if ($canManage)
        <dialog id="entry" class="box" aria-label="{{ $action }}" @if ($errors->any()) data-autoopen @endif>
            <form method="POST" enctype="multipart/form-data" action="{{ route('hris.feature.store', $slug) }}" class="p-4">
                @csrf
                <h2 class="text-base font-bold">{{ $action }}</h2>
                <div class="mt-4 grid grid-cols-2 gap-4">
                    @if ($isRequest)
                        <x-field name="employee_id" label="Karyawan" class="col-span-2"><x-select name="employee_id" :options="$employeeOptions" empty="Pilih karyawan" required /></x-field>
                    @endif
                    @if ($slug === 'leave')
                        <x-field name="leave_type_id" label="Jenis cuti" class="col-span-2"><x-select name="leave_type_id" :options="$typeOptions" empty="Pilih jenis" required /></x-field>
                        <x-field name="start_date" label="Mulai"><x-input name="start_date" type="date" required /></x-field>
                        <x-field name="end_date" label="Selesai"><x-input name="end_date" type="date" required /></x-field>
                        <p class="col-span-2 text-[13px] text-muted">Jumlah hari dihitung dari jadwal kerja karyawan, tanpa hari libur.</p>
                    @elseif ($slug === 'permit')
                        <x-field name="permit_type_id" label="Jenis izin" class="col-span-2"><x-select name="permit_type_id" :options="$typeOptions" empty="Pilih jenis" required /></x-field>
                        <x-field name="starts_at" label="Mulai"><x-input name="starts_at" type="datetime-local" required /></x-field>
                        <x-field name="ends_at" label="Selesai" optional><x-input name="ends_at" type="datetime-local" /></x-field>
                    @elseif ($slug === 'overtime')
                        <x-field name="work_date" label="Tanggal"><x-input name="work_date" type="date" required /></x-field>
                        <x-field name="hours" label="Jumlah jam"><x-input name="hours" type="number" min="0.5" max="12" step="0.5" required /></x-field>
                        <x-field name="day_type" label="Jenis hari" class="col-span-2"><x-select name="day_type" :options="array_map(fn ($day) => $day[0], EmployeeRequests::OVERTIME_DAYS)" empty="Sesuai jadwal kerja" /></x-field>
                    @else
                        <x-field name="name" label="Nama unit" class="col-span-2"><x-input name="name" required /></x-field>
                        <x-field name="code" label="Kode"><x-input name="code" required maxlength="30" /></x-field>
                        <x-field name="unit_type" label="Jenis"><x-select name="unit_type" :options="$unitTypes" value="department" /></x-field>
                        <x-field name="parent_id" label="Di bawah unit" optional class="col-span-2"><x-select name="parent_id" :options="$typeOptions" empty="Tidak ada" /></x-field>
                    @endif
                    @if (in_array($slug, ['leave', 'permit'], true))
                        <x-field name="attachment" label="Lampiran" optional hint="Foto atau PDF, paling besar 10 MB." class="col-span-2"><x-input name="attachment" type="file" /></x-field>
                    @endif
                    @if ($isRequest)
                        <x-field name="reason" label="Alasan" class="col-span-2"><textarea id="reason" name="reason" required rows="2" maxlength="2000" class="input">{{ old('reason') }}</textarea></x-field>
                    @endif
                </div>
                <div class="mt-4 flex justify-end gap-2"><button type="button" class="btn" data-close>Batal</button><button class="btn btn-primary">{{ $isRequest ? 'Kirim untuk disetujui' : 'Simpan' }}</button></div>
            </form>
        </dialog>

    @endif
</x-layouts.app>
