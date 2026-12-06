@php($rp = fn ($value) => 'Rp '.number_format((float) $value, 0, ',', '.'))
<x-layouts.app title="Slip gaji saya">
    <x-page-head title="Slip gaji saya" />
    <div class="panel max-w-3xl">
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>Bulan</th><th>Dibayar</th><th class="text-right">Gaji kotor</th><th class="text-right">Potongan</th><th class="text-right">Diterima</th></tr></thead>
                <tbody>
                    @forelse ($items as $item)
                        <tr data-row><td class="whitespace-nowrap"><a data-main class="font-bold" href="{{ route('hris.payroll.payslip', $item) }}">{{ $item->period->title() }}</a></td><td class="num whitespace-nowrap text-muted">{{ $item->period->payment_date?->translatedFormat('j M Y') }}</td><td class="num text-right whitespace-nowrap">{{ $rp($item->gross_amount) }}</td><td class="num text-right whitespace-nowrap">{{ $rp($item->employee_deductions) }}</td><td class="num text-right font-bold whitespace-nowrap">{{ $rp($item->net_amount) }}</td></tr>
                    @empty
                        <tr><td colspan="5" class="py-12! text-center text-muted">Belum ada slip. Slip muncul di sini setelah gaji dibayar.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</x-layouts.app>
