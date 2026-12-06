@php
    use App\Http\Controllers\CashAdvanceController;
    $filters = ['q', 'unit', 'position', 'status'];
    $rupiah = fn ($amount) => 'Rp '.number_format((float) $amount, 0, ',', '.');
@endphp
<x-layouts.app title="Laporan kasbon dan payroll">
    <x-page-head :title="'Kasbon dan payroll '.$month->translatedFormat('F Y')" meta="Kasbon yang diajukan bulan ini beserta sisa angsurannya, dan gaji periode yang berakhir di bulan ini, termasuk potongan kasbon dari gaji.">
        <x-month-nav :month="$month" route="report.cash-payroll" />
        <a href="{{ route('report.cash-payroll.export', [...request()->only($filters), 'month' => $month->format('Y-m')]) }}" class="btn"><x-icon name="download" class="size-4" />Unduh Excel</a>
    </x-page-head>

    <div class="mb-3 grid grid-cols-2 gap-3 lg:grid-cols-4">
        <x-stat label="Kasbon disetujui" icon="wallet" :value="$stats['advances'] / 1000000" prefix="Rp" suffix="jt" :order="0">{{ $stats['advance_count'] }} kasbon · {{ $stats['pending'] }} menunggu</x-stat>
        <x-stat label="Kasbon dipotong gaji" icon="receipt" :value="$stats['deducted'] / 1000000" prefix="Rp" suffix="jt" :order="1">dari gaji bulan ini</x-stat>
        <x-stat label="Sisa kasbon" icon="scale" :value="$stats['outstanding'] / 1000000" prefix="Rp" suffix="jt" :order="2" :alert="$stats['outstanding'] > 0">angsuran yang belum dipotong, semua bulan</x-stat>
        <x-stat label="Gaji bersih" icon="bank" :value="$stats['net'] / 1000000" prefix="Rp" suffix="jt" :order="3">{{ $stats['people'] }} karyawan · kotor {{ $rupiah($stats['gross']) }}</x-stat>
    </div>

    <form method="GET" data-filter class="panel mb-3 flex flex-wrap items-center gap-2 px-4 py-3">
        <input type="hidden" name="month" value="{{ $month->format('Y-m') }}">
        @include('report::_employee-filters')
        <select name="status" aria-label="Status kasbon" class="input input-sm w-auto">
            <option value="">Semua status kasbon</option>
            @foreach (CashAdvanceController::STATUSES as $key => $label)<option value="{{ $key }}" @selected(request('status') === $key)>{{ $label }}</option>@endforeach
        </select>
        @if (request()->hasAny($filters))<a href="{{ route('report.cash-payroll', ['month' => $month->format('Y-m')]) }}" class="text-[13px] font-semibold text-fiber hover:underline">Hapus saringan</a>@endif
    </form>

    <section class="panel mb-3">
        <div class="panel-head"><h2 class="panel-title">Kasbon</h2><a class="text-[13px] font-semibold text-fiber hover:underline" href="{{ route('hris.cash-advances.index', ['month' => $month->format('Y-m')]) }}">Buka halaman kasbon</a></div>
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>Kasbon</th><th>Karyawan</th><th class="text-right">Jumlah</th><th class="text-right">Dicairkan</th><th class="text-right">Angsuran</th><th class="text-right">Sudah dipotong</th><th class="text-right">Sisa</th><th>Status</th></tr></thead>
                <tbody>
                    @forelse ($advances as $row)
                        <tr>
                            <td class="whitespace-nowrap"><b class="num">{{ $row->request_number }}</b><span class="block text-xs text-muted">{{ Carbon\CarbonImmutable::parse($row->created_at)->translatedFormat('j M Y') }}</span></td>
                            <td class="min-w-44"><b class="font-semibold">{{ $row->full_name }}</b><span class="block text-xs text-muted">{{ $row->position_name ?? $row->job_title ?? 'Tanpa jabatan' }}</span></td>
                            <td class="num text-right whitespace-nowrap">{{ $rupiah($row->amount) }}</td>
                            <td class="num text-right whitespace-nowrap">{{ $rupiah($row->disbursed_amount > 0 ? $row->disbursed_amount : $row->amount) }}</td>
                            <td class="num text-right">{{ $row->repayment_installments }}×</td>
                            <td class="num text-right whitespace-nowrap">{{ $rupiah($row->repaid) }}</td>
                            <td @class(['num text-right whitespace-nowrap', 'font-semibold text-amber-ink' => $row->left > 0])>{{ $rupiah($row->left) }}</td>
                            <td><x-request-status :status="$row->status" /></td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="py-10! text-center text-muted">Belum ada kasbon yang diajukan di bulan ini.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    <section class="panel">
        <div class="panel-head">
            <h2 class="panel-title">Payroll</h2>
            <span class="flex flex-wrap items-center gap-x-3 text-[13px] text-muted">
                @forelse ($periods as $period)
                    <a class="hover:underline" href="{{ route('hris.payroll.show', $period) }}">{{ $period->period_code }}</a><x-payroll-status :status="$period->status" />
                @empty
                    Belum ada periode gaji yang berakhir di bulan ini.
                @endforelse
            </span>
        </div>
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>Karyawan</th><th class="text-right">Gaji kotor</th><th class="text-right">Potongan</th><th class="text-right">PPh 21</th><th class="text-right">Potongan kasbon</th><th class="text-right">Gaji bersih</th><th><span class="sr-only">Slip</span></th></tr></thead>
                <tbody>
                    @forelse ($items as $item)
                        <tr>
                            <td class="min-w-44"><b class="font-semibold">{{ $item->employee->full_name }}</b><span class="block text-xs text-muted">{{ $item->employee->position?->name ?? $item->employee->job_title ?? 'Tanpa jabatan' }} · {{ $item->employee->unit?->name ?? 'Tanpa unit' }}</span></td>
                            <td class="num text-right whitespace-nowrap">{{ $rupiah($item->gross_amount) }}</td>
                            <td class="num text-right whitespace-nowrap">{{ $rupiah($item->employee_deductions) }}</td>
                            <td class="num text-right whitespace-nowrap">{{ $rupiah($item->income_tax) }}</td>
                            <td class="num text-right whitespace-nowrap">{{ $item->cash_advance > 0 ? $rupiah($item->cash_advance) : '–' }}</td>
                            <td class="num text-right font-semibold whitespace-nowrap">{{ $rupiah($item->net_amount) }}</td>
                            <td class="text-right"><a class="link" href="{{ route('hris.payroll.payslip', $item) }}">Slip</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="py-10! text-center text-muted">Belum ada gaji yang dihitung untuk bulan ini.</td></tr>
                    @endforelse
                </tbody>
                @if ($items->isNotEmpty())
                    <tfoot><tr class="font-bold"><td>Total</td><td class="num text-right">{{ $rupiah($stats['gross']) }}</td><td class="num text-right">{{ $rupiah($items->sum('employee_deductions')) }}</td><td class="num text-right">{{ $rupiah($stats['tax']) }}</td><td class="num text-right">{{ $rupiah($stats['deducted']) }}</td><td class="num text-right">{{ $rupiah($stats['net']) }}</td><td></td></tr></tfoot>
                @endif
            </table>
        </div>
    </section>
</x-layouts.app>
