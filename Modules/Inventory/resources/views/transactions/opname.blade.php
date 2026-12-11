@php $canManage = \App\Services\InventoryAccess::can(auth()->user(), 'inventory.transactions.manage'); @endphp
<x-layouts.app title="Stock Opname">
    <x-page-head title="Stock Opname" meta="Buat lembar hitung fisik stok gudang untuk dibandingkan dengan saldo sistem dan diposting otomatis." />

    <div class="grid gap-3 lg:grid-cols-[minmax(0,1fr)_minmax(0,1.5fr)]">
        @if ($canManage)
            <form method="POST" action="{{ route('inventory.transactions.opname.store') }}" class="panel h-fit">
                @csrf
                <div class="panel-head"><h2 class="panel-title">Buat Lembar Stock Opname</h2></div>
                <div class="grid gap-3 p-5">
                    <x-field name="opname_date" label="Tanggal Opname"><input id="opname_date" name="opname_date" type="date" class="input" value="{{ today()->toDateString() }}" required></x-field>
                    <x-field name="warehouse_id" label="Gudang yang Dihitung">
                        <select id="warehouse_id" name="warehouse_id" class="input" required>
                            @foreach ($warehouses as $wh)
                                <option value="{{ $wh->id }}">{{ $wh->code }} — {{ $wh->name }}</option>
                            @endforeach
                        </select>
                    </x-field>
                    <x-field name="notes" label="Catatan Opname" optional><input id="notes" name="notes" class="input" placeholder="Opname akhir bulan"></x-field>
                </div>
                <div class="flex justify-end border-t border-line-2 px-5 py-3"><button class="btn btn-primary"><x-icon name="plus" class="size-4" />Buat Draf Hitungan</button></div>
            </form>
        @endif

        <section class="panel">
            <div class="panel-head"><h2 class="panel-title">Daftar Stock Opname</h2></div>
            <div class="table-wrap">
                <table class="table">
                    <thead><tr><th>Dokumen</th><th>Tanggal</th><th>Gudang</th><th class="text-right">Item</th><th>Status</th><th></th></tr></thead>
                    <tbody>
                        @forelse ($opnames as $opn)
                            <tr>
                                <td class="font-mono text-xs font-semibold">{{ $opn->document_number }}</td>
                                <td>{{ $opn->opname_date->format('d/m/Y') }}</td>
                                <td>{{ $opn->warehouse?->name }}</td>
                                <td class="num text-right">{{ $opn->items_count }}</td>
                                <td><span @class(['pill', 'bg-ok-soft text-ok' => $opn->status === 'posted', 'bg-amber-soft text-amber-ink' => $opn->status === 'draft'])>{{ \App\Models\InventoryOpname::STATUSES[$opn->status] ?? $opn->status }}</span></td>
                                <td class="text-right"><a href="{{ route('inventory.transactions.opname.show', $opn) }}" class="btn text-xs">{{ $opn->status === 'draft' ? 'Isi Hitungan' : 'Lihat Hasil' }}</a></td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="text-center text-muted">Belum ada stock opname.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if ($opnames->hasPages())<div class="border-t border-line-2 px-4 py-3">{{ $opnames->links() }}</div>@endif
        </section>
    </div>
</x-layouts.app>
