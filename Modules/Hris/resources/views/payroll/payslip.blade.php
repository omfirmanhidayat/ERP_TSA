@php
    use App\Models\Employee;
    $num = fn ($value) => number_format((float) $value, 0, ',', '.');
    $rp = fn ($value) => 'Rp '.$num($value);
    $dec = fn ($value) => str_replace('.', ',', (string) (float) $value);
    $snapshot = $item->calculation_snapshot;
    $tax = $snapshot['tax'];
    $days = $snapshot['days'];
    $groups = $item->lines->groupBy('component_type');
    $describe = fn ($line) => match (true) {
        isset($line->calculation_detail['per']) => ($line->calculation_detail['per'] === 'day'
            ? $rp($line->calculation_detail['rate']).' × '.$line->calculation_detail['days'].' hari'
            : ($line->calculation_detail['days'] < $line->calculation_detail['full_days'] ? $rp($line->calculation_detail['rate']).' × '.$line->calculation_detail['days'].'/'.$line->calculation_detail['full_days'].' hari' : null)),
        isset($line->calculation_detail['hours']) => $dec($line->calculation_detail['hours']).' jam, setara '.$dec($line->calculation_detail['multiplier']).' × '.$rp($line->calculation_detail['hourly_wage']),
        isset($line->calculation_detail['basis']) => $dec($line->calculation_detail['rate']).'% dari '.$rp($line->calculation_detail['basis']),
        $line->code === 'PPH21' && ($snapshot['tax_bearer'] ?? 'employee') === 'shared' => '50% dari PPh 21 '.$rp($tax['total'] ?? 0).', 50% ditanggung perusahaan',
        $line->code === 'PPH21' && $tax['method'] === 'ter' => 'TER '.$tax['category'].' '.$dec($tax['rate']).'% dari '.$rp($tax['gross']),
        $line->code === 'PPH21' && $tax['method'] === 'article_17' => 'Tarif Pasal 17 dari '.$rp($tax['gross']),
        $line->code === 'PPH21' => 'Perhitungan setahun, lihat rincian',
        default => null,
    };
    $back = $isOwner && ! auth()->user()->can('hris.payroll.view') ? [route('hris.me.payslips'), 'Slip gaji saya'] : [route('hris.payroll.show', $item->period), 'Gaji '.$item->period->title()];
