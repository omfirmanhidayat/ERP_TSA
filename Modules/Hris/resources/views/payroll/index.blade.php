@php
    $rp = fn ($value) => 'Rp '.number_format((float) $value, 0, ',', '.');
    $canManage = auth()->user()->can('hris.settings.manage');
@endphp
<x-layouts.app title="Periode gaji">
    <x-page-head title="Periode gaji">
        @if ($canManage)<button type="button" class="btn btn-primary" data-open="period"><x-icon name="plus" class="size-4" />Buat periode</button>@endif
    </x-page-head>
    <div class="panel">
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>Bulan</th><th>Status</th><th class="text-right">Karyawan</th><th class="text-right">Gaji kotor</th><th class="text-right">Dibayarkan</th><th class="text-right">BPJS perusahaan</th><th>Tanggal bayar</th></tr></thead>
                <tbody>
                    @forelse ($periods as $period)
                        <tr data-row>
                            <td class="whitespace-nowrap"><a data-main class="font-bold" href="{{ route('hris.payroll.show', $period) }}">{{ $period->title() }}</a></td>
                            <td><x-payroll-status :status="$period->status" /></td>
                            <td class="num text-right">{{ $period->items_count ?: '–' }}</td>
                            <td class="num text-right whitespace-nowrap">{{ $period->items_count ? $rp($period->items_sum_gross_amount) : '–' }}</td>
                            <td class="num text-right whitespace-nowrap">{{ $period->items_count ? $rp($period->items_sum_net_amount) : '–' }}</td>
                            <td class="num text-right whitespace-nowrap">{{ $period->items_count ? $rp($period->items_sum_employer_contributions) : '–' }}</td>
                            <td class="num whitespace-nowrap">{{ $period->payment_date?->translatedFormat('j M Y') ?? '–' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="py-12! text-center text-muted">Belum ada periode gaji. Urutan kerjanya ada di <a class="link" href="{{ route('hris.guide', ['p' => 'payroll']) }}">alur proses penggajian</a>.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
    @if ($canManage)
        <dialog id="period" class="box" aria-label="Buat periode gaji" @if ($errors->hasAny(['month', 'payment_date'])) data-autoopen @endif>
            <form method="POST" action="{{ route('hris.payroll.store') }}" class="p-4">
                @csrf
                <h2 class="text-base font-bold">Buat periode gaji</h2>
                <div class="mt-4 grid gap-4 sm:grid-cols-2">
                    <x-field name="month" label="Bulan" hint="Dari tanggal 1 sampai akhir bulan."><x-input name="month" type="month" :value="$nextMonth->format('Y-m')" required /></x-field>
                    <x-field name="payment_date" label="Rencana tanggal bayar" optional><x-input name="payment_date" type="date" /></x-field>
                </div>
                <div class="mt-4 flex justify-end gap-2"><button type="button" class="btn" data-close>Batal</button><button class="btn btn-primary">Buat periode</button></div>
            </form>
        </dialog>
    @endif
</x-layouts.app>
