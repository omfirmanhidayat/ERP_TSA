<x-layouts.app title="Ringkasan">
    <x-page-head title="Portal superuser" meta="Atur identitas, logo, warna, dan teks aplikasi untuk perusahaan pemakai, lalu rapikan data yang tidak dibutuhkan lagi. Hanya Super Admin yang bisa membuka halaman ini." />

    <section class="panel mb-3 flex flex-wrap items-center gap-5 p-5">
        <span class="flex h-20 w-36 shrink-0 items-center justify-center rounded-lg bg-mist p-3"><x-brand-logo :height="44" /></span>
        <div class="min-w-0 flex-1">
            <p class="text-xs font-medium text-muted">Tampil sebagai</p>
            <p class="text-2xl leading-tight font-semibold tracking-[-0.28px]">{{ $brand->appName() }}</p>
            <p class="text-sm text-muted">{{ $brand->company() }}@if ($brand->tagline()) · {{ $brand->tagline() }}@endif</p>
        </div>
        <div class="flex flex-wrap gap-2">
            <a href="{{ route('superuser.identity') }}" class="btn"><x-icon name="edit" class="size-4" />Ubah identitas</a>
            <a href="{{ route('superuser.appearance') }}" class="btn btn-primary"><x-icon name="image" class="size-4" />Logo & warna</a>
        </div>
    </section>

    <div class="mb-3 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
        <x-stat label="Tabel database" icon="database" :value="$tables" :href="route('superuser.database.index')" :order="0">tabel tersimpan</x-stat>
        <x-stat label="Total baris" icon="list" :value="$rows" :order="1">baris di semua tabel</x-stat>
        <x-stat label="Ukuran database" icon="box" :value="round($size / 1048576, 1)" suffix="MB" :order="2">data dan indeks</x-stat>
        <x-stat label="Siap dibersihkan" icon="sparkle" :value="$cleanable" :href="route('superuser.database.index').'#bersihkan'" :order="3" :alert="$cleanable > 0">baris data lama</x-stat>
    </div>

    <div class="grid gap-3 lg:grid-cols-[minmax(0,1.4fr)_minmax(0,1fr)]">
        <section class="panel">
            <div class="panel-head"><h2 class="panel-title">Pengaturan</h2></div>
            <div class="grid gap-px overflow-hidden rounded-b-lg bg-line-2 sm:grid-cols-2">
                @foreach ([
                    ['building', 'Identitas perusahaan', 'Nama aplikasi, nama perusahaan, alamat, dan kontak untuk kop cetakan.', route('superuser.identity')],
                    ['image', 'Logo & warna', 'Logo untuk latar terang dan gelap, serta warna utama tombol dan tautan.', route('superuser.appearance')],
                    ['megaphone', 'Teks & pengumuman', 'Keterangan halaman masuk, daftar keunggulan, dan pengumuman untuk semua pengguna.', route('superuser.texts')],
                    ['chat', 'Latar chat', 'Gambar di belakang pesan chat, untuk layar lebar dan ponsel termasuk aplikasi Android.', route('superuser.chat-background')],
                    ['lock', 'Latar halaman masuk', 'Gambar di samping formulir masuk. Pakai gambar bawaan, unggah sendiri, atau tanpa gambar.', route('superuser.login-background')],
                    ['grid', 'Modul', 'Pilih modul yang aktif, lalu atur tiap modul berjalan standalone atau terhubung ke modul lain.', route('superuser.modules')],
                    ['camera', 'Foto absen', 'Hapus otomatis foto absen yang lebih dari 30, 60, 90 hari atau lebih.', route('superuser.attendance-photos')],
                    ['phone', 'Aplikasi mobile', 'Unggah APK Android terbaru dan bagikan tautan unduhannya ke karyawan.', route('superuser.mobile-app')],
                    ['key', 'Role & akses', 'Atur hak akses setiap role dan akun pengguna.', route('access.index')],
                    ['database', 'Database', 'Lihat isi setiap tabel, hapus baris, kosongkan tabel, atau bersihkan data lama.', route('superuser.database.index')],
                    ['download', 'Backup database', 'Atur jadwal pencadangan dan unduh salinan database.', route('superuser.database-backups')],
                    ['box', 'Arsip data', 'Pindahkan absensi, log, dan notifikasi lama (1, 3 bulan, atau berapa bulan) ke file ZIP.', route('superuser.data-archive')],
                    ['sparkle', 'Data dummy', 'Lihat dan hapus data simulasi per modul.', route('superuser.demo-data')],
                ] as [$icon, $name, $detail, $href])
                    <a href="{{ $href }}" class="group flex gap-3.5 bg-surface p-5 hover:bg-mist/60">
                        <span class="flex size-10 shrink-0 items-center justify-center rounded-full bg-fiber-soft text-fiber-ink"><x-icon :name="$icon" class="size-5" /></span>
                        <span class="min-w-0"><span class="flex items-center gap-1 font-semibold">{{ $name }}<x-icon name="right" class="size-4 text-muted transition-transform group-hover:translate-x-0.5" /></span><span class="mt-0.5 block text-sm text-muted">{{ $detail }}</span></span>
                    </a>
                @endforeach
            </div>
        </section>

        <div class="grid content-start gap-3">
            <section class="panel">
                <div class="panel-head"><h2 class="panel-title">Tabel terbesar</h2><a href="{{ route('superuser.database.index') }}" class="link text-sm">Semua tabel</a></div>
                <ul class="divide-y divide-line-2">
                    @foreach ($largest as $table)
                        <li><a href="{{ route('superuser.database.show', $table->name) }}" class="flex items-center gap-3 px-5 py-2.5 text-sm hover:bg-mist/60">
                            <span class="min-w-0 flex-1"><span class="block truncate font-medium">{{ $table->label }}</span><span class="block truncate font-mono text-xs text-muted">{{ $table->name }}</span></span>
                            <span class="num text-muted">{{ number_format($table->rows, 0, ',', '.') }} baris</span>
                        </a></li>
                    @endforeach
                </ul>
            </section>
            <section class="panel">
                <div class="panel-head"><h2 class="panel-title">Info sistem</h2></div>
                <dl class="divide-y divide-line-2 text-sm">
                    @foreach ($system as $label => $value)
                        <div class="flex justify-between gap-4 px-5 py-2"><dt class="text-muted">{{ $label }}</dt><dd class="truncate text-right font-medium">{{ $value }}</dd></div>
                    @endforeach
                </dl>
            </section>
        </div>
    </div>
</x-layouts.app>
