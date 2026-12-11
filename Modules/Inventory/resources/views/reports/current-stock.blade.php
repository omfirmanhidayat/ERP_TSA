<x-layouts.app title="Stok Saat Ini">
    <x-page-head title="Stok Saat Ini per Gudang & Lokasi" meta="Saldo stok aktual pada setiap gudang dan rak/bin penyimpanan." />

    <section class="panel">
        <div class="panel-head">
            <h2 class="panel-title">Daftar Saldo Stok ({{ $stocks->count() }})</h2>
            <form method="GET" class="flex flex-wrap gap-2">
                <input name="q" value="{{ $search }}" placeholder="Cari kode / nama…" class="input w-44">
                <select name="warehouse_id" class="input w-44" onchange="this.form.submit()">
                    <option value="">Semua gudang</option>
                    @foreach ($warehouses as $wh)
                        <option value="{{ $wh->id }}" @selected($warehouseId === $wh->id)>{{ $wh->name }}</option>
                    @endforeach
                </select>
                <button class="btn">Filter</button>
            </form>
        </div>
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>Gudang</th><th>Rak / Bin</th><th>Barang</th><th class="text-right">Qty</th><th>Satuan</th><th class="text-right">Avg Cost</th><th class="text-right">Nilai</th></tr></thead>
                <tbody>
                    @forelse ($stocks as $stock)
                        <tr>
                            <td class="font-medium">{{ $stock->warehouse?->name }}</td>
                            <td class="text-xs text-muted">{{ $stock->location?->label() ?? 'Umum' }}</td>
                            <td><span class="font-mono text-xs text-muted">{{ $stock->item?->code }}</span> {{ $stock->item?->name }}</td>
                            <td class="num text-right font-semibold">{{ number_format($stock->quantity, 3, ',', '.') }}</td>
                            <td><span class="pill">{{ $stock->item?->baseUom?->code }}</span></td>
                            <td class="num text-right">Rp {{ number_format($stock->avg_cost, 0, ',', '.') }}</td>
                            <td class="num text-right font-medium">Rp {{ number_format($stock->quantity * $stock->avg_cost, 0, ',', '.') }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="text-center text-muted">Belum ada data stok.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
</x-layouts.app>
