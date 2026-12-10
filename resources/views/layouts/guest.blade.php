<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Masuk · {{ $brand->appName() }}</title>
    <link rel="icon" href="{{ $brand->logoUrl() }}">
    @include('partials.theme')
    @fonts
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @if ($accent = $brand->accentCss())<style>{{ $accent }}</style>@endif
</head>
<body class="guest-page">
    @php
        $onLogin = request()->routeIs('login');
        $changing = $onLogin && request('tab') === 'password';
        $tabs = [
            ['Masuk', 'user', route('login'), $onLogin && ! $changing, 'login'],
            ['Ganti password', 'key', route('login', ['tab' => 'password']), $changing, 'password'],
        ];
        $background = $brand->loginBackgroundUrl();
    @endphp
    <main class="flex min-h-dvh flex-col items-center justify-center px-4 py-5 sm:px-6 md:py-8">
        <div class="login-card rise relative grid w-full max-w-[68rem] rounded-[2rem] bg-surface shadow-2xl shadow-navy/15 ring-1 ring-line-2 md:grid-cols-[5.5rem_minmax(0,1.15fr)_minmax(0,1fr)]">
            {{-- Rel kiri: logo, dua tab (masuk dan ganti password), dan pilihan tampilan --}}
            <nav aria-label="Pilihan halaman masuk" data-login-rail class="login-rail relative flex items-center gap-2 border-b border-line-2 px-4 py-3 md:flex-col md:items-stretch md:gap-1 md:border-r md:border-b-0 md:px-0 md:py-6">
                <a href="{{ route('login') }}" class="mr-auto flex justify-center md:mr-0 md:mb-6" aria-label="{{ $brand->company() }}"><x-brand-logo :height="34" class="max-w-16" /></a>
                <span class="login-indicator" data-login-indicator aria-hidden="true"></span>
                @foreach ($tabs as [$label, $icon, $href, $active, $pane])
                    <a href="{{ $href }}" data-login-tab="{{ $pane }}" @class(['login-tab', 'is-active' => $active]) @if ($active) aria-current="page" @endif>
                        <x-icon :name="$icon" class="size-5" /><span>{{ $label }}</span>
                    </a>
                @endforeach
                <div class="md:mt-auto md:flex md:justify-center"><x-theme-switch class="login-theme" compact /></div>
            </nav>
            {{-- Gambar tinggi yang menyembul di atas kartu: nama aplikasi, kepanjangannya, dan kegunaannya --}}
            <div data-login-visual data-mode="{{ $changing ? 'password' : 'login' }}" class="login-visual relative mx-4 mt-4 overflow-hidden rounded-3xl bg-gradient-to-b from-[#1a2233] to-[#05070a] text-white md:mx-0 md:-my-6">
                <div class="login-scenes grid h-full">
                    @foreach (['login', 'password'] as $scene)
                        <div class="login-scene relative isolate flex flex-col p-6 md:p-9" data-scene="{{ $scene }}" @if (($scene === 'password') !== $changing) inert @endif>
                            <div class="login-visual-art pointer-events-none absolute inset-0 -z-10" aria-hidden="true">
                                @if ($background)
                                    <div class="login-visual-pan absolute inset-0"><img src="{{ $background }}" alt="" class="login-visual-image absolute inset-0 size-full object-cover"></div>
                                @endif
                                <div class="absolute inset-0 bg-gradient-to-b from-black/55 via-black/25 to-black/80"></div>
                                <div class="login-visual-tint absolute inset-0"></div>
                            </div>
                            @if ($scene === 'login')
                                <div class="rise" style="--i: 4">
                                    <h1 class="font-display text-[34px] leading-tight font-normal md:text-[44px]">{{ $brand->appName() }}</h1>
                                    @if ($brand->tagline())<p class="login-tagline mt-1.5 max-w-md font-display text-[17px] leading-snug md:text-[19px]">{{ $brand->taglineHtml() }}</p>@endif
                                    <p class="mt-3 hidden max-w-md text-[14px] leading-relaxed text-white/75 sm:block">{{ $brand->loginDescription() }}</p>
                                </div>
                                <ul class="mt-6 hidden gap-3 text-[14px] font-medium sm:grid md:mt-auto">
                                    @foreach ($brand->lines('login_features') as $text)
                                        <li class="flex items-center gap-3"><span class="flex size-9 shrink-0 items-center justify-center rounded-full bg-white/12 ring-1 ring-white/20 backdrop-blur"><x-icon :name="['pin', 'check', 'box', 'users', 'wallet', 'report'][$loop->index % 6]" class="size-[18px]" /></span>{{ $text }}</li>
                                    @endforeach
                                </ul>
                            @else
                                <div>
                                    <span class="login-lock"><x-icon name="shield" class="size-7" /></span>
                                    <h2 class="mt-6 font-display text-[30px] leading-tight font-normal md:text-[40px]">Ganti password</h2>
                                    <p class="mt-2 max-w-md text-[15px] leading-relaxed text-white/75">Password baru menjaga data absensi, gaji, dan pengajuan Anda tetap aman. Butuh kurang dari satu menit.</p>
                                </div>
                                <ul class="mt-6 hidden gap-3 text-[14px] font-medium sm:grid md:mt-auto">
                                    @foreach ([['key', 'Minimal '.\App\Services\EmployeeAccounts::MIN_PASSWORD.' karakter, campuran huruf dan angka'], ['warn', 'Hindari tanggal lahir, nama, atau nomor HP'], ['phone', 'Aplikasi Android di perangkat lain ikut keluar'], ['lock', 'Jangan beri tahu password kepada siapa pun, termasuk HR']] as [$icon, $text])
                                        <li class="flex items-center gap-3"><span class="flex size-9 shrink-0 items-center justify-center rounded-full bg-white/12 ring-1 ring-white/20 backdrop-blur"><x-icon :name="$icon" class="size-[18px]" /></span>{{ $text }}</li>
                                    @endforeach
                                </ul>
                            @endif
                        </div>
                    @endforeach
                </div>
            </div>
            <section class="rise px-6 py-6 sm:px-10 md:py-9" style="--i: 6">
                {{ $slot }}
            </section>
        </div>
        <p class="relative z-10 mt-10 text-center text-xs text-muted">© {{ now()->year }} {{ rtrim($brand->company(), '.') }}.</p>
    </main>
</body>
</html>
