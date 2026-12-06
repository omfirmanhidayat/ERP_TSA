@php
    $rp = fn ($value) => 'Rp '.number_format((float) $value, 0, ',', '.');
    $unit = fn ($component) => $component->calculation_type === 'daily' ? ' per hari hadir' : ' per bulan';
    $currentIds = $current->pluck('id')->all();
    $months = collect(range(1, 12))->mapWithKeys(fn ($month) => [$month => Carbon\CarbonImmutable::create(2000, $month)->translatedFormat('F')]);
@endphp
<div class="grid lg:grid-cols-[minmax(0,1fr)_20rem]">
    <div class="min-w-0">
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-line-2 px-4 py-3.5"><h2 class="panel-title">Komponen gaji</h2><button type="button" class="btn" data-open="salary" data-fill="{{ json_encode(['payroll_component_id' => '', 'amount' => '', 'effective_from' => today()->startOfMonth()->toDateString()]) }}"><x-icon name="plus" class="size-4" />Atur nilai</button></div>
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>Komponen</th><th class="text-right">Nilai</th><th>Berlaku mulai</th><th><span class="sr-only">Tindakan</span></th></tr></thead>
                <tbody>
                    @forelse ($amounts as $row)
                        @php $isCurrent = in_array($row->id, $currentIds, true); @endphp
                        <tr class="{{ $isCurrent || $row->effective_from->isFuture() ? '' : 'text-muted' }}">
                            <td class="{{ $isCurrent ? 'font-semibold' : '' }}">{{ $row->component->name }}@if ($row->component->component_type === 'deduction') <span class="font-normal text-muted">(potongan)</span>@endif</td>
                            <td class="num text-right whitespace-nowrap">{{ $rp($row->amount) }}<span class="text-muted">{{ $unit($row->component) }}</span></td>
                            <td class="num whitespace-nowrap">{{ $row->effective_from->translatedFormat('j M Y') }}{{ $row->effective_from->isFuture() ? ', belum berlaku' : ($isCurrent ? '' : ', tidak berlaku lagi') }}</td>
                            <td class="text-right whitespace-nowrap">
                                @if ($isCurrent)<button type="button" class="link" data-open="salary" data-fill="{{ json_encode(['payroll_component_id' => $row->payroll_component_id, 'amount' => (int) $row->amount, 'effective_from' => today()->startOfMonth()->toDateString()]) }}">Ubah</button>@endif
                                <form method="POST" action="{{ route('hris.salary.unassign', [$employee, $row]) }}" class="ml-3 inline" data-confirm="Hapus {{ $row->component->name }} {{ $rp($row->amount) }}?">@csrf @method('DELETE')<button class="text-[13px] font-semibold text-danger hover:underline">Hapus</button></form>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="py-10! text-center text-muted">Gaji belum diatur, jadi karyawan ini tidak ikut dihitung.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="border-t border-line px-4 py-3.5"><h2 class="panel-title">Slip gaji</h2></div>
        <div class="table-wrap border-t border-line-2">
            <table class="table">
                <tbody>
                    @forelse ($payslips as $item)
                        <tr data-row><td><a data-main class="font-semibold" href="{{ route('hris.payroll.payslip', $item) }}">{{ $item->period->title() }}</a></td><td><x-payroll-status :status="$item->period->status" /></td><td class="num text-right">{{ $rp($item->net_amount) }}</td></tr>
                    @empty
                        <tr><td class="py-8! text-center text-muted">Belum ada slip gaji.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
    <form method="POST" action="{{ route('hris.salary.opening', $employee) }}" class="grid content-start gap-4 border-t border-line-2 p-4 lg:border-t-0 lg:border-l">
        @csrf
        @method('PUT')
        <div><h2 class="panel-title">Saldo awal pajak {{ today()->year }}</h2><p class="mt-1 text-[13px] text-muted">Untuk gaji yang dibayar sebelum memakai sistem ini, atau dari perusahaan lain. Dipakai saat menghitung pajak Desember.</p></div>
        <input type="hidden" name="year" value="{{ today()->year }}">
        <x-field name="through_month" label="Sampai bulan"><x-select name="through_month" :options="$months" :value="$opening?->through_month ?? max(1, today()->month - 1)" /></x-field>
        <x-field name="taxable_gross" label="Penghasilan kotor kena pajak"><x-money name="taxable_gross" :value="$opening?->taxable_gross" required /></x-field>
        <x-field name="pension_contribution" label="Iuran JHT dan JP karyawan"><x-money name="pension_contribution" :value="$opening?->pension_contribution" required /></x-field>
        <x-field name="tax_withheld" label="PPh 21 yang sudah dipotong"><x-money name="tax_withheld" :value="$opening?->tax_withheld" required /></x-field>
        <div><button class="btn">Simpan saldo awal</button></div>
    </form>
</div>
<dialog id="salary" class="box" aria-label="Atur nilai komponen" @if ($errors->hasAny(['payroll_component_id', 'effective_from'])) data-autoopen @endif>
    <form method="POST" action="{{ route('hris.salary.assign', $employee) }}" class="p-4">
        @csrf
        <h2 class="text-base font-bold">Atur nilai komponen</h2>
        <div class="mt-4 grid gap-4 sm:grid-cols-2">
            <x-field name="payroll_component_id" label="Komponen" class="sm:col-span-2"><x-select name="payroll_component_id" :options="$components->mapWithKeys(fn ($component) => [$component->id => $component->name.$unit($component)])" empty="Pilih komponen" required /></x-field>
            <x-field name="amount" label="Nilai" hint="Isi 0 untuk menghentikan."><x-money name="amount" required /></x-field>
            <x-field name="effective_from" label="Berlaku mulai" hint="Nilai lama tetap dipakai sebelum tanggal ini."><x-input name="effective_from" type="date" required /></x-field>
        </div>
        <div class="mt-4 flex justify-end gap-2"><button type="button" class="btn" data-close>Batal</button><button class="btn btn-primary">Simpan</button></div>
    </form>
</dialog>
