<x-layouts.app title="Ubah kontak & data pribadi">
    <x-page-head title="Ubah kontak & data pribadi" :back="route('hris.employees.show', $employee)" back-label="Data saya" />
    <form action="{{ route('hris.me.profile.update') }}" method="POST" class="panel max-w-3xl">
        @csrf
        @method('PUT')
        <div class="grid gap-4 p-5 sm:grid-cols-2">
            <x-field name="preferred_name" label="Nama panggilan"><x-input name="preferred_name" :value="$employee->preferred_name" maxlength="100" autocomplete="nickname" /></x-field>
            <x-field name="identity_number" label="NIK (Nomor Induk Kependudukan)" hint="16 digit angka sesuai KTP."><x-input name="identity_number" :value="$employee->identity_number" inputmode="numeric" maxlength="20" class="num" /></x-field>
            <x-field name="gender" label="Jenis kelamin"><x-select name="gender" :value="$employee->gender" :options="\App\Models\Employee::GENDERS" empty="Belum diisi" /></x-field>
            <x-field name="phone" label="Nomor HP / WhatsApp"><x-input name="phone" type="tel" :value="$employee->phone" maxlength="20" autocomplete="tel" /></x-field>
            <x-field name="email" label="Email pribadi" hint="Email ini dipakai sebagai kontak karyawan."><x-input name="email" type="email" :value="$employee->email" maxlength="255" autocomplete="email" /></x-field>
            <x-field name="address" label="Alamat" class="sm:col-span-2">
                <textarea id="address" name="address" class="input" rows="3" maxlength="500" autocomplete="street-address">{{ old('address', $employee->address) }}</textarea>
            </x-field>
        </div>
        <div class="flex flex-wrap items-center gap-3 border-t border-line-2 p-5">
            <button type="submit" class="btn btn-primary">Simpan data</button>
            <p class="text-sm text-muted">Perubahan tanggal lahir dan rekening gaji ditangani oleh HR.</p>
        </div>
    </form>
</x-layouts.app>

