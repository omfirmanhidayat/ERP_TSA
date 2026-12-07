<x-layouts.app title="Latar halaman masuk">
    <x-page-head title="Latar halaman masuk" meta="Gambar tinggi di tengah kartu halaman masuk, di belakang tulisan Selamat datang kembali. Di ponsel gambar tampil di atas formulir." />

    <form method="POST" action="{{ route('superuser.login-background.update') }}" enctype="multipart/form-data" class="grid gap-3" data-superuser>
        @csrf
        <section class="panel">
            <div class="panel-head"><h2 class="panel-title">Gambar latar</h2><span class="text-xs text-muted">PNG, JPG, atau WebP, maksimal 5 MB. Disarankan tegak, 1080 × 1440 atau lebih. Gambar gelap membuat tulisan putih paling terbaca.</span></div>
            @php
                $mode = old('mode', $brand->loginBackgroundMode());
                $url = $brand->loginBackgroundUrl();
            @endphp
            <div class="grid gap-5 p-5 md:grid-cols-[16rem_minmax(0,1fr)]" data-logo-card>
                <div class="relative aspect-[3/4] overflow-hidden rounded-2xl border border-line-2 bg-[#0b0f17]">
                    <img src="{{ $url }}" alt="Pratinjau latar halaman masuk" class="absolute inset-0 size-full object-cover" data-image-preview @if (! $url) hidden @endif>
                    <span class="absolute inset-0 bg-gradient-to-b from-[#1a2233] to-[#05070a]" data-image-empty @if ($url) hidden @endif></span>
                    <span class="absolute inset-x-0 bottom-0 bg-gradient-to-t from-black/70 to-transparent p-4 text-white">
                        <span class="block text-lg font-bold">Selamat datang kembali</span>
                        <span class="block text-xs opacity-80">Masukkan akun Anda</span>
                    </span>
                </div>
                <div class="grid content-start gap-3">
                    <fieldset class="grid gap-2">
                        <legend class="sr-only">Pilihan latar</legend>
                        @foreach (['default' => 'Gambar bawaan (pegunungan malam)', 'custom' => $brand->loginBackgroundMode() === 'custom' ? 'Gambar yang diunggah' : 'Unggah gambar sendiri', 'none' => 'Tanpa gambar (panel gelap polos)'] as $value => $label)
                            <label class="choice"><input type="radio" class="check" name="mode" value="{{ $value }}" @checked($mode === $value) data-mode-option="{{ $value }}">{{ $label }}</label>
                        @endforeach
                    </fieldset>
                    <div class="flex flex-wrap items-center gap-2">
                        <label class="btn cursor-pointer">
                            <x-icon name="image" class="size-4" />Pilih gambar
                            <input type="file" name="file" accept="image/png,image/jpeg,image/webp" class="sr-only" data-logo-input data-pick-custom>
                        </label>
                        <span class="min-w-0 truncate text-xs text-fiber-ink" data-file-name></span>
                    </div>
                    @error('file')<p class="error">{{ $message }}</p>@enderror
                </div>
            </div>
        </section>
        <div class="flex justify-end"><button class="btn btn-primary">Simpan latar</button></div>
    </form>
</x-layouts.app>
