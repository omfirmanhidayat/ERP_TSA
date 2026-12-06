@php use App\Services\Branding; @endphp
<x-layouts.app title="Teks & pengumuman">
    <x-page-head title="Teks & pengumuman" meta="Kalimat di halaman masuk, daftar modul yang akan datang, dan pengumuman yang tampil di atas setiap halaman untuk semua pengguna." />

    <form method="POST" action="{{ route('superuser.texts.update') }}" class="panel divide-y divide-line-2" data-superuser>
        @csrf
        @method('PUT')
        <section class="form-section">
            <div><h2 class="panel-title">Pengumuman</h2><p class="hint">Misalnya jadwal perawatan sistem atau batas pengumpulan lembur. Kosongkan untuk menyembunyikan.</p></div>
            <div class="grid gap-4">
                <x-field name="announcement" label="Isi pengumuman" optional>
                    <textarea id="announcement" name="announcement" rows="2" maxlength="300" class="input" placeholder="Contoh: Sistem diperbarui Sabtu pukul 22.00–23.00.">{{ old('announcement', $settings['announcement']) }}</textarea>
                </x-field>
                <fieldset>
                    <legend class="label">Jenis</legend>
                    <div class="grid gap-2 sm:grid-cols-3">
                        @foreach (Branding::TONES as $tone => $label)
                            <label class="choice"><input type="radio" class="check" name="announcement_tone" value="{{ $tone }}" @checked(old('announcement_tone', $settings['announcement_tone']) === $tone)>{{ $label }}</label>
                        @endforeach
                    </div>
                </fieldset>
                <div data-mirror-box hidden>
                    <p class="mb-1.5 text-xs font-medium text-muted">Pratinjau</p>
                    <p class="announcement flex items-start gap-2.5 rounded-md border px-4 py-2.5 text-sm" data-mirror-tone="announcement_tone"><x-icon name="megaphone" class="mt-0.5 size-4" /><span data-mirror="announcement"></span></p>
                </div>
            </div>
        </section>
        <section class="form-section">
            <div><h2 class="panel-title">Halaman masuk</h2><p class="hint">Tampil di sisi kiri halaman masuk pada layar lebar.</p></div>
            <div class="grid gap-4">
                <x-field name="login_description" label="Keterangan" optional :hint="'Kosongkan untuk memakai kalimat bawaan dengan nama '.$brand->company().'.'">
                    <textarea id="login_description" name="login_description" rows="3" maxlength="400" class="input" placeholder="{{ $brand->loginDescription() }}">{{ old('login_description', $stored['login_description'] ?? '') }}</textarea>
                </x-field>
                <x-field name="login_features" label="Keunggulan" optional hint="Satu baris satu keunggulan, sebaiknya 3 sampai 4 baris.">
                    <textarea id="login_features" name="login_features" rows="4" maxlength="500" class="input">{{ old('login_features', $settings['login_features']) }}</textarea>
                </x-field>
            </div>
        </section>
        <section class="form-section">
            <div><h2 class="panel-title">Menu modul</h2><p class="hint">Daftar "Belum tersedia" di pemilih modul pada header.</p></div>
            <x-field name="upcoming_modules" label="Modul yang akan datang" optional hint="Satu baris satu modul. Kosongkan bila tidak ingin menampilkan apa pun.">
                <textarea id="upcoming_modules" name="upcoming_modules" rows="4" maxlength="300" class="input">{{ old('upcoming_modules', $settings['upcoming_modules']) }}</textarea>
            </x-field>
        </section>
        <div class="flex justify-end px-5 py-3"><button class="btn btn-primary"><x-icon name="check" class="size-4" />Simpan teks</button></div>
    </form>
</x-layouts.app>
