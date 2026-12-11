<x-layouts.app title="Kartu Stok">
    <x-page-head title="Kartu Stok" meta="Jejak kronologis seluruh mutasi masuk dan keluar per barang beserta saldo berjalan." />

    <section class="panel">
        <form method="GET" data-filter class="flex flex-wrap items-center gap-2 border-b border-line-2 px-4 py-3">
            <select name="item_id" aria-label="Barang" class="input input-sm w-56">
                @foreach ($items as $item)
                    <option value="{{ $item->id }}" @selected($card['item']?->id === $item->id)>{{ $item->code }} — {{ $item->name }}</option>
                @endforeach
            </select>
            <select name="warehouse_id" aria-label="Gudang" class="input input-sm w-40">
                <option value="">Semua gudang</option>
                @foreach ($warehouses as $wh)
                    <option value="{{ $wh->id }}" @selected($warehouseId === $wh->id)>{{ $wh->name }}</option>
                @endforeach
            </select>
            <input type="date" name="from" aria-label="Dari tanggal" value="{{ $from }}" class="input input-sm w-36">
            <input type="date" name="to" aria-label="Sampai tanggal" value="{{ $to }}" class="input input-sm w-36">
            <button class="btn" type="submit">Tampilkan</button>
            <span class="num text-[13px] text-muted sm:ml-auto">Awal {{ number_format($card['opening_balance'], 2, ',', '.') }} · Akhir <b class="text-ink">{{ number_format($card['closing_balance'], 2, ',', '.') }} {{ $card['item']?->baseUom?->code }}</b></span>
        </form>
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>Dokumen</th><th>Jenis</th><th>Gudang</th><th>Referensi</th><th class="text-right">Masuk</th><th class="text-right">Keluar</th><th class="text-right">Saldo</th></tr></thead>
                <tbody>
                    @forelse ($card['movements'] as $mov)
                        <tr>
                            <td class="whitespace-nowrap"><b class="num font-mono text-xs">{{ $mov->document_number }}</b><span class="num block text-xs text-muted">{{ $mov->movement_date->format('d/m/Y') }}</span></td>
                            <td><span class="pill">{{ \App\Models\InventoryMovement::TYPES[$mov->transaction_type] ?? $mov->transaction_type }}</span></td>
                            <td class="text-xs whitespace-nowrap">{{ $mov->warehouse?->name }}</td>
                            <td class="text-xs text-muted">{{ collect([$mov->project?->name, $mov->employee?->full_name, $mov->supplier?->name, $mov->notes])->filter()->implode(' · ') ?: '–' }}</td>
                            <td class="num text-right text-ok whitespace-nowrap">{{ $mov->direction === 'in' ? '+'.number_format($mov->base_qty, 3, ',', '.') : '–' }}</td>
                            <td class="num text-right text-danger whitespace-nowrap">{{ $mov->direction === 'out' ? '-'.number_format($mov->base_qty, 3, ',', '.') : '–' }}</td>
                            <td class="num text-right font-semibold whitespace-nowrap">{{ number_format($mov->running_balance, 3, ',', '.') }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="py-12! text-center text-muted">Belum ada transaksi pada rentang ini.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
</x-layouts.app>
