@php $canManage = \App\Services\InventoryAccess::can(auth()->user(), 'inventory.master.manage'); @endphp
<x-layouts.app title="Gudang, Rak & Bin">
    <x-page-head title="Gudang & Lokasi Rak/Bin" meta="Kelola gudang penyimpanan beserta sub-lokasi rak dan bin untuk pelacakan posisi barang." />

    @if ($canManage)
        <div class="grid gap-3 lg:grid-cols-2">
            <form method="POST" action="{{ route('inventory.master.warehouses.store') }}" class="panel">
                @csrf
                <div class="panel-head"><h2 class="panel-title">Tambah Gudang</h2></div>
                <div class="grid gap-3 p-5">
                    <div class="grid gap-3 sm:grid-cols-2">
                        <x-field name="code" label="Kode Gudang"><input id="wh_code" name="code" class="input font-mono uppercase" placeholder="WH-PUSAT" required></x-field>
                        <x-field name="name" label="Nama Gudang"><input id="wh_name" name="name" class="input" placeholder="Gudang Utama Jakarta" required></x-field>
                    </div>
                    <x-field name="pic_employee_id" label="PIC Gudang" optional>
                        <select id="pic_employee_id" name="pic_employee_id" class="input">
                            <option value="">Pilih PIC karyawan</option>
                            @foreach ($employees as $emp)
                                <option value="{{ $emp->id }}">{{ $emp->full_name }}</option>
                            @endforeach
                        </select>
                    </x-field>
                    <x-field name="address" label="Alamat Gudang" optional><input id="address" name="address" class="input"></x-field>
                </div>
                <div class="flex justify-end border-t border-line-2 px-5 py-3"><button class="btn btn-primary"><x-icon name="plus" class="size-4" />Simpan Gudang</button></div>
            </form>

            <form method="POST" action="{{ route('inventory.master.locations.store') }}" class="panel">
                @csrf
                <div class="panel-head"><h2 class="panel-title">Tambah Rak / Bin</h2></div>
                <div class="grid gap-3 p-5">
                    <x-field name="warehouse_id" label="Gudang">
                        <select id="loc_wh" name="warehouse_id" class="input" required>
                            @foreach ($warehouses as $wh)
                                <option value="{{ $wh->id }}">{{ $wh->code }} — {{ $wh->name }}</option>
                            @endforeach
                        </select>
                    </x-field>
                    <div class="grid gap-3 sm:grid-cols-2">
                        <x-field name="code" label="Kode Lokasi"><input id="loc_code" name="code" class="input font-mono uppercase" placeholder="R1-B2" required></x-field>
                        <x-field name="name" label="Nama Lokasi"><input id="loc_name" name="name" class="input" placeholder="Rak 1 Bin 2" required></x-field>
                    </div>
                    <div class="grid gap-3 sm:grid-cols-2">
                        <x-field name="rack" label="Rak" optional><input id="rack" name="rack" class="input" placeholder="R-01"></x-field>
                        <x-field name="bin" label="Bin" optional><input id="bin" name="bin" class="input" placeholder="B-02"></x-field>
                    </div>
                </div>
                <div class="flex justify-end border-t border-line-2 px-5 py-3"><button class="btn btn-primary"><x-icon name="plus" class="size-4" />Tambah Lokasi</button></div>
            </form>
        </div>
    @endif

    <section class="panel mt-3">
        <div class="panel-head"><h2 class="panel-title">Daftar Gudang & Rak/Bin</h2></div>
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>Kode</th><th>Gudang</th><th>PIC</th><th>Daftar Lokasi (Rak / Bin)</th></tr></thead>
                <tbody>
                    @forelse ($warehouses as $wh)
                        <tr>
                            <td class="font-mono text-xs font-semibold">{{ $wh->code }}</td>
                            <td><p class="font-medium">{{ $wh->name }}</p><p class="text-xs text-muted">{{ $wh->address ?: '—' }}</p></td>
                            <td>{{ $wh->pic?->full_name ?? '—' }}</td>
                            <td>
                                @if ($wh->locations->isNotEmpty())
                                    <div class="flex flex-wrap gap-1.5">
                                        @foreach ($wh->locations as $loc)
                                            <span class="pill">{{ $loc->label() }}</span>
                                        @endforeach
                                    </div>
                                @else
                                    <span class="text-xs text-muted">Belum ada rak/bin spesifik</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="text-center text-muted">Belum ada gudang terdaftar.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
</x-layouts.app>
