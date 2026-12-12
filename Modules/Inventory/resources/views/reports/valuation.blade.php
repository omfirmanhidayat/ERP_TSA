<x-layouts.app title="Nilai Persediaan (FIFO / Average)">
    <x-page-head title="Laporan Nilai Persediaan" meta="Perbandingan nilai persediaan berdasarkan metode FIFO per batch masuk dan rata-rata tertimbang (Weighted Average)." />

    <div class="grid gap-3 sm:grid-cols-3">
        <x-stat label="Metode Aktif" icon="sliders" :value="$report['method'] === 'fifo' ? 1 : 2" :order="0">Sedang dipakai: <strong>{{ strtoupper($report['method']) }}</strong></x-stat>
        <x-stat label="Total Valuasi FIFO" icon="bank" prefix="Rp" :value="$report['total_fifo']" :order="1">Berdasarkan sisa layer masuk tertua</x-stat>
        <x-stat label="Total Valuasi Average" icon="scale" prefix="Rp" :value="$report['total_average']" :order="2">Berdasarkan biaya rata-rata tertimbang</x-stat>
    </div>

    <section class="panel mt-3">
        <form method="GET" data-filter class="flex flex-wrap items-center gap-2 border-b border-line-2 px-4 py-3">
            <select name="warehouse_id" aria-label="Gudang" class="input input-sm w-44">
                <option value="">Semua gudang</option>
                @foreach ($warehouses as $wh)
                    <option value="{{ $wh->id }}" @selected($warehouseId === $wh->id)>{{ $wh->name }}</option>
                @endforeach
            </select>
            <span class="num text-[13px] text-muted sm:ml-auto">{{ $report['rows']->count() }} item</span>
        </form>
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>Barang</th><th class="text-right">Stok</th><th class="text-right">Batch FIFO</th><th class="text-right">Nilai FIFO</th><th class="text-right">Nilai Average</th><th class="text-right">Selisih</th></tr></thead>
                <tbody>
                    @forelse ($report['rows'] as $row)
                        <tr>
                            <td class="min-w-48"><b>{{ $row['item']->name }}</b><span class="num block font-mono text-xs text-muted">{{ $row['item']->code }}</span></td>
                            <td class="num text-right whitespace-nowrap">{{ number_format($row['qty'], 2, ',', '.') }} {{ $row['item']->baseUom?->code }}</td>
                            <td class="num text-right">{{ $row['batches'] }}</td>
                            <td class="num text-right font-semibold whitespace-nowrap">{{ \App\Services\AmountVisibility::rupiah($row['fifo_value']) }}</td>
                            <td class="num text-right font-semibold whitespace-nowrap">{{ \App\Services\AmountVisibility::rupiah($row['average_value']) }}</td>
                            <td class="num text-right text-muted whitespace-nowrap">{{ \App\Services\AmountVisibility::rupiah($row['variance']) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="py-12! text-center text-muted">Belum ada saldo persediaan untuk dinilai.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
</x-layouts.app>
