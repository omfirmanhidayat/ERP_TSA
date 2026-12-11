@php $canManage = \App\Services\InventoryAccess::can(auth()->user(), 'inventory.master.manage'); @endphp
<x-layouts.app title="Satuan (UoM) & Konversi">
    <x-page-head title="Satuan (UoM) & Konversi" meta="Atur unit barang (PCS, BOX, ROLL, MTR) beserta rasio konversinya ke satuan dasar saat transaksi." />

    <div class="grid gap-3 lg:grid-cols-2">
        <div class="grid content-start gap-3">
            @if ($canManage)
                <form method="POST" action="{{ route('inventory.master.uoms.store') }}" class="panel">
                    @csrf
                    <div class="panel-head"><h2 class="panel-title">Tambah Satuan (UoM)</h2></div>
                    <div class="grid gap-3 p-5 sm:grid-cols-2">
                        <x-field name="code" label="Kode Satuan"><input id="code" name="code" class="input font-mono uppercase" placeholder="DRUM" required></x-field>
                        <x-field name="name" label="Nama Satuan"><input id="name" name="name" class="input" placeholder="Drum 2000m" required></x-field>
                    </div>
                    <div class="flex justify-end border-t border-line-2 px-5 py-3"><button class="btn btn-primary"><x-icon name="plus" class="size-4" />Tambah Satuan</button></div>
                </form>
            @endif

            <section class="panel">
                <div class="panel-head"><h2 class="panel-title">Daftar Satuan ({{ $uoms->count() }})</h2></div>
                <div class="table-wrap">
                    <table class="table">
                        <thead><tr><th>Kode</th><th>Nama</th></tr></thead>
                        <tbody>
                            @foreach ($uoms as $uom)
                                <tr><td class="font-mono text-xs font-semibold">{{ $uom->code }}</td><td>{{ $uom->name }}</td></tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </section>
        </div>

        <div class="grid content-start gap-3">
            @if ($canManage)
                <form method="POST" action="{{ route('inventory.master.uom-conversions.store') }}" class="panel">
                    @csrf
                    <div class="panel-head"><h2 class="panel-title">Tambah Aturan Konversi</h2></div>
                    <div class="grid gap-3 p-5">
                        <x-field name="item_id" label="Khusus Item (opsional)" optional hint="Kosongkan agar berlaku umum untuk semua item dengan pasangan satuan ini.">
                            <select id="item_id" name="item_id" class="input">
                                <option value="">Berlaku umum (semua item)</option>
                                @foreach ($items as $item)
                                    <option value="{{ $item->id }}">{{ $item->code }} — {{ $item->name }}</option>
                                @endforeach
                            </select>
                        </x-field>
                        <div class="grid gap-3 sm:grid-cols-3">
                            <x-field name="from_uom_id" label="Dari Satuan">
                                <select id="from_uom_id" name="from_uom_id" class="input" required>
                                    @foreach ($uoms as $uom)
                                        <option value="{{ $uom->id }}">{{ $uom->code }}</option>
                                    @endforeach
                                </select>
                            </x-field>
                            <x-field name="to_uom_id" label="Ke Satuan Dasar">
                                <select id="to_uom_id" name="to_uom_id" class="input" required>
                                    @foreach ($uoms as $uom)
                                        <option value="{{ $uom->id }}">{{ $uom->code }}</option>
                                    @endforeach
                                </select>
                            </x-field>
                            <x-field name="factor" label="Faktor Kali (1 Dari = X Ke)">
                                <input id="factor" name="factor" type="number" step="0.000001" min="0.000001" class="input num" placeholder="100" required>
                            </x-field>
                        </div>
                    </div>
                    <div class="flex justify-end border-t border-line-2 px-5 py-3"><button class="btn btn-primary"><x-icon name="plus" class="size-4" />Simpan Konversi</button></div>
                </form>
            @endif

            <section class="panel">
                <div class="panel-head"><h2 class="panel-title">Daftar Konversi Satuan</h2></div>
                <div class="table-wrap">
                    <table class="table">
                        <thead><tr><th>Cakupan Item</th><th>Aturan</th></tr></thead>
                        <tbody>
                            @forelse ($conversions as $conv)
                                <tr>
                                    <td>{{ $conv->item ? $conv->item->code.' — '.$conv->item->name : 'Umum (semua item)' }}</td>
                                    <td class="num font-medium">1 {{ $conv->fromUom?->code }} = {{ rtrim(rtrim(number_format($conv->factor, 4, ',', '.'), '0'), ',') }} {{ $conv->toUom?->code }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="2" class="text-center text-muted">Belum ada konversi satuan khusus.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </section>
        </div>
    </div>
</x-layouts.app>
