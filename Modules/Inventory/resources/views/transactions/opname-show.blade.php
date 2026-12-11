@php $canManage = \App\Services\InventoryAccess::can(auth()->user(), 'inventory.transactions.manage'); @endphp
<x-layouts.app title="Detail Stock Opname">
    <x-page-head :title="$opname->document_number" :meta="'Gudang: '.$opname->warehouse?->name.' · Tanggal '.$opname->opname_date->format('d/m/Y').' · Status: '.(\App\Models\InventoryOpname::STATUSES[$opname->status] ?? $opname->status)">
        <a href="{{ route('inventory.transactions.opname') }}" class="btn">Kembali</a>
    </x-page-head>

    <form method="POST" action="{{ route('inventory.transactions.opname.post', $opname) }}" class="panel">
        @csrf
        <div class="panel-head"><h2 class="panel-title">Perbandingan Fisik vs Sistem ({{ $opname->items->count() }} baris)</h2></div>
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>Kode</th><th>Barang</th><th>Rak / Bin</th><th class="text-right">Stok Sistem</th><th class="text-right">Hitung Fisik</th><th class="text-right">Selisih</th><th>Catatan</th></tr></thead>
                <tbody>
                    @foreach ($opname->items as $line)
                        <tr>
                            <td class="font-mono text-xs">{{ $line->item?->code }}</td>
                            <td>{{ $line->item?->name }} <span class="text-xs text-muted">({{ $line->item?->baseUom?->code }})</span></td>
                            <td class="text-xs text-muted">{{ $line->location?->label() ?? 'Umum' }}</td>
                            <td class="num text-right">{{ number_format($line->system_qty, 3, ',', '.') }}</td>
                            <td class="text-right">
                                @if ($opname->status === 'draft' && $canManage)
                                    <input type="number" step="0.001" min="0" name="counts[{{ $line->id }}][physical_qty]" class="input num w-28 text-right" value="{{ $line->physical_qty }}" required>
                                @else
                                    <span class="num font-semibold">{{ number_format($line->physical_qty, 3, ',', '.') }}</span>
                                @endif
                            </td>
                            <td @class(['num text-right font-semibold', 'text-ok' => $line->difference_qty > 0, 'text-danger' => $line->difference_qty < 0])>{{ $line->difference_qty > 0 ? '+' : '' }}{{ number_format($line->difference_qty, 3, ',', '.') }}</td>
                            <td>
                                @if ($opname->status === 'draft' && $canManage)
                                    <input name="counts[{{ $line->id }}][notes]" class="input text-xs" value="{{ $line->notes }}" placeholder="Catatan selisih">
                                @else
                                    <span class="text-xs text-muted">{{ $line->notes ?: '—' }}</span>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        @if ($opname->status === 'draft' && $canManage)
            <div class="flex justify-end border-t border-line-2 px-5 py-3"><button class="btn btn-primary" data-confirm="Posting Stock Opname ini? Selisih stok akan otomatis dicatat ke kartu stok."><x-icon name="check" class="size-4" />Posting Penyesuaian Opname</button></div>
        @endif
    </form>
</x-layouts.app>
