@php
    $canManage = \App\Services\InventoryAccess::can(auth()->user(), 'inventory.master.manage');
    $openConv = $errors->any() && (old('from_uom_id') !== null || old('factor') !== null);
    $openUom = $errors->any() && ! $openConv;
@endphp
<x-layouts.app title="Satuan (UoM) & Konversi">
    <x-page-head title="Satuan (UoM) &amp; Konversi" meta="Atur unit barang (PCS, BOX, ROLL, MTR) beserta rasio konversinya ke satuan dasar saat transaksi.">
        @if ($canManage)
            <button type="button" class="btn" data-open="inv-conv"><x-icon name="sliders" class="size-4" />Tambah konversi</button>
            <button type="button" class="btn btn-primary" data-open="inv-uom"><x-icon name="plus" class="size-4" />Tambah satuan</button>
        @endif
    </x-page-head>

    <div class="grid gap-3 lg:grid-cols-2">
        <section class="panel">
            <div class="panel-head">
                <h2 class="panel-title">Daftar Satuan (UoM)</h2>
                <span class="num text-[13px] text-muted">{{ $uoms->count() }} satuan</span>
            </div>
            <div class="table-wrap">
                <table class="table">
                    <thead><tr><th>Kode</th><th>Nama Satuan</th></tr></thead>
                    <tbody>
                        @forelse ($uoms as $uom)
                            <tr><td class="font-mono text-xs font-semibold whitespace-nowrap">{{ $uom->code }}</td><td>{{ $uom->name }}</td></tr>
                        @empty
                            <tr><td colspan="2" class="py-10! text-center text-muted">Belum ada satuan.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>

        <section class="panel">
            <div class="panel-head">
                <h2 class="panel-title">Aturan Konversi Satuan</h2>
                <span class="num text-[13px] text-muted">{{ $conversions->count() }} aturan</span>
            </div>
            <div class="table-wrap">
                <table class="table">
                    <thead><tr><th>Cakupan Item</th><th>Aturan Konversi</th></tr></thead>
                    <tbody>
                        @forelse ($conversions as $conv)
                            <tr>
                                <td>{{ $conv->item ? $conv->item->code.' — '.$conv->item->name : 'Umum (semua item)' }}</td>
                                <td class="num font-medium whitespace-nowrap">1 {{ $conv->fromUom?->code }} = {{ rtrim(rtrim(number_format($conv->factor, 4, ',', '.'), '0'), ',') }} {{ $conv->toUom?->code }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="2" class="py-10! text-center text-muted">Belum ada konversi satuan khusus.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>
    </div>

    @if ($canManage)
        <dialog id="inv-uom" class="box max-w-md" aria-label="Tambah Satuan" @if ($openUom) data-autoopen @endif>
            <form method="POST" action="{{ route('inventory.master.uoms.store') }}" class="p-5">
                @csrf
                <h2 class="text-base font-bold">Tambah satuan (UoM)</h2>
                <div class="mt-4 grid gap-3 sm:grid-cols-2">
                    <x-field name="code" label="Kode satuan"><input id="code" name="code" class="input font-mono uppercase" value="{{ old('code') }}" placeholder="DRUM" required></x-field>
                    <x-field name="name" label="Nama satuan"><input id="name" name="name" class="input" value="{{ old('name') }}" placeholder="Drum 2000m" required></x-field>
                </div>
                <div class="mt-4 flex justify-end gap-2"><button type="button" class="btn" data-close>Batal</button><button class="btn btn-primary">Simpan satuan</button></div>
            </form>
        </dialog>

        <dialog id="inv-conv" class="box max-w-lg" aria-label="Tambah Konversi" @if ($openConv) data-autoopen @endif>
            <form method="POST" action="{{ route('inventory.master.uom-conversions.store') }}" class="p-5">
                @csrf
                <h2 class="text-base font-bold">Tambah aturan konversi</h2>
                <div class="mt-4 grid gap-3">
                    <x-field name="item_id" label="Khusus Item (opsional)" optional hint="Kosongkan agar berlaku umum untuk semua item dengan pasangan satuan ini.">
                        <select id="item_id" name="item_id" class="input">
                            <option value="">Berlaku umum (semua item)</option>
                            @foreach ($items as $item)
                                <option value="{{ $item->id }}" @selected(old('item_id') == $item->id)>{{ $item->code }} — {{ $item->name }}</option>
                            @endforeach
                        </select>
                    </x-field>
                    <div class="grid gap-3 sm:grid-cols-3">
                        <x-field name="from_uom_id" label="Dari satuan">
                            <select id="from_uom_id" name="from_uom_id" class="input" required>
                                @foreach ($uoms as $uom)
                                    <option value="{{ $uom->id }}" @selected(old('from_uom_id') == $uom->id)>{{ $uom->code }}</option>
                                @endforeach
                            </select>
                        </x-field>
                        <x-field name="to_uom_id" label="Ke satuan dasar">
                            <select id="to_uom_id" name="to_uom_id" class="input" required>
                                @foreach ($uoms as $uom)
                                    <option value="{{ $uom->id }}" @selected(old('to_uom_id') == $uom->id)>{{ $uom->code }}</option>
                                @endforeach
                            </select>
                        </x-field>
                        <x-field name="factor" label="Faktor kali">
                            <input id="factor" name="factor" type="number" step="0.000001" min="0.000001" class="input num" value="{{ old('factor') }}" placeholder="100" required>
                        </x-field>
                    </div>
                </div>
                <div class="mt-4 flex justify-end gap-2"><button type="button" class="btn" data-close>Batal</button><button class="btn btn-primary">Simpan konversi</button></div>
            </form>
        </dialog>
    @endif
</x-layouts.app>
