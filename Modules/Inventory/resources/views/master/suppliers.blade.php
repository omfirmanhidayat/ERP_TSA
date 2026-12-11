@php $canManage = \App\Services\InventoryAccess::can(auth()->user(), 'inventory.master.manage'); @endphp
<x-layouts.app title="Supplier">
    <x-page-head title="Master Supplier" meta="Data pemasok barang untuk Purchase Order, Barang Masuk (GRN), dan retur supplier." />

    <div class="grid gap-3 lg:grid-cols-[minmax(0,1fr)_minmax(0,1.5fr)]">
        @if ($canManage)
            <form method="POST" action="{{ route('inventory.master.suppliers.store') }}" class="panel h-fit">
                @csrf
                <div class="panel-head"><h2 class="panel-title">Tambah Supplier</h2></div>
                <div class="grid gap-3 p-5">
                    <div class="grid gap-3 sm:grid-cols-2">
                        <x-field name="code" label="Kode Supplier"><input id="code" name="code" class="input font-mono uppercase" placeholder="SUP-001" required></x-field>
                        <x-field name="payment_terms" label="Termin Bayar" optional><input id="payment_terms" name="payment_terms" class="input" placeholder="NET 30 / Cash"></x-field>
                    </div>
                    <x-field name="name" label="Nama Supplier"><input id="name" name="name" class="input" placeholder="PT Mitra Kabel Nusantara" required></x-field>
                    <div class="grid gap-3 sm:grid-cols-2">
                        <x-field name="contact_name" label="Kontak Person" optional><input id="contact_name" name="contact_name" class="input"></x-field>
                        <x-field name="phone" label="Telepon" optional><input id="phone" name="phone" class="input"></x-field>
                    </div>
                    <div class="grid gap-3 sm:grid-cols-2">
                        <x-field name="email" label="Email" optional><input id="email" name="email" type="email" class="input"></x-field>
                        <x-field name="npwp" label="NPWP" optional><input id="npwp" name="npwp" class="input"></x-field>
                    </div>
                    <x-field name="address" label="Alamat" optional><textarea id="address" name="address" rows="2" class="input"></textarea></x-field>
                </div>
                <div class="flex justify-end border-t border-line-2 px-5 py-3"><button class="btn btn-primary"><x-icon name="plus" class="size-4" />Simpan Supplier</button></div>
            </form>
        @endif

        <section class="panel">
            <div class="panel-head"><h2 class="panel-title">Daftar Supplier ({{ $suppliers->count() }})</h2></div>
            <div class="table-wrap">
                <table class="table">
                    <thead><tr><th>Kode</th><th>Supplier</th><th>Kontak</th><th>Termin</th><th>Status</th></tr></thead>
                    <tbody>
                        @forelse ($suppliers as $sup)
                            <tr>
                                <td class="font-mono text-xs">{{ $sup->code }}</td>
                                <td><p class="font-medium">{{ $sup->name }}</p><p class="text-xs text-muted">{{ $sup->address ?: '—' }}</p></td>
                                <td class="text-xs">{{ collect([$sup->contact_name, $sup->phone, $sup->email])->filter()->implode(' · ') ?: '—' }}</td>
                                <td>{{ $sup->payment_terms ?: '—' }}</td>
                                <td><span @class(['pill', 'bg-ok-soft text-ok' => $sup->is_active])>{{ $sup->is_active ? 'Aktif' : 'Nonaktif' }}</span></td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="text-center text-muted">Belum ada data supplier.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>
    </div>
</x-layouts.app>
