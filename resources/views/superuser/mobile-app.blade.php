@php use App\Services\MobileAppRelease; use App\Services\DatabaseBrowser; @endphp
<x-layouts.app title="Aplikasi mobile">
    <x-page-head title="Aplikasi mobile" meta="Berkas APK aplikasi Android yang bisa diunduh langsung. Bagikan tautan unduhan ke karyawan; mereka cukup masuk dengan akunnya di browser HP, lalu memasang aplikasinya." />

    <div class="grid gap-3 lg:grid-cols-[minmax(0,1fr)_minmax(0,1.2fr)]">
        <section class="panel">
            <div class="panel-head"><h2 class="panel-title">Versi terbaru</h2></div>
            @if ($current)
                <div class="grid gap-4 p-5">
                    <div class="flex items-center gap-4">
                        <span class="flex size-12 shrink-0 items-center justify-center rounded-2xl bg-fiber-soft text-fiber-ink"><x-icon name="phone" class="size-6" /></span>
                        <div class="min-w-0">
                            <p class="text-xl font-medium">Versi {{ $current['version'] }}</p>
                            <p class="text-sm text-muted">{{ DatabaseBrowser::size($current['bytes']) }} · diterbitkan {{ $current['published_at']->timezone(config('app.timezone'))->translatedFormat('j F Y, H.i') }}</p>
                        </div>
                    </div>
                    @if ($current['notes'])<p class="rounded-lg bg-mist px-4 py-3 text-sm whitespace-pre-line">{{ $current['notes'] }}</p>@endif
                    <div class="flex flex-wrap gap-2">
                        <a href="{{ route('mobile-app.download') }}" class="btn btn-primary"><x-icon name="download" class="size-4" />Unduh APK</a>
                        <button type="button" class="btn" data-copy="{{ route('mobile-app.download') }}"><x-icon name="send" class="size-4" />Salin tautan</button>
                        <button form="remove-app" class="btn btn-danger"><x-icon name="trash" class="size-4" />Hapus</button>
                    </div>
                    <p class="hint">Tautan unduhan: <span class="font-mono break-all">{{ route('mobile-app.download') }}</span>. Semua akun yang sudah masuk bisa mengunduh. Di HP, izinkan "Pasang aplikasi tak dikenal" untuk browser bila diminta.</p>
                </div>
                <form id="remove-app" method="POST" action="{{ route('superuser.mobile-app.destroy') }}" data-confirm="Hapus berkas aplikasi Android dari portal? Karyawan tidak bisa mengunduhnya sampai versi baru diunggah." hidden>@csrf @method('DELETE')</form>
                <form method="POST" action="{{ route('superuser.mobile-app.announce') }}" class="grid gap-3 border-t border-line-2 p-5" data-confirm="Kirim notifikasi pembaruan versi {{ $current['version'] }} ke semua karyawan?">
                    @csrf
                    <div>
                        <p class="font-medium">Kirim ke notifikasi karyawan</p>
                        <p class="text-sm text-muted">Muncul di lonceng web dan di aplikasi Android. Di Android, ketuk notifikasinya untuk mengunduh lalu memasang versi ini menimpa aplikasi lama; data dan akun di HP tetap.</p>
                    </div>
                    <x-field name="message" label="Pesan" optional>
                        <input id="message" name="message" class="input" maxlength="300" value="{{ old('message') }}" placeholder="Ketuk untuk mengunduh dan memasang pembaruan di atas aplikasi yang sudah ada.">
                    </x-field>
                    <div class="flex flex-wrap items-center gap-3">
                        <button class="btn btn-primary"><x-icon name="bell" class="size-4" />{{ $announced ? 'Kirim ulang notifikasi' : 'Kirim notifikasi pembaruan' }}</button>
                        @if ($announced)<span class="text-xs text-muted">Terkirim ke {{ $announced['count'] }} akun · {{ \Illuminate\Support\Carbon::parse($announced['at'])->timezone(config('app.timezone'))->translatedFormat('j F Y, H.i') }}</span>@endif
                    </div>
                </form>
            @else
                <div class="p-5 text-sm text-muted">Belum ada aplikasi yang diunggah. Unggah berkas APK di samping agar bisa diunduh dari portal.</div>
            @endif
        </section>

        <div class="grid content-start gap-3">
            <form method="POST" action="{{ route('superuser.mobile-app.publish') }}" class="panel" data-superuser data-apk-upload data-chunk-url="{{ route('superuser.mobile-app.chunk') }}" data-chunk-bytes="{{ MobileAppRelease::CHUNK_BYTES }}">
                @csrf
                <input type="hidden" name="source" value="upload">
                <input type="hidden" name="upload" value="" data-upload-id>
                <div class="panel-head"><h2 class="panel-title">Unggah versi baru</h2><span class="text-xs text-muted">Berkas .apk, maksimal 200 MB</span></div>
                <div class="grid gap-4 p-5">
                    <div class="flex flex-wrap items-center gap-2">
                        <label class="btn cursor-pointer"><x-icon name="phone" class="size-4" />Pilih berkas APK<input type="file" accept=".apk,application/vnd.android.package-archive" class="sr-only" data-apk-file></label>
                        <span class="min-w-0 truncate text-xs text-fiber-ink" data-apk-name></span>
                    </div>
                    <div class="h-1.5 overflow-hidden rounded-full bg-pill" data-apk-progress hidden><div class="h-full w-0 rounded-full bg-fiber transition-[width]" data-apk-bar></div></div>
                    @error('file')<p class="error">{{ $message }}</p>@enderror
                    <p class="error" data-apk-error hidden></p>
                    <x-field name="version" label="Versi" hint="Sama dengan versi di aplikasi, misalnya 0.8.1.">
                        <input id="version" name="version" class="input" maxlength="30" value="{{ old('version', $build['version'] ?? '') }}" placeholder="0.8.1">
                    </x-field>
                    <x-field name="notes" label="Catatan rilis" optional>
                        <textarea id="notes" name="notes" rows="3" maxlength="1000" class="input" placeholder="Contoh: Latar chat baru, tampilan lebih ringkas.">{{ old('notes') }}</textarea>
                    </x-field>
                </div>
                <div class="flex justify-end border-t border-line-2 px-5 py-3"><button class="btn btn-primary" data-apk-submit><x-icon name="arrow-in" class="size-4" />Unggah dan terbitkan</button></div>
            </form>

            @if ($build)
                <form method="POST" action="{{ route('superuser.mobile-app.publish') }}" class="panel">
                    @csrf
                    <input type="hidden" name="source" value="build">
                    <div class="panel-head"><h2 class="panel-title">Hasil build di komputer ini</h2></div>
                    <div class="grid gap-3 p-5 text-sm">
                        <p>Versi <span class="font-medium">{{ $build['version'] }}</span> · {{ DatabaseBrowser::size($build['bytes']) }} · dibuat {{ $build['built_at']->translatedFormat('j F Y, H.i') }}</p>
                        <p class="hint">Terbitkan APK hasil Gradle di folder proyek tanpa mengunggah. Pastikan alamat server di dalam build sesuai dengan server yang dipakai karyawan.</p>
                        <input type="hidden" name="notes" value="">
                        <div><button class="btn"><x-icon name="sparkle" class="size-4" />Terbitkan hasil build</button></div>
                    </div>
                </form>
            @endif
            @error('source')<p class="error">{{ $message }}</p>@enderror
        </div>
    </div>
</x-layouts.app>