@endphp
<x-layouts.app :title="'Slip gaji '.$item->period->title()">
    <div class="no-print mx-auto mb-4 flex max-w-3xl items-center justify-between gap-3">
        <a href="{{ $back[0] }}" class="inline-flex items-center gap-1 text-[13px] font-medium text-muted hover:text-ink"><x-icon name="left" class="size-4" />{{ $back[1] }}</a>
        <button type="button" class="btn" onclick="print()"><x-icon name="printer" class="size-4" />Cetak</button>
    </div>
    <article class="panel mx-auto max-w-3xl">
        <header class="flex flex-wrap items-start justify-between gap-4 border-b-2 border-navy p-5 sm:px-8">
            <div class="flex items-center gap-4"><x-brand-logo :height="40" /><div><p class="font-bold">{{ $brand->company() }}</p>@if ($brand->contactLine())<p class="text-xs text-muted">{{ $brand->contactLine() }}</p>@endif<h1 class="text-[13px] text-muted">Slip gaji {{ $item->period->title() }}</h1></div></div>
            <x-payroll-status :status="$item->period->status" class="text-[13px]" />
        </header>
        <dl class="grid gap-x-8 gap-y-2 border-b border-line-2 p-5 text-[13px] sm:grid-cols-2 sm:px-8">
            @foreach ([
                'Nama' => $item->employee->full_name, 'Jabatan' => $snapshot['job_title'] ?? '–', 'NIP' => $item->employee->employee_number, 'Unit' => $snapshot['unit'] ?? '–',
                'Status pajak' => $snapshot['tax_status'].', '.mb_strtolower(Employee::TYPES[$snapshot['employment_type']] ?? ''), 'Rekening' => $snapshot['bank'] ?: '–',
            ] as $label => $value)
                <div class="flex gap-3"><dt class="w-24 shrink-0 text-muted">{{ $label }}</dt><dd class="min-w-0 font-medium">{{ $value }}</dd></div>
            @endforeach
        </dl>
        <p class="num border-b border-line-2 bg-mist px-5 py-2.5 text-[13px] sm:px-8">
            Dibayar <b>{{ $snapshot['paid_days'] }} dari {{ $snapshot['full_days'] }} hari</b>:
            {{ collect(['hadir' => $days['attendance_days'], 'libur nasional' => $days['holiday_days'], 'cuti' => $days['leave_days'], 'izin' => $days['permit_days'], 'tidak dibayar' => $days['unpaid_days']])->filter()->map(fn ($count, $label) => $count.' '.$label)->join(', ') }}
        </p>
        <div class="grid sm:grid-cols-2">
            @foreach (['earning' => ['Penghasilan', $item->gross_amount], 'deduction' => ['Potongan', $item->employee_deductions]] as $type => [$heading, $total])
                <section class="flex flex-col p-5 text-[13px] sm:px-8 {{ $type === 'deduction' ? 'border-t border-line-2 sm:border-t-0 sm:border-l' : '' }}">
                    <h2 class="panel-title mb-2">{{ $heading }}</h2>
                    <dl class="num flex-1">
                        @forelse ($groups[$type] ?? [] as $line)
                            <div class="flex justify-between gap-4 py-1.5"><dt class="min-w-0">{{ $line->label }}@if ($note = $describe($line))<span class="block text-xs text-muted">{{ $note }}</span>@endif</dt><dd class="whitespace-nowrap {{ $line->amount < 0 ? 'text-ok' : '' }}">{{ $line->amount < 0 ? '+'.$num(-$line->amount) : $num($line->amount) }}</dd></div>
                        @empty
                            <p class="py-1.5 text-muted">Tidak ada.</p>
                        @endforelse
                    </dl>
                    <p class="num mt-2 flex justify-between border-t border-line pt-3 font-bold"><span>Jumlah</span><span>{{ $num($total) }}</span></p>
                </section>
            @endforeach
        </div>
        <p class="num flex items-baseline justify-between gap-4 border-t border-line-2 bg-fiber-soft px-5 py-4 sm:px-8"><span class="font-semibold">Dibayarkan</span><b class="text-xl">{{ $rp($item->net_amount) }}</b></p>

        @if ($tax['method'] === 'yearly')
            <section class="border-t border-line-2 p-5 text-[13px] sm:px-8">
                <h2 class="panel-title mb-2">Pajak setahun</h2>
                <dl class="num max-w-md">
                    @foreach ([
                        ['Penghasilan kotor '.$tax['months'].' bulan', $tax['gross']], ['Biaya jabatan', -$tax['job_expense']], ['Iuran JHT dan JP karyawan', -$tax['pension']],
                        ['PTKP '.$snapshot['tax_status'], -$tax['ptkp']], ['Penghasilan kena pajak', $tax['taxable']], ['PPh 21 setahun', $tax['tax']], ['Sudah dipotong', -$tax['withheld']],
                    ] as [$label, $value])
                        <div class="flex justify-between py-1 {{ in_array($label, ['Penghasilan kena pajak', 'PPh 21 setahun'], true) ? 'border-t border-line-2 font-semibold' : '' }}"><dt>{{ $label }}</dt><dd>{{ $value < 0 ? '−'.$num(-$value) : $num($value) }}</dd></div>
                    @endforeach
                    @if ($item->employer_income_tax != 0)
                        <div class="flex justify-between border-t border-line py-1.5 font-semibold"><dt>{{ $item->income_tax + $item->employer_income_tax < 0 ? 'Lebih potong bulan ini' : 'Kurang bayar bulan ini' }}</dt><dd>{{ $num(abs($item->income_tax + $item->employer_income_tax)) }}</dd></div>
                        <div class="flex justify-between py-1"><dt>Ditanggung perusahaan</dt><dd>{{ $item->employer_income_tax < 0 ? '−'.$num(-$item->employer_income_tax) : $num($item->employer_income_tax) }}</dd></div>
                    @endif
                    <div class="flex justify-between border-t border-line py-1.5 font-bold"><dt>{{ $item->income_tax < 0 ? 'Dikembalikan bulan ini' : 'Dipotong bulan ini' }}</dt><dd>{{ $num(abs($item->income_tax)) }}</dd></div>
                </dl>
            </section>
        @endif
        @if ($groups->has('employer'))
            <section class="border-t border-line-2 p-5 text-[13px] sm:px-8">
                <h2 class="panel-title">Dibayar perusahaan untuk Anda</h2>
                <p class="mb-2 text-muted">Tidak mengurangi gaji. Iuran kesehatan, JKK, dan JKM ikut dihitung sebagai penghasilan kena pajak.@if ($item->employer_income_tax != 0) PPh 21 yang ditanggung perusahaan tetap disetor atas nama Anda.@endif</p>
                <dl class="num grid gap-x-12 sm:grid-cols-2">@foreach ($groups['employer'] as $line)<div class="flex justify-between gap-4 py-1"><dt class="text-muted">{{ $line->label }}</dt><dd>{{ $num($line->amount) }}</dd></div>@endforeach</dl>
            </section>
        @endif
        @if (! $isOwner && $item->notes())
            <ul class="no-print border-t border-line-2 px-5 py-4 text-[13px] text-amber-ink sm:px-8">@foreach ($item->notes() as $note)<li>{{ $note }}</li>@endforeach
                @if ($snapshot['missing_months'])<li><a class="link" href="{{ route('hris.employees.show', ['employee' => $item->employee_id, 'tab' => 'salary']) }}">Isi saldo awal pajak</a></li>@endif
            </ul>
        @endif
    </article>
</x-layouts.app>
