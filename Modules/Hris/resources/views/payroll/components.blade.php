@php
    use App\Models\PayrollComponent;
    $rp = fn ($value) => 'Rp '.number_format((float) $value, 0, ',', '.');
    $sum = fn ($rows, $calculation, $fixed = null) => $rows->filter(fn ($row) => $row->component->component_type === 'earning' && $row->component->calculation_type === $calculation && ($fixed === null || $row->component->bpjs_basis === $fixed))->sum('amount');
@endphp
<x-layouts.app title="Komponen gaji">
    <x-page-head title="Komponen gaji">
        @if ($tab === 'components')<button type="button" class="btn btn-primary" data-open="component" data-action="{{ route('hris.payroll-components.store') }}" data-fill="{{ json_encode(['_method' => 'POST', 'name' => '', 'component_type' => 'earning', 'calculation_type' => 'fixed', 'taxable' => true, 'bpjs_basis' => false, 'is_active' => true, 'heading' => 'Tambah komponen']) }}"><x-icon name="plus" class="size-4" />Tambah komponen</button>@endif
    </x-page-head>
    <div class="panel">
        <nav class="tabs" aria-label="Tampilan">
            <a class="tab" href="{{ route('hris.payroll-components.index') }}" @if ($tab === 'employees') aria-current="true" @endif>Per karyawan</a>
            <a class="tab" href="{{ route('hris.payroll-components.index', ['tab' => 'components']) }}" @if ($tab === 'components') aria-current="true" @endif>Daftar komponen</a>
        </nav>
        @if ($tab === 'employees')
            <form method="GET" class="flex flex-wrap items-center gap-3 border-b border-line-2 px-4 py-3" data-filter>
                <div class="relative w-full sm:w-72"><x-icon name="search" class="absolute top-2.5 left-3 size-4 text-muted" /><input type="search" name="q" value="{{ request('q') }}" placeholder="Nama atau NIP" aria-label="Cari karyawan" class="input input-sm pl-9"></div>
                @if ($unsetCount)<a class="text-[13px] font-semibold {{ request()->boolean('unset') ? 'text-ink' : 'text-amber-ink' }} hover:underline" href="{{ request()->boolean('unset') ? route('hris.payroll-components.index') : route('hris.payroll-components.index', ['unset' => 1]) }}">{{ request()->boolean('unset') ? 'Tampilkan semua' : $unsetCount.' belum diatur' }}</a>@endif
            </form>
            <form id="probation" method="POST" action="{{ route('hris.payroll-components.probation') }}" class="flex flex-wrap items-end gap-3 border-b border-line-2 bg-mist px-4 py-3">
                @csrf
                <div><label class="label" for="probation_ends_on">Lulus probation pada</label><x-input name="probation_ends_on" type="date" class="input-sm" :value="today()->toDateString()" /></div>
                <button class="btn" name="action" value="set">Simpan untuk yang dicentang</button>
                <button class="btn" name="action" value="clear">Tandai belum lulus</button>
                <p class="text-[13px] text-muted">Dipakai bila BPJS atau PPh 21 hanya untuk yang sudah lulus probation (<a class="link" href="{{ route('hris.payroll-rules.index') }}">BPJS & PPh 21</a>).</p>
                @error('employee_ids')<p class="error w-full">{{ $message }}</p>@enderror
                @error('probation_ends_on')<p class="error w-full">{{ $message }}</p>@enderror
            </form>
            <div class="table-wrap">
                <table class="table">
                    <thead><tr><th class="w-8"><input type="checkbox" class="check" data-check-group="employee_ids[]" aria-label="Pilih semua yang tampil"></th><th>Karyawan</th><th>Unit</th><th>Lulus probation</th><th class="text-right">Upah tetap sebulan</th><th class="text-right">Tunjangan tidak tetap</th><th class="text-right">Per hari hadir</th></tr></thead>
                    <tbody>
                        @forelse ($employees as $employee)
                            @php $rows = $amounts->get($employee->id) ?? collect(); @endphp
                            <tr data-row>
                                <td><input type="checkbox" class="check" form="probation" name="employee_ids[]" value="{{ $employee->id }}" @checked(in_array($employee->id, old('employee_ids', []))) aria-label="Pilih {{ $employee->full_name }}"></td>
                                <td class="whitespace-nowrap"><a data-main class="font-semibold" href="{{ route('hris.employees.show', ['employee' => $employee, 'tab' => 'salary']) }}">{{ $employee->full_name }}</a><span class="block text-xs text-muted">{{ $employee->job_title }}</span></td>
                                <td class="whitespace-nowrap">{{ $employee->unit?->name ?? '–' }}</td>
                                <td class="num whitespace-nowrap {{ $employee->passedProbation(today()) ? '' : 'text-amber-ink' }}">{{ $employee->probation_ends_on?->translatedFormat('j M Y') ?? 'Belum' }}</td>
                                @if ($rows->isEmpty())
                                    <td colspan="3" class="text-right font-semibold text-amber-ink">Belum diatur</td>
                                @else
                                    @foreach ([$sum($rows, 'fixed', true), $sum($rows, 'fixed', false), $sum($rows, 'daily')] as $value)<td class="num text-right whitespace-nowrap">{{ $value ? $rp($value) : '–' }}</td>@endforeach
                                @endif
                            </tr>
                        @empty
                            <tr><td colspan="7" class="py-12! text-center text-muted">Tidak ada karyawan yang cocok.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        @else
            <div class="table-wrap">
                <table class="table">
                    <thead><tr><th>Komponen</th><th>Jenis</th><th>Dihitung</th><th>Kena pajak</th><th>Upah tetap</th><th><span class="sr-only">Tindakan</span></th></tr></thead>
                    <tbody>
                        @foreach ($components as $component)
                            @php $automatic = in_array($component->code, PayrollComponent::AUTOMATIC, true); @endphp
                            <tr class="{{ $component->is_active ? '' : 'text-muted' }}">
                                <td class="font-semibold">{{ $component->name }}{{ $component->is_active ? '' : ' (nonaktif)' }}</td>
                                <td>{{ PayrollComponent::TYPES[$component->component_type] }}</td>
                                <td>{{ $automatic ? 'Otomatis' : PayrollComponent::CALCULATIONS[$component->calculation_type] ?? '–' }}</td>
                                <td>{{ $component->component_type === 'earning' ? ($component->taxable ? 'Ya' : 'Tidak') : '–' }}</td>
                                <td>{{ $component->component_type === 'earning' ? ($component->bpjs_basis ? 'Ya' : 'Tidak') : '–' }}</td>
                                <td class="text-right">@unless ($automatic)<button type="button" class="link" data-open="component" data-action="{{ route('hris.payroll-components.update', $component) }}" data-fill="{{ json_encode(['_method' => 'PUT', 'heading' => 'Ubah komponen'] + $component->only(['name', 'component_type', 'calculation_type', 'taxable', 'bpjs_basis', 'is_active'])) }}">Ubah</button>@endunless</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <p class="border-t border-line-2 px-4 py-3 text-[13px] text-muted">Upah tetap adalah gaji pokok dan tunjangan yang tidak bergantung kehadiran. Iuran BPJS dan upah lembur dihitung dari sini.</p>
        @endif
    </div>

    <dialog id="component" class="box" aria-label="Komponen gaji" @if ($errors->any()) data-autoopen @endif>
        <form method="POST" action="{{ route('hris.payroll-components.store') }}" class="p-4">
            @csrf
            <input type="hidden" name="_method" value="POST">
            <h2 class="text-base font-bold" data-text="heading">Tambah komponen</h2>
            <div class="mt-4 grid gap-4 sm:grid-cols-2">
                <x-field name="name" label="Nama" class="sm:col-span-2"><x-input name="name" required maxlength="100" placeholder="Tunjangan jabatan" /></x-field>
                <x-field name="component_type" label="Jenis"><x-select name="component_type" :options="PayrollComponent::TYPES" /></x-field>
                <x-field name="calculation_type" label="Dihitung"><x-select name="calculation_type" :options="PayrollComponent::CALCULATIONS" /></x-field>
                <fieldset class="grid gap-2.5 text-[13px] sm:col-span-2">
                    <label class="flex items-center gap-2.5"><input type="checkbox" class="check" name="taxable" value="1" checked> Kena pajak</label>
                    <label class="flex items-center gap-2.5"><input type="checkbox" class="check" name="bpjs_basis" value="1"> Termasuk upah tetap (dasar BPJS dan lembur)</label>
                    <label class="flex items-center gap-2.5"><input type="checkbox" class="check" name="is_active" value="1" checked> Masih dipakai</label>
                </fieldset>
            </div>
            <div class="mt-4 flex justify-end gap-2"><button type="button" class="btn" data-close>Batal</button><button class="btn btn-primary">Simpan komponen</button></div>
        </form>
    </dialog>
</x-layouts.app>
