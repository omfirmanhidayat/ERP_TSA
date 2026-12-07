<x-layouts.app title="Latar chat">
    <x-page-head title="Latar chat" meta="Gambar di belakang pesan chat. Latar layar lebar dipakai di halaman chat komputer; latar ponsel dipakai di ponsel, aplikasi Android, dan jendela chat yang melayang." />

    <form method="POST" action="{{ route('superuser.chat-background.update') }}" enctype="multipart/form-data" class="grid gap-3" data-superuser>
        @csrf
        <section class="panel">
            <div class="panel-head"><h2 class="panel-title">Gambar latar</h2><span class="text-xs text-muted">PNG, JPG, atau WebP, maksimal 5 MB. Gambar gelap membuat gelembung pesan paling terbaca.</span></div>
            <div class="grid gap-px overflow-hidden rounded-b-lg bg-line-2 md:grid-cols-[minmax(0,1.6fr)_minmax(0,1fr)]">
                @foreach ([
                    'wide' => ['Layar lebar', 'Disarankan 1920 × 1080 atau lebih, mendatar.', 'aspect-video'],
                    'mobile' => ['Ponsel', 'Disarankan 1080 × 2340, tegak.', 'aspect-[9/19] max-h-80 mx-auto'],
                ] as $variant => [$heading, $detail, $frame])
                    @php
                        $mode = old("mode_{$variant}", $brand->chatBackgroundMode($variant));
                        $url = $brand->chatBackgroundUrl($variant);
                    @endphp
                    <div class="grid content-start gap-3 bg-surface p-5" data-logo-card>
                        <div>
                            <p class="font-medium">{{ $heading }}</p>
                            <p class="text-sm text-muted">{{ $detail }}</p>
                        </div>
                        <div @class(['relative overflow-hidden rounded-lg border border-line-2 bg-[#0d1633]', $frame])>
                            <img src="{{ $url }}" alt="Pratinjau latar {{ strtolower($heading) }}" class="absolute inset-0 size-full object-cover" data-image-preview @if (! $url) hidden @endif>
                            <span class="absolute inset-0 flex items-center justify-center bg-[#efeae2] text-xs text-[#54656f]" data-image-empty @if ($url) hidden @endif>Pola polos</span>
                            <span class="absolute top-3 left-3 max-w-[70%] rounded-lg rounded-tl-none bg-white px-2.5 py-1.5 text-xs text-[#111b21] shadow-sm">Halo, rapat jam 2 ya</span>
                            <span class="absolute top-12 right-3 max-w-[70%] rounded-lg rounded-tr-none bg-[#d9fdd3] px-2.5 py-1.5 text-xs text-[#111b21] shadow-sm">Siap, saya datang</span>
                        </div>
                        <fieldset class="grid gap-2">
                            <legend class="sr-only">Pilihan latar {{ strtolower($heading) }}</legend>
                            @foreach (['default' => 'Gambar bawaan TSA', 'custom' => $brand->chatBackgroundMode($variant) === 'custom' ? 'Gambar yang diunggah' : 'Unggah gambar sendiri', 'none' => 'Tanpa gambar (pola polos)'] as $value => $label)
                                <label class="choice"><input type="radio" class="check" name="mode_{{ $variant }}" value="{{ $value }}" @checked($mode === $value) data-mode-option="{{ $value }}">{{ $label }}</label>
                            @endforeach
                        </fieldset>
                        <div class="flex flex-wrap items-center gap-2">
                            <label class="btn cursor-pointer">
                                <x-icon name="image" class="size-4" />Pilih gambar
                                <input type="file" name="file_{{ $variant }}" accept="image/png,image/jpeg,image/webp" class="sr-only" data-logo-input data-pick-custom>
                            </label>
                            <span class="min-w-0 truncate text-xs text-fiber-ink" data-file-name></span>
                        </div>
                        @error("file_{$variant}")<p class="error">{{ $message }}</p>@enderror
                    </div>
                @endforeach
            </div>
        </section>
        <div class="flex justify-end"><button class="btn btn-primary">Simpan latar</button></div>
    </form>
</x-layouts.app>
