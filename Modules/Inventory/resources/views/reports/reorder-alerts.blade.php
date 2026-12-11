<x-layouts.app title="Stok Minimum / Reorder Alert">
    <x-page-head title="Stok Minimum / Reorder Alert" meta="Daftar barang yang saldonya sudah mencapai atau di bawah batas minimum untuk segera dilakukan pembelian ulang.">
        @if (\App\Services\InventoryAccess::can(auth()->user(), 'inventory.requests.create'))
            <a href="{{ route('inventory.requests.index', ['type' => 'pr']) }}" class="btn btn-primary"><x-icon name="plus" class="size-4" />Ajukan Purchase Request</a>
        @endif
    </x-page-head>

    <section class="panel">
        <div class="panel-head">
            <h2 class="panel-title">Daftar Barang Perlu Reorder</h2>
            <span class="num text-[13px] text-muted">{{ $alerts->count() }} barang</span>
        </div>
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>Barang</th><th>Kategori</th><th>Supplier Utama</th><th class="text-right">Stok Saat Ini</th><th class="text-right">Minimum</th><th class="text-right">Kekurangan</th></tr></thead>
                <tbody>
                    @forelse ($alerts as $row)
                        <tr>
                            <td class="min-w-48"><b>{{ $row['item']->name }}</b><span class="num block font-mono text-xs text-muted">{{ $row['item']->code }}</span></td>
                            <td class="text-xs text-muted">{{ $row['item']->category?->name ?? '–' }}</td>
                            <td class="text-xs">{{ $row['item']->defaultSupplier?->name ?? '–' }}</td>
                            <td class="num text-right font-semibold text-danger whitespace-nowrap">{{ number_format($row['current_qty'], 2, ',', '.') }} {{ $row['item']->baseUom?->code }}</td>
                            <td class="num text-right text-muted">{{ number_format($row['min_stock'], 2, ',', '.') }}</td>
                            <td class="num text-right font-semibold">{{ number_format($row['shortfall'], 2, ',', '.') }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="py-12! text-center text-muted">Semua barang memiliki stok aman di atas batas minimum.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
</x-layouts.app>
