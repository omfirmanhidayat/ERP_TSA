<x-layouts.app title="Nilai Persediaan (FIFO / Average)">
    <x-page-head title="Laporan Nilai Persediaan (FIFO / Weighted Average)" meta="Perbandingan nilai persediaan berdasarkan metode FIFO per batch masuk dan rata-rata tertimbang (Average)." />

    <div class="grid gap-3 sm:grid-cols-3">
        <x-stat label="Metode Aktif" icon="sliders" :value="$report['method'] === 'fifo' ? 1 : 2" :order="0">Sedang dipakai: <strong>{{ strtoupper($report['method']) }}</strong></x-stat>
        <x-stat label="Total Valuasi FIFO" icon="bank" prefix="Rp" :value="$report['total_fifo']" :order="1">Berdasarkan sisa layer masuk tertua</x-stat>
        <x-stat label="Total Valuasi Average" icon="scale" prefix="Rp" :value="$report['total_average']" :order="2">Berdasarkan biaya rata-rata tertimbang</x-stat>
    </div>

    <section class="panel mt-3">
        <div class="panel-head">
            <h2 class="panel-title">Rincian Valuasi per Item</h2>
            <form method="GET" class="flex gap-2">
                <select name="warehouse_id" class="input w-44" onchange="this.form.submit()">
                    <option value="">Semua gudang</option>
                    @foreach ($warehouses as $wh)
                        <option value="{{ $wh->id }}" @selected($warehouseId === $wh->id)>{{ $wh->name }}</option>
                    @endforeach
                </select>
            </form>
        </div>
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>Kode</th><th>Barang</th><th class="text-right">Stok</th><th class="text-right">Batch FIFO</th><th class="text-right">Nilai FIFO</th><th class="text-right">Nilai Average</th><th class="text-right">Selisih</th></tr></thead>
                <tbody>
                    @forelse ($report['rows'] as $row)
                        <tr>
                            <td class="font-mono text-xs">{{ $row['item']->code }}</td>
                            <td>{{ $row['item']->name }}</td>
                            <td class="num text-right">{{ number_format($row['qty'], 2, ',', '.') }} {{ $row['item']->baseUom?->code }}</td>
                            <td class="num text-right">{{ $row['batches'] }}</td>
                            <td class="num text-right font-semibold">Rp {{ number_format($row['fifo_value'], 0, ',', '.') }}</td>
                            <td class="num text-right font-semibold">Rp {{ number_format($row['average_value'], 0, ',', '.') }}</td>
                            <td class="num text-right text-muted">Rp {{ number_format($row['variance'], 0, ',', '.') }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="text-center text-muted">Belum ada saldo persediaan untuk dinilai.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
</x-layouts.app>
