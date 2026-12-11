<x-layouts.app title="Laporan Mutasi">
    <x-page-head title="Laporan Mutasi Persediaan" meta="Rekapitulasi saldo awal, total barang masuk, total barang keluar, dan saldo akhir per item dalam periode terpilih." />

    <section class="panel">
        <div class="panel-head">
            <h2 class="panel-title">Mutasi Periode {{ $from }} s.d. {{ $to }}</h2>
            <form method="GET" class="flex flex-wrap gap-2">
                <select name="warehouse_id" class="input w-44">
                    <option value="">Semua gudang</option>
                    @foreach ($warehouses as $wh)
                        <option value="{{ $wh->id }}" @selected($warehouseId === $wh->id)>{{ $wh->name }}</option>
                    @endforeach
                </select>
                <input type="date" name="from" value="{{ $from }}" class="input w-36">
                <input type="date" name="to" value="{{ $to }}" class="input w-36">
                <button class="btn btn-primary">Terapkan</button>
            </form>
        </div>
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>Kode</th><th>Barang</th><th>Satuan</th><th class="text-right">Saldo Awal</th><th class="text-right">Masuk</th><th class="text-right">Keluar</th><th class="text-right">Saldo Akhir</th><th class="text-right">Estimasi Nilai</th></tr></thead>
                <tbody>
                    @forelse ($rows as $row)
                        <tr>
                            <td class="font-mono text-xs">{{ $row['item']->code }}</td>
                            <td>{{ $row['item']->name }}</td>
                            <td><span class="pill">{{ $row['item']->baseUom?->code }}</span></td>
                            <td class="num text-right">{{ number_format($row['opening_qty'], 2, ',', '.') }}</td>
                            <td class="num text-right text-ok">+{{ number_format($row['in_qty'], 2, ',', '.') }}</td>
                            <td class="num text-right text-danger">-{{ number_format($row['out_qty'], 2, ',', '.') }}</td>
                            <td class="num text-right font-semibold">{{ number_format($row['closing_qty'], 2, ',', '.') }}</td>
                            <td class="num text-right">Rp {{ number_format($row['est_value'], 0, ',', '.') }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="text-center text-muted">Tidak ada mutasi stok pada periode ini.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
</x-layouts.app>
