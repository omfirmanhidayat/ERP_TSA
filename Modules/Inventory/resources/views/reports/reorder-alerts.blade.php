<x-layouts.app title="Stok Minimum / Reorder Alert">
    <x-page-head title="Stok Minimum / Reorder Alert" meta="Daftar barang yang saldonya sudah mencapai atau di bawah batas minimum untuk segera dilakukan pembelian ulang." />

    <section class="panel">
        <div class="panel-head"><h2 class="panel-title">Daftar Barang Perlu Reorder ({{ $alerts->count() }})</h2></div>
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>Kode</th><th>Nama Barang</th><th>Kategori</th><th>Supplier Utama</th><th class="text-right">Stok Saat Ini</th><th class="text-right">Minimum</th><th class="text-right">Kekurangan</th></tr></thead>
                <tbody>
                    @forelse ($alerts as $row)
                        <tr>
                            <td class="font-mono text-xs">{{ $row['item']->code }}</td>
                            <td class="font-medium">{{ $row['item']->name }}</td>
                            <td class="text-xs text-muted">{{ $row['item']->category?->name ?? '—' }}</td>
                            <td class="text-xs">{{ $row['item']->defaultSupplier?->name ?? '—' }}</td>
                            <td class="num text-right font-semibold text-danger">{{ number_format($row['current_qty'], 2, ',', '.') }} {{ $row['item']->baseUom?->code }}</td>
                            <td class="num text-right">{{ number_format($row['min_stock'], 2, ',', '.') }}</td>
                            <td class="num text-right font-semibold">{{ number_format($row['shortfall'], 2, ',', '.') }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="text-center text-muted">Semua barang memiliki stok aman di atas batas minimum.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
</x-layouts.app>
