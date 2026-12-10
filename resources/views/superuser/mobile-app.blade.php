@php use App\Services\MobileAppRelease; use App\Services\DatabaseBrowser; @endphp
<x-layouts.app title="Aplikasi mobile">
    <x-page-head title="Aplikasi mobile" meta="Atur nama dan logo yang tampil di aplikasi Android serta kelola berkas APK yang dapat diunduh karyawan." />

    <form method="POST" action="{{ route('superuser.mobile-app.branding.update') }}" enctype="multipart/form-data" class="panel mb-3" data-superuser>
        @csrf
        <div class="panel-head">
            <h2 class="panel-title">Nama & logo aplikasi Android</h2>
            <span class="text-xs text-muted">Otomatis disinkronkan saat aplikasi Android dibuka</span>
        </div>
        <div class="grid gap-5 p-5">
            <div class="grid gap-4 lg:grid-cols-[minmax(0,1fr)_minmax(0,1fr)]">
                <x-field name="mobile_app_name" label="Nama aplikasi Android" optional hint="Kosongkan untuk mengikuti nama aplikasi web ({{ $brand->appName() }}).">
                    <input id="mobile_app_name" name="mobile_app_name" class="input" maxlength="40" value="{{ old('mobile_app_name', $brand->get('mobile_app_name')) }}" placeholder="{{ $brand->appName() }}">
                </x-field>
                <div class="rounded-lg border border-line-2 bg-mist p-4">
                    <p class="mb-2 text-xs font-medium text-muted">Pratinjau di layar masuk Android</p>
                    <div class="flex items-center gap-3 rounded-lg border border-line-2 bg-surface px-4 py-3">
                        <span class="text-base font-bold" data-mirror="mobile_app_name" data-mirror-empty="{{ $brand->appName() }}">{{ old('mobile_app_name', $brand->mobileAppName()) }}</span>
                        <span class="text-xs text-muted">· {{ $brand->company() }}</span>
                    </div>
                </div>
            </div>

            <div class="grid gap-px overflow-hidden rounded-lg border border-line-2 bg-line-2 md:grid-cols-2">
                @foreach ([
                    'light' => ['Untuk latar terang', 'Dipakai di layar masuk & mode terang. Bila kosong, mengikuti logo portal.', 'bg-white', false],
                    'dark' => ['Untuk latar gelap', 'Dipakai di mode gelap Android. Bila kosong, mengikuti logo latar terang atau portal.', 'bg-[#1d1d1f]', true],
                ] as $variant => [$heading, $detail, $surface, $dark])
                    @php
                        $hasOwn = $brand->hasMobileAppLogo($dark);
                        $hasLightOwn = $brand->hasMobileAppLogo(false);
                    @endphp
                    <div class="grid content-start gap-3 bg-surface p-5" data-logo-card>
                        <div>
                            <p class="font-semibold">{{ $heading }}</p>
                            <p class="text-sm text-muted">{{ $detail }}</p>
                        </div>
                        <div @class(['flex h-28 items-center justify-center rounded-lg border border-line-2 p-4', $surface])>
                            <img src="{{ $brand->mobileAppLogoUrl($dark) }}" alt="Logo aplikasi Android {{ strtolower($heading) }}" @class(['max-h-16 w-auto max-w-full object-contain', 'rounded-md bg-white px-2 py-1' => $dark && $brand->needsMobilePlateOnDark()]) data-image-preview>
                        </div>
                        <div class="flex flex-wrap items-center gap-2">
                            <label class="btn cursor-pointer">
                                <x-icon name="image" class="size-4" />{{ $hasOwn ? 'Ganti logo' : 'Unggah logo' }}
                                <input type="file" name="mobile_app_logo_{{ $variant }}" accept="image/png,image/jpeg,image/webp" class="sr-only" data-logo-input>
                            </label>
                            @if ($hasOwn)
                                <button type="submit" form="remove-mobile-logo-{{ $variant }}" class="btn"><x-icon name="trash" class="size-4" />Hapus</button>
                            @else
                                <span class="text-xs text-muted">{{ $dark && $hasLightOwn ? 'Memakai logo Android latar terang' : 'Mengikuti logo portal' }}</span>
                            @endif
                            <span class="min-w-0 truncate text-xs text-fiber-ink" data-file-name></span>
                        </div>
                        @error('mobile_app_logo_'.$variant)<p class="error">{{ $message }}</p>@enderror
                    </div>
                @endforeach
            </div>

            <div class="flex flex-wrap items-center justify-between gap-3 border-t border-line-2 pt-4">
                <p class="hint">Perubahan di sini langsung memperbarui logo & nama di dalam aplikasi Android. Untuk mengubah nama/ikon aplikasi di layar utama HP (launcher), perlu build ulang berkas APK.</p>
                <button class="btn btn-primary shrink-0"><x-icon name="check" class="size-4" />Simpan nama & logo</button>
            </div>
        </div>
    </form>

    @foreach (['light', 'dark'] as $variant)
        <form id="remove-mobile-logo-{{ $variant }}" method="POST" action="{{ route('superuser.mobile-app.logo.destroy', $variant) }}" data-confirm="Hapus logo aplikasi Android {{ $variant === 'dark' ? 'untuk latar gelap' : 'untuk latar terang' }}?" hidden>@csrf @method('DELETE')</form>
    @endforeach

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
