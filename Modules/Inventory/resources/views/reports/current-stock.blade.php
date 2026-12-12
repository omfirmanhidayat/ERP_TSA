<x-layouts.app title="Stok Saat Ini">
    <x-page-head title="Stok Saat Ini" meta="Saldo stok aktual pada setiap gudang dan rak/bin penyimpanan." />

    <section class="panel">
        <form method="GET" data-filter class="flex flex-wrap items-center gap-2 border-b border-line-2 px-4 py-3">
            <x-input name="q" type="search" :value="$search" placeholder="Cari kode / nama…" aria-label="Cari stok" class="input-sm w-48 sm:w-56" />
            <select name="warehouse_id" aria-label="Gudang" class="input input-sm w-auto">
                <option value="">Semua gudang</option>
                @foreach ($warehouses as $wh)
                    <option value="{{ $wh->id }}" @selected($warehouseId === $wh->id)>{{ $wh->name }}</option>
                @endforeach
            </select>
            <button class="btn" type="submit">Cari</button>
            <span class="num text-[13px] text-muted sm:ml-auto">{{ $stocks->count() }} baris stok</span>
        </form>
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>Gudang &amp; Rak</th><th>Barang</th><th class="text-right">Qty</th><th>Satuan</th><th class="text-right">Avg Cost</th><th class="text-right">Nilai</th></tr></thead>
                <tbody>
                    @forelse ($stocks as $stock)
                        <tr>
                            <td class="whitespace-nowrap"><b>{{ $stock->warehouse?->name }}</b><span class="block text-xs text-muted">{{ $stock->location?->label() ?? 'Umum' }}</span></td>
                            <td class="min-w-48"><b>{{ $stock->item?->name }}</b><span class="num block font-mono text-xs text-muted">{{ $stock->item?->code }}</span></td>
                            <td class="num text-right font-semibold">{{ number_format($stock->quantity, 3, ',', '.') }}</td>
                            <td><span class="pill">{{ $stock->item?->baseUom?->code }}</span></td>
                            <td class="num text-right whitespace-nowrap">{{ \App\Services\AmountVisibility::rupiah($stock->avg_cost) }}</td>
                            <td class="num text-right font-medium whitespace-nowrap">{{ \App\Services\AmountVisibility::rupiah($stock->quantity * $stock->avg_cost) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="py-12! text-center text-muted">Belum ada data stok.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
</x-layouts.app>
