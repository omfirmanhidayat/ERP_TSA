@php $canManage = \App\Services\InventoryAccess::can(auth()->user(), 'inventory.master.manage'); @endphp
<x-layouts.app title="Supplier">
    <x-page-head title="Master Supplier" meta="Data pemasok barang untuk Purchase Order, Barang Masuk (GRN), dan retur supplier.">
        @if ($canManage)
            <button type="button" class="btn btn-primary" data-open="inv-supplier"><x-icon name="plus" class="size-4" />Tambah supplier</button>
        @endif
    </x-page-head>

    <section class="panel">
        <div class="panel-head">
            <h2 class="panel-title">Daftar Supplier</h2>
            <span class="num text-[13px] text-muted">{{ $suppliers->count() }} supplier</span>
        </div>
        <div class="table-wrap">
            <table class="table">
                <thead>
                    <tr>
                        <th>Kode</th>
                        <th>Supplier</th>
                        <th>Kontak</th>
                        <th>Termin</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($suppliers as $sup)
                        <tr>
                            <td class="font-mono text-xs whitespace-nowrap">{{ $sup->code }}</td>
                            <td class="min-w-48"><b>{{ $sup->name }}</b><span class="block text-xs text-muted">{{ $sup->address ?: '–' }}</span></td>
                            <td class="text-xs">{{ collect([$sup->contact_name, $sup->phone, $sup->email])->filter()->implode(' · ') ?: '–' }}</td>
                            <td class="whitespace-nowrap">{{ $sup->payment_terms ?: '–' }}</td>
                            <td><span @class(['pill', 'bg-ok-soft text-ok' => $sup->is_active])>{{ $sup->is_active ? 'Aktif' : 'Nonaktif' }}</span></td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="py-12! text-center text-muted">Belum ada data supplier.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    @if ($canManage)
        <dialog id="inv-supplier" class="box max-w-xl" aria-label="Tambah Supplier" @if ($errors->any()) data-autoopen @endif>
            <form method="POST" action="{{ route('inventory.master.suppliers.store') }}" class="p-5">
                @csrf
                <h2 class="text-base font-bold">Tambah supplier</h2>
                <div class="mt-4 grid gap-3 sm:grid-cols-2">
                    <x-field name="code" label="Kode supplier"><input id="code" name="code" class="input font-mono uppercase" value="{{ old('code') }}" placeholder="SUP-001" required></x-field>
                    <x-field name="payment_terms" label="Termin bayar" optional><input id="payment_terms" name="payment_terms" class="input" value="{{ old('payment_terms') }}" placeholder="NET 30 / Cash"></x-field>
                    <x-field name="name" label="Nama supplier" class="sm:col-span-2"><input id="name" name="name" class="input" value="{{ old('name') }}" placeholder="PT Mitra Kabel Nusantara" required></x-field>
                    <x-field name="contact_name" label="Kontak person" optional><input id="contact_name" name="contact_name" class="input" value="{{ old('contact_name') }}"></x-field>
                    <x-field name="phone" label="Telepon" optional><input id="phone" name="phone" class="input" value="{{ old('phone') }}"></x-field>
                    <x-field name="email" label="Email" optional><input id="email" name="email" type="email" class="input" value="{{ old('email') }}"></x-field>
                    <x-field name="npwp" label="NPWP" optional><input id="npwp" name="npwp" class="input" value="{{ old('npwp') }}"></x-field>
                    <x-field name="address" label="Alamat" optional class="sm:col-span-2"><textarea id="address" name="address" rows="2" class="input">{{ old('address') }}</textarea></x-field>
                </div>
                <div class="mt-4 flex justify-end gap-2"><button type="button" class="btn" data-close>Batal</button><button class="btn btn-primary">Simpan supplier</button></div>
            </form>
        </dialog>
    @endif
</x-layouts.app>
