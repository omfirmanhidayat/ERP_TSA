<x-layouts.app title="Kartu Stok">
    <x-page-head title="Kartu Stok (Histori per Item)" meta="Jejak kronologis seluruh mutasi masuk dan keluar per barang beserta saldo berjalan." />

    <section class="panel">
        <div class="panel-head">
            <h2 class="panel-title">{{ $card['item'] ? $card['item']->code.' — '.$card['item']->name : 'Pilih Item' }}</h2>
            <form method="GET" class="flex flex-wrap gap-2">
                <select name="item_id" class="input w-56">
                    @foreach ($items as $item)
                        <option value="{{ $item->id }}" @selected($card['item']?->id === $item->id)>{{ $item->code }} — {{ $item->name }}</option>
                    @endforeach
                </select>
                <select name="warehouse_id" class="input w-40">
                    <option value="">Semua gudang</option>
                    @foreach ($warehouses as $wh)
                        <option value="{{ $wh->id }}" @selected($warehouseId === $wh->id)>{{ $wh->name }}</option>
                    @endforeach
                </select>
                <input type="date" name="from" value="{{ $from }}" class="input w-36">
                <input type="date" name="to" value="{{ $to }}" class="input w-36">
                <button class="btn btn-primary">Tampilkan</button>
            </form>
        </div>
        <div class="flex flex-wrap gap-6 border-b border-line-2 bg-mist px-5 py-3 text-sm">
            <span>Saldo Awal: <strong class="num">{{ number_format($card['opening_balance'], 3, ',', '.') }} {{ $card['item']?->baseUom?->code }}</strong></span>
            <span>Saldo Akhir: <strong class="num">{{ number_format($card['closing_balance'], 3, ',', '.') }} {{ $card['item']?->baseUom?->code }}</strong></span>
        </div>
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>Tanggal</th><th>Dokumen</th><th>Jenis</th><th>Gudang</th><th>Referensi</th><th class="text-right">Masuk</th><th class="text-right">Keluar</th><th class="text-right">Saldo</th></tr></thead>
                <tbody>
                    @forelse ($card['movements'] as $mov)
                        <tr>
                            <td class="whitespace-nowrap">{{ $mov->movement_date->format('d/m/Y') }}</td>
                            <td class="font-mono text-xs">{{ $mov->document_number }}</td>
                            <td><span class="pill">{{ \App\Models\InventoryMovement::TYPES[$mov->transaction_type] ?? $mov->transaction_type }}</span></td>
                            <td class="text-xs">{{ $mov->warehouse?->name }}</td>
                            <td class="text-xs text-muted">{{ collect([$mov->project?->name, $mov->employee?->full_name, $mov->supplier?->name, $mov->notes])->filter()->implode(' · ') ?: '—' }}</td>
                            <td class="num text-right text-ok">{{ $mov->direction === 'in' ? '+'.number_format($mov->base_qty, 3, ',', '.') : '—' }}</td>
                            <td class="num text-right text-danger">{{ $mov->direction === 'out' ? '-'.number_format($mov->base_qty, 3, ',', '.') : '—' }}</td>
                            <td class="num text-right font-semibold">{{ number_format($mov->running_balance, 3, ',', '.') }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="text-center text-muted">Belum ada transaksi pada rentang ini.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
</x-layouts.app>
