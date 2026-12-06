<x-layouts.app title="Identitas perusahaan">
    <x-page-head title="Identitas perusahaan" meta="Nama yang tampil di judul halaman, halaman masuk, serta kop slip gaji dan cetakan." />

    <div class="grid gap-3 xl:grid-cols-[minmax(0,1fr)_20rem]" data-superuser>
        <form method="POST" action="{{ route('superuser.identity.update') }}" class="panel divide-y divide-line-2">
            @csrf
            @method('PUT')
            <section class="form-section">
                <div><h2 class="panel-title">Aplikasi</h2><p class="hint">Nama produk yang dilihat pengguna.</p></div>
                <div class="grid gap-4 sm:grid-cols-2">
                    <x-field name="app_name" label="Nama aplikasi" hint="Contoh: SI KOCAK, HR Plus."><x-input name="app_name" :value="$settings['app_name']" required maxlength="40" /></x-field>
                    <x-field name="app_tagline" label="Kepanjangan atau slogan" optional hint="Huruf besar di awal kata diberi warna utama di halaman masuk." class="sm:col-span-2"><x-input name="app_tagline" :value="$settings['app_tagline']" maxlength="120" /></x-field>
                </div>
            </section>
            <section class="form-section">
                <div><h2 class="panel-title">Perusahaan</h2><p class="hint">Pemilik data, tampil di kop cetakan.</p></div>
                <div class="grid gap-4 sm:grid-cols-2">
                    <x-field name="company_name" label="Nama perusahaan" class="sm:col-span-2"><x-input name="company_name" :value="$settings['company_name']" required maxlength="100" autocomplete="organization" /></x-field>
                    <x-field name="company_short" label="Singkatan" optional hint="Maksimal 8 huruf, tampil besar di bagan organisasi."><x-input name="company_short" :value="$settings['company_short']" maxlength="8" class="uppercase" /></x-field>
                    <x-field name="company_phone" label="Telepon" optional><x-input name="company_phone" :value="$settings['company_phone']" maxlength="40" type="tel" autocomplete="tel" /></x-field>
                    <x-field name="company_address" label="Alamat" optional class="sm:col-span-2"><x-input name="company_address" :value="$settings['company_address']" maxlength="255" autocomplete="street-address" /></x-field>
                    <x-field name="company_email" label="Email" optional><x-input name="company_email" :value="$settings['company_email']" maxlength="120" type="email" autocomplete="email" /></x-field>
                    <x-field name="company_website" label="Situs web" optional hint="Lengkap dengan https://"><x-input name="company_website" :value="$settings['company_website']" maxlength="120" type="url" placeholder="https://" /></x-field>
                </div>
            </section>
            <div class="flex flex-wrap items-center justify-between gap-3 px-5 py-3">
                <p class="text-xs text-muted">Berlaku untuk web dan cetakan. Aplikasi Android masih memakai nama bawaan.</p>
                <button class="btn btn-primary"><x-icon name="check" class="size-4" />Simpan identitas</button>
            </div>
        </form>

        <aside class="grid content-start gap-3">
            <section class="panel overflow-hidden">
                <div class="panel-head"><h2 class="panel-title">Pratinjau kop</h2></div>
                <div class="p-5">
                    <div class="flex items-center gap-3.5">
                        <x-brand-logo :height="36" />
                        <div class="min-w-0">
                            <p class="truncate font-semibold" data-mirror="company_name"></p>
                            <p class="truncate text-xs text-muted" data-mirror="company_address" data-mirror-empty="Alamat perusahaan"></p>
                        </div>
                    </div>
                    <div class="mt-5 rounded-lg bg-mist p-4 text-center">
                        <p class="text-xl font-semibold tracking-[-0.28px]" data-mirror="app_name"></p>
                        <p class="mt-1 text-xs text-muted" data-mirror="app_tagline"></p>
                    </div>
                </div>
            </section>
            <p class="px-1 text-xs leading-relaxed text-muted">Logo diganti di <a href="{{ route('superuser.appearance') }}" class="link">Logo & warna</a>.</p>
        </aside>
    </div>
</x-layouts.app>
