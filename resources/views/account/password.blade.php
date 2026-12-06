<x-layouts.app title="Foto profil dan password">
    <x-page-head title="Foto profil dan password" meta="Password berlaku untuk web dan aplikasi Android. Setelah diganti, aplikasi di semua ponsel perlu masuk ulang." />

    <div class="grid max-w-3xl gap-3 md:grid-cols-[minmax(0,1fr)_15rem]">
        <form method="POST" action="{{ route('account.password.update') }}" class="panel grid gap-4 p-5">
            @csrf
            @method('PUT')
            @foreach (['current_password' => ['Password saat ini', 'current-password'], 'password' => ['Password baru', 'new-password'], 'password_confirmation' => ['Ulangi password baru', 'new-password']] as $name => [$label, $autocomplete])
                <x-field :name="$name" :label="$label" :hint="$name === 'password' ? 'Minimal 6 karakter, berisi huruf dan angka.' : null">
                    <div class="relative" data-reveal>
                        <x-input :name="$name" type="password" required :autocomplete="$autocomplete" class="pr-11" />
                        <button type="button" class="absolute inset-y-0 right-0 flex w-11 items-center justify-center text-muted hover:text-ink" aria-label="Tampilkan password" aria-pressed="false">
                            <x-icon name="eye" class="size-[18px]" data-shown="false" /><x-icon name="eye-off" class="hidden size-[18px]" data-shown="true" />
                        </button>
                    </div>
                </x-field>
            @endforeach
            <div><button class="btn btn-primary"><x-icon name="key" class="size-4" />Simpan password</button></div>
        </form>
        <div class="grid content-start gap-3">
            @if ($employee = auth()->user()->employee)
                <form method="POST" action="{{ route('account.photo.update') }}" enctype="multipart/form-data" class="panel grid justify-items-center gap-3 p-4 text-center">
                    @csrf
                    <p class="font-semibold">Foto profil</p>
                    <x-avatar :employee="$employee" class="size-24! text-2xl!" />
                    <p class="text-xs text-muted">Tampil di struktur organisasi dan daftar karyawan. Foto otomatis diperkecil.</p>
                    <input type="file" name="photo" accept="image/jpeg,image/png,image/webp" required class="w-full text-xs file:mr-2 file:rounded file:border-0 file:bg-fiber-soft file:px-2 file:py-1 file:font-semibold">
                    @error('photo')<p class="error">{{ $message }}</p>@enderror
                    <button class="btn w-full"><x-icon name="camera" class="size-4" />{{ $employee->photo_path ? 'Ganti foto' : 'Unggah foto' }}</button>
                </form>
            @endif
            <aside class="panel self-start p-4 text-[13px] leading-relaxed text-muted">
                <p class="font-semibold text-ink">Lupa password lama?</p>
                <p class="mt-1">Minta HR mengatur ulang password dari halaman data karyawan, tab Akun.</p>
            </aside>
        </div>
    </div>
</x-layouts.app>
