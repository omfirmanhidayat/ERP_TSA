<x-layouts.app title="Laporan Mutasi">
    <x-page-head title="Laporan Mutasi Persediaan" meta="Rekapitulasi saldo awal, total barang masuk, total barang keluar, dan saldo akhir per item dalam periode terpilih." />

    <section class="panel">
        <form method="GET" data-filter class="flex flex-wrap items-center gap-2 border-b border-line-2 px-4 py-3">
            <select name="warehouse_id" aria-label="Gudang" class="input input-sm w-44">
                <option value="">Semua gudang</option>
                @foreach ($warehouses as $wh)
                    <option value="{{ $wh->id }}" @selected($warehouseId === $wh->id)>{{ $wh->name }}</option>
                @endforeach
            </select>
            <input type="date" name="from" aria-label="Dari tanggal" value="{{ $from }}" class="input input-sm w-36">
            <input type="date" name="to" aria-label="Sampai tanggal" value="{{ $to }}" class="input input-sm w-36">
            <button class="btn" type="submit">Terapkan</button>
            <span class="num text-[13px] text-muted sm:ml-auto">{{ $rows->count() }} item</span>
        </form>
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>Barang</th><th>Satuan</th><th class="text-right">Saldo Awal</th><th class="text-right">Masuk</th><th class="text-right">Keluar</th><th class="text-right">Saldo Akhir</th><th class="text-right">Estimasi Nilai</th></tr></thead>
                <tbody>
                    @forelse ($rows as $row)
                        <tr>
                            <td class="min-w-48"><b>{{ $row['item']->name }}</b><span class="num block font-mono text-xs text-muted">{{ $row['item']->code }}</span></td>
                            <td><span class="pill">{{ $row['item']->baseUom?->code }}</span></td>
                            <td class="num text-right">{{ number_format($row['opening_qty'], 2, ',', '.') }}</td>
                            <td class="num text-right text-ok">+{{ number_format($row['in_qty'], 2, ',', '.') }}</td>
                            <td class="num text-right text-danger">-{{ number_format($row['out_qty'], 2, ',', '.') }}</td>
                            <td class="num text-right font-semibold">{{ number_format($row['closing_qty'], 2, ',', '.') }}</td>
                            <td class="num text-right whitespace-nowrap">{{ \App\Services\AmountVisibility::rupiah($row['est_value']) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="py-12! text-center text-muted">Tidak ada mutasi stok pada periode ini.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
</x-layouts.app>
