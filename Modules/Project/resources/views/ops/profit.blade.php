@php
    $rupiah = fn ($value) => $value === null ? '—' : ($value < 0 ? '−' : '').'Rp'.number_format(abs((int) $value), 0, ',', '.');
    $latest = $rows->last();
    $revenue = $rows->sum('revenue');
    $cost = $rows->sum('cost');
@endphp
<section class="mb-3 grid grid-cols-2 gap-3 lg:grid-cols-4" aria-label="Profitabilitas kontrak">
    <x-stat label="Pendapatan 6 bulan" icon="receipt" prefix="Rp" :value="$revenue" :order="0">Dari tagihan yang tidak dibatalkan</x-stat>
    <x-stat label="Biaya 6 bulan" icon="wallet" prefix="Rp" :value="$cost" :order="1">Fee teknisi, material, dana operasional</x-stat>
    <x-stat label="Margin" icon="trend-down" suffix="%" :value="$revenue ? round(100 * ($revenue - $cost) / $revenue, 1) : 0" :order="2" :alert="$revenue - $cost < 0">{{ $rupiah($revenue - $cost) }}</x-stat>
    <x-stat label="Biaya per order" icon="scale" prefix="Rp" :value="$latest->cost_per_order ?? 0" :order="3">{{ $latest->per_thousand !== null ? $latest->per_thousand.' tiket per 1.000 pelanggan' : 'Bulan berjalan' }}</x-stat>
</section>
<section class="panel">
    <div class="panel-head"><div><h2 class="panel-title">Pendapatan vs biaya per bulan</h2><p class="text-xs text-muted">Fee dihitung dari skema Bonus WO HRIS, material dari pengeluaran Inventory ke project (dikurangi retur), operasional dari dana lapangan yang disetujui.</p></div></div>
    <div class="table-wrap"><table class="table">
        <thead><tr><th>Bulan</th><th class="text-right">Pendapatan</th><th class="text-right">Fee teknisi</th><th class="text-right">Material</th><th class="text-right">Operasional</th><th class="text-right">Margin</th><th class="text-right">Order</th><th class="text-right">Biaya/order</th>@if ($model === 'flat_active' || $rows->whereNotNull('customers')->isNotEmpty())<th class="text-right">Per 1.000 pelanggan</th>@endif</tr></thead>
        <tbody>
            @foreach ($rows as $row)
                <tr>
                    <td>{{ $row->month->translatedFormat('M Y') }}</td>
                    <td class="num text-right">{{ $rupiah($row->revenue) }}</td>
                    <td class="num text-right">{{ $rupiah($row->fees) }}</td>
                    <td class="num text-right">{{ $rupiah($row->material) }}</td>
                    <td class="num text-right">{{ $rupiah($row->operational) }}</td>
                    <td @class(['num text-right font-semibold', 'text-danger' => $row->margin < 0, 'text-ok' => $row->margin > 0])>{{ $rupiah($row->margin) }}</td>
                    <td class="num text-right">{{ $row->orders }}</td>
                    <td class="num text-right">{{ $rupiah($row->cost_per_order) }}</td>
                    @if ($model === 'flat_active' || $rows->whereNotNull('customers')->isNotEmpty())<td class="num text-right">{{ $row->per_thousand ?? '—' }}</td>@endif
                </tr>
            @endforeach
        </tbody>
    </table></div>
</section>
