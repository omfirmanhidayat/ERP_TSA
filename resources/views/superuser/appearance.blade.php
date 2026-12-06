@php
    $swatches = ['#3b6fe0' => 'Kobalt (bawaan)', '#1d4ed8' => 'Biru tua', '#0f766e' => 'Teal', '#15803d' => 'Hijau', '#6d28d9' => 'Ungu', '#b91c1c' => 'Merah', '#c2410c' => 'Oranye', '#1d1d1f' => 'Grafit'];
    $accent = old('accent_color', $settings['accent_color']);
@endphp
<x-layouts.app title="Logo & warna">
    <x-page-head title="Logo & warna" meta="Logo tampil di header, halaman masuk, slip gaji, cetakan, dan bagan organisasi. Warna utama dipakai tombol, tautan, dan penanda aktif." />

    <form method="POST" action="{{ route('superuser.appearance.update') }}" enctype="multipart/form-data" class="grid gap-3" data-superuser>
        @csrf
        <section class="panel">
            <div class="panel-head"><h2 class="panel-title">Logo</h2><span class="text-xs text-muted">PNG, JPG, atau WebP, maksimal 2 MB. PNG transparan paling rapi.</span></div>
            <div class="grid gap-px overflow-hidden rounded-b-lg bg-line-2 md:grid-cols-2">
                @foreach ([
                    'light' => ['Untuk latar terang', 'Dipakai di halaman masuk, cetakan, dan tampilan terang.', 'bg-white', false],
                    'dark' => ['Untuk latar gelap', 'Dipakai di header dan mode gelap. Bila kosong, logo latar terang dipasang di atas pelat putih.', 'bg-[#1d1d1f]', true],
                ] as $variant => [$heading, $detail, $surface, $dark])
                    @php $has = $brand->hasLogo($dark); @endphp
                    <div class="grid content-start gap-3 bg-surface p-5" data-logo-card>
                        <div>
                            <p class="font-semibold">{{ $heading }}</p>
                            <p class="text-sm text-muted">{{ $detail }}</p>
                        </div>
                        <div @class(['flex h-32 items-center justify-center rounded-lg border border-line-2 p-5', $surface])>
                            <img src="{{ $brand->logoUrl($dark) }}" alt="Logo {{ strtolower($heading) }}" @class(['max-h-20 w-auto max-w-full object-contain', 'rounded-md bg-white px-2 py-1' => $dark && $brand->needsPlateOnDark()]) data-image-preview>
                        </div>
                        <div class="flex flex-wrap items-center gap-2">
                            <label class="btn cursor-pointer">
                                <x-icon name="image" class="size-4" />{{ $has ? 'Ganti logo' : 'Unggah logo' }}
                                <input type="file" name="logo_{{ $variant }}" accept="image/png,image/jpeg,image/webp" class="sr-only" data-logo-input>
                            </label>
                            @if ($has)
                                <button type="submit" form="remove-{{ $variant }}" class="btn"><x-icon name="trash" class="size-4" />Hapus</button>
                            @else
                                <span class="text-xs text-muted">{{ $dark && $brand->hasLogo() ? 'Memakai logo latar terang' : 'Memakai logo bawaan' }}</span>
                            @endif
                            <span class="min-w-0 truncate text-xs text-fiber-ink" data-file-name></span>
                        </div>
                        @error('logo_'.$variant)<p class="error">{{ $message }}</p>@enderror
                    </div>
                @endforeach
            </div>
        </section>

        <section class="panel">
            <div class="panel-head"><h2 class="panel-title">Warna utama</h2></div>
            <div class="grid gap-6 p-5 lg:grid-cols-[minmax(0,1fr)_minmax(0,1fr)]">
                <div class="grid content-start gap-4">
                    <div class="flex flex-wrap gap-2.5" role="group" aria-label="Pilihan warna">
                        @foreach ($swatches as $hex => $name)
                            <button type="button" class="size-9 rounded-full ring-offset-2 ring-offset-surface aria-pressed:ring-2 aria-pressed:ring-ink" style="background: {{ $hex }}" data-swatch="{{ $hex }}" title="{{ $name }}" aria-label="{{ $name }}" aria-pressed="false"></button>
                        @endforeach
                    </div>
                    <x-field name="accent_color" label="Warna lain">
                        <div class="flex items-center gap-2">
                            <input type="color" id="accent_color" name="accent_color" value="{{ $accent }}" class="h-9 w-14 cursor-pointer rounded-md border border-line bg-surface p-1" data-accent>
                            <input type="text" value="{{ $accent }}" maxlength="7" class="input w-32 font-mono uppercase" aria-label="Kode warna" data-accent-code>
                        </div>
                    </x-field>
                    <p class="text-sm text-muted" data-accent-contrast aria-live="polite"></p>
                </div>
                <div class="rounded-lg border border-line-2 bg-mist p-4" data-accent-preview>
                    <p class="mb-3 text-xs font-medium text-muted">Pratinjau</p>
                    <div class="grid gap-3 rounded-lg border border-line-2 bg-surface p-4">
                        <div class="flex items-center gap-2.5"><span class="nav-item flex-1" aria-current="page"><x-icon name="home" class="size-4" />Menu aktif</span></div>
                        <p class="text-sm">Teks biasa dengan <span class="link">tautan</span> di dalamnya.</p>
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="btn btn-primary"><x-icon name="check" class="size-4" />Simpan</span>
                            <span class="btn">Batal</span>
                            <span class="rounded-full bg-fiber-soft px-2.5 py-0.5 text-xs font-semibold text-fiber-ink">Hadir</span>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        <div class="flex justify-end"><button class="btn btn-primary"><x-icon name="check" class="size-4" />Simpan logo & warna</button></div>
    </form>

    @foreach (['light', 'dark'] as $variant)
        <form id="remove-{{ $variant }}" method="POST" action="{{ route('superuser.logo.destroy', $variant) }}" data-confirm="Hapus logo {{ $variant === 'dark' ? 'untuk latar gelap' : 'untuk latar terang' }}?" hidden>@csrf @method('DELETE')</form>
    @endforeach
</x-layouts.app>
