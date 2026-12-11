<x-layouts.app title="Aging / Slow Moving Stock">
    <x-page-head title="Aging & Slow Moving Stock" meta="Analisis umur batch persediaan berdasarkan tanggal masuk dan lama tidak bergerak keluar (slow moving)." />

    <section class="panel">
        <div class="panel-head">
            <h2 class="panel-title">Sebaran Umur Stok ({{ $rows->count() }} item)</h2>
            <form method="GET" class="flex flex-wrap gap-2">
                <select name="warehouse_id" class="input w-44">
                    <option value="">Semua gudang</option>
                    @foreach ($warehouses as $wh)
                        <option value="{{ $wh->id }}" @selected($warehouseId === $wh->id)>{{ $wh->name }}</option>
                    @endforeach
                </select>
                <input type="number" min="1" name="slow_days" value="{{ $slowDays }}" class="input num w-28" title="Batas hari slow moving">
                <button class="btn btn-primary">Terapkan</button>
            </form>
        </div>
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>Barang</th><th class="text-right">0–30 Hr</th><th class="text-right">31–60 Hr</th><th class="text-right">61–90 Hr</th><th class="text-right">&gt;90 Hr</th><th class="text-right">Idle (Hr)</th><th>Status</th></tr></thead>
                <tbody>
                    @forelse ($rows as $row)
                        <tr>
                            <td><span class="font-mono text-xs text-muted">{{ $row['item']->code }}</span> {{ $row['item']->name }} <span class="text-xs text-muted">({{ $row['item']->baseUom?->code }})</span></td>
                            <td class="num text-right">{{ number_format($row['buckets']['0_30'], 2, ',', '.') }}</td>
                            <td class="num text-right">{{ number_format($row['buckets']['31_60'], 2, ',', '.') }}</td>
                            <td class="num text-right">{{ number_format($row['buckets']['61_90'], 2, ',', '.') }}</td>
                            <td class="num text-right">{{ number_format($row['buckets']['over_90'], 2, ',', '.') }}</td>
                            <td class="num text-right">{{ $row['idle_days'] }}</td>
                            <td>
                                @if ($row['is_slow_moving'])
                                    <span class="pill bg-amber-soft text-amber-ink">Slow Moving</span>
                                @else
                                    <span class="pill bg-ok-soft text-ok">Aktif</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="text-center text-muted">Belum ada batch persediaan tersisa untuk analisis aging.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
</x-layouts.app>
