@php
    use Illuminate\Support\Carbon;
    $rupiah = fn ($value) => 'Rp '.number_format((float) $value, 0, ',', '.');
    $date = fn ($value, $format = 'j F Y') => $value ? Carbon::parse($value)->translatedFormat($format) : '–';
    $approvers = collect($trail)->where('state', 'approved');
    $backToList = auth()->user()->can('hris.cash_advance.view');
@endphp
<x-layouts.app :title="'Kasbon '.$row->request_number">
    <div class="no-print mx-auto mb-4 flex max-w-3xl items-center justify-between gap-3">
        <a href="{{ $backToList ? route('hris.cash-advances.index', ['month' => Carbon::parse($row->created_at)->format('Y-m')]) : route('hris.me') }}" class="inline-flex items-center gap-1 text-[13px] font-medium text-muted hover:text-ink"><x-icon name="left" class="size-4" />{{ $backToList ? 'Kasbon' : 'Kembali' }}</a>
        <button type="button" class="btn btn-primary" onclick="print()"><x-icon name="printer" class="size-4" />Cetak</button>
    </div>
    <article class="panel print-sheet mx-auto max-w-3xl text-[13px]">
        <div class="flex flex-wrap items-start justify-between gap-4 border-b-2 border-navy p-5 sm:px-8">
            <div class="flex items-center gap-4"><x-brand-logo :height="40" /><div><p class="font-bold">{{ $brand->company() }}</p>@if ($brand->contactLine())<p class="text-xs text-muted">{{ $brand->contactLine() }}</p>@endif<h1 class="text-muted">Bukti pengajuan dan persetujuan kasbon</h1></div></div>
            <div class="text-right"><p class="num font-bold">{{ $row->request_number }}</p><p class="text-muted">Diajukan {{ $date($row->created_at, 'j F Y, H:i') }}</p></div>
        </div>

        <dl class="grid gap-x-8 gap-y-2 border-b border-line-2 p-5 sm:grid-cols-2 sm:px-8">
            @foreach ([
                'Nama' => $employee->full_name, 'NIP' => $employee->employee_number, 'Jabatan' => $employee->job_title ?? '–', 'Unit' => $employee->unit?->name ?? '–',
                'Rekening' => trim($employee->bank_name.' '.$employee->bank_account_number) ?: '–', 'Atas nama' => $employee->bank_account_name ?: '–',
            ] as $label => $value)
                <div class="flex gap-3"><dt class="w-24 shrink-0 text-muted">{{ $label }}</dt><dd class="min-w-0 font-medium">{{ $value }}</dd></div>
            @endforeach
        </dl>

        <section class="grid border-b border-line-2 sm:grid-cols-2">
            <div class="p-5 sm:px-8">
                <h2 class="panel-title mb-2">Rincian kasbon</h2>
                <dl class="num">
                    @foreach ($facts as $fact)
                        <div class="flex justify-between gap-4 py-1 {{ $fact['label'] === 'Diterima' ? 'border-t border-line-2 font-bold' : '' }}"><dt class="{{ $fact['label'] === 'Diterima' ? '' : 'text-muted' }}">{{ $fact['label'] }}</dt><dd class="text-right">{{ $fact['value'] }}</dd></div>
                    @endforeach
                    @if ($row->limit_amount !== null)<div class="flex justify-between gap-4 py-1"><dt class="text-muted">Plafon saat pengajuan</dt><dd>{{ $rupiah($row->limit_amount) }}</dd></div>@endif
                </dl>
                <p class="mt-3"><span class="text-muted">Keperluan:</span> {{ $row->reason }}</p>
            </div>
            <div class="border-t border-line-2 p-5 sm:border-t-0 sm:border-l sm:px-8">
                <h2 class="panel-title mb-2">Potongan gaji</h2>
                <table class="num w-full">
                    <thead><tr class="text-left text-xs text-muted"><th class="py-1 font-medium">Ke-</th><th class="py-1 font-medium">Periode</th><th class="py-1 text-right font-medium">Jumlah</th><th class="py-1 text-right font-medium">Status</th></tr></thead>
                    <tbody>
                        @foreach ($repayments as $repayment)
                            <tr class="border-t border-line-2"><td class="py-1">{{ $loop->iteration }}</td><td class="py-1">{{ $repayment->period_code ? Carbon::createFromFormat('!Y-m', $repayment->period_code)->translatedFormat('F Y') : 'Gaji berikutnya' }}</td><td class="py-1 text-right">{{ $rupiah($repayment->amount) }}</td><td class="py-1 text-right {{ $repayment->status === 'paid' ? 'text-ok' : 'text-muted' }}">{{ $repayment->status === 'paid' ? 'Terpotong' : 'Rencana' }}</td></tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>

        <section class="border-b border-line-2 p-5 sm:px-8">
            <h2 class="panel-title mb-2">Syarat dan ketentuan yang disetujui</h2>
            <p class="leading-relaxed whitespace-pre-line text-muted">{{ $row->terms_snapshot ?: 'Pengajuan ini dibuat sebelum syarat dan ketentuan diberlakukan.' }}</p>
            @if ($row->terms_accepted_at)<p class="mt-2">Disetujui karyawan pada {{ $date($row->terms_accepted_at, 'j F Y, H:i') }}.</p>@endif
        </section>

        <section class="flex flex-wrap justify-around gap-6 p-5 text-center sm:px-8 [&>div]:w-40">
            <div>
                <p class="text-muted">Karyawan</p>
                <div class="my-2 flex h-20 items-center justify-center">@if ($signature)<img src="{{ $signature }}" alt="Tanda tangan {{ $employee->full_name }}" class="max-h-20 max-w-full">@else<span class="text-xs text-muted">Belum ada tanda tangan</span>@endif</div>
                <p class="border-t border-line pt-1 font-semibold">{{ $employee->full_name }}</p>
            </div>
            @forelse ($approvers as $layer)
                <div>
                    <p class="text-muted">{{ $layer['label'] === 'Otomatis' ? 'Disetujui' : $layer['label'] }}</p>
                    <div class="my-2 flex h-20 flex-col items-center justify-center text-xs text-ok"><x-icon name="check" class="size-5" />Disetujui {{ $layer['at'] }}</div>
                    <p class="border-t border-line pt-1 font-semibold">{{ $layer['who'] }}</p>
                </div>
            @empty
                <div><p class="text-muted">Penyetuju</p><div class="my-2 h-20"></div><p class="border-t border-line pt-1">&nbsp;</p></div>
            @endforelse
        </section>
        <p class="border-t border-line-2 px-5 py-2.5 text-xs text-muted sm:px-8">Dicetak {{ now()->translatedFormat('j F Y, H:i') }} oleh {{ auth()->user()->name }}. Persetujuan dicatat di {{ $brand->appName() }}.</p>
    </article>
</x-layouts.app>
