@php $canManage = \App\Services\InventoryAccess::can(auth()->user(), 'inventory.transactions.manage'); @endphp
<x-layouts.app title="Stock Opname">
    <x-page-head title="Stock Opname" meta="Buat lembar hitung fisik stok gudang untuk dibandingkan dengan saldo sistem dan diposting otomatis.">
        @if ($canManage)
            <button type="button" class="btn btn-primary" data-open="inv-opname"><x-icon name="plus" class="size-4" />Buat lembar opname</button>
        @endif
    </x-page-head>

    <section class="panel">
        <div class="panel-head">
            <h2 class="panel-title">Daftar Stock Opname</h2>
            <span class="num text-[13px] text-muted">{{ $opnames->total() }} dokumen</span>
        </div>
        <div class="table-wrap">
            <table class="table">
                <thead>
                    <tr>
                        <th>Dokumen</th>
                        <th>Gudang</th>
                        <th class="text-right">Jumlah Baris</th>
                        <th>Status</th>
                        <th><span class="sr-only">Tindakan</span></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($opnames as $opn)
                        <tr data-row>
                            <td class="whitespace-nowrap">
                                <a data-main href="{{ route('inventory.transactions.opname.show', $opn) }}" class="link num font-mono text-xs font-semibold">{{ $opn->document_number }}</a>
                                <span class="num block text-xs text-muted">{{ $opn->opname_date->format('d/m/Y') }}</span>
                            </td>
                            <td><b>{{ $opn->warehouse?->name }}</b>@if ($opn->notes)<span class="block text-xs text-muted">{{ $opn->notes }}</span>@endif</td>
                            <td class="num text-right">{{ $opn->items_count }}</td>
                            <td><span @class(['pill', 'bg-ok-soft text-ok' => $opn->status === 'posted', 'bg-amber-soft text-amber-ink' => $opn->status === 'draft'])>{{ \App\Models\InventoryOpname::STATUSES[$opn->status] ?? $opn->status }}</span></td>
                            <td class="text-right whitespace-nowrap"><a href="{{ route('inventory.transactions.opname.show', $opn) }}" class="btn">{{ $opn->status === 'draft' ? 'Isi hitungan' : 'Lihat hasil' }}</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="py-12! text-center text-muted">Belum ada stock opname.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($opnames->hasPages())<div class="border-t border-line-2 px-4 py-3">{{ $opnames->links() }}</div>@endif
    </section>

    @if ($canManage)
        <dialog id="inv-opname" class="box max-w-md" aria-label="Buat Lembar Stock Opname" @if ($errors->any()) data-autoopen @endif>
            <form method="POST" action="{{ route('inventory.transactions.opname.store') }}" class="p-5">
                @csrf
                <h2 class="text-base font-bold">Buat lembar stock opname</h2>
                <div class="mt-4 grid gap-3">
                    <x-field name="opname_date" label="Tanggal opname"><input id="opname_date" name="opname_date" type="date" class="input" value="{{ old('opname_date', today()->toDateString()) }}" required></x-field>
                    <x-field name="warehouse_id" label="Gudang yang dihitung">
                        <select id="warehouse_id" name="warehouse_id" class="input" required>
                            @foreach ($warehouses as $wh)
                                <option value="{{ $wh->id }}" @selected(old('warehouse_id') == $wh->id)>{{ $wh->code }} — {{ $wh->name }}</option>
                            @endforeach
                        </select>
                    </x-field>
                    <x-field name="notes" label="Catatan opname" optional><input id="notes" name="notes" class="input" value="{{ old('notes') }}" placeholder="Opname akhir bulan"></x-field>
                </div>
                <div class="mt-4 flex justify-end gap-2"><button type="button" class="btn" data-close>Batal</button><button class="btn btn-primary">Buat draf hitungan</button></div>
            </form>
        </dialog>
    @endif
</x-layouts.app>
