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
<body>
    <main class="grid min-h-dvh lg:grid-cols-[minmax(0,1.12fr)_minmax(0,1fr)]">
        <section class="guest-grid relative flex flex-col px-6 py-8 sm:px-12 lg:px-16 lg:py-14">
            <div class="flex items-center gap-3.5">
                <x-brand-logo :height="40" />
                <span class="text-[15px] font-semibold tracking-[-0.224px]">{{ $brand->company() }}</span>
                <x-theme-switch class="ml-auto" compact />
            </div>
            <div class="my-auto hidden py-16 lg:block">
                <h1 class="font-display text-[50px] leading-[1.55] font-normal tracking-normal text-headline">{{ $brand->appName() }}</h1>
                @if ($brand->tagline())<p class="mt-2 max-w-xl font-display text-[22px] leading-snug font-normal">{{ $brand->taglineHtml() }}</p>@endif
                <p class="mt-5 max-w-xl text-[17px] leading-relaxed text-muted">{{ $brand->loginDescription() }}</p>
                <ul class="mt-10 grid gap-5 text-base font-medium">
                    @foreach ($brand->lines('login_features') as $text)
                        <li class="flex items-center gap-4"><span class="flex size-11 items-center justify-center rounded-full border border-line/70 bg-pill/70 text-fiber-ink backdrop-blur"><x-icon :name="['pin', 'check', 'box', 'users', 'wallet', 'report'][$loop->index % 6]" class="size-5" /></span>{{ $text }}</li>
                    @endforeach
                </ul>
            </div>
            <p class="hidden text-[13px] text-muted lg:block">© {{ now()->year }} {{ rtrim($brand->company(), '.') }}.</p>
        </section>
        <section class="flex items-start justify-center px-4 pt-2 pb-10 sm:px-8 lg:items-center lg:py-12">
            <div class="panel w-full max-w-[28rem] rounded-3xl! p-7 sm:p-10">
                <div class="mb-7 flex items-center gap-3">
                    <x-brand-logo :height="28" />
                    <span class="min-w-0"><span class="block font-display text-[21px] leading-tight font-normal">{{ $brand->appName() }}</span>@if ($brand->tagline())<span class="block text-xs leading-snug text-muted">{{ $brand->tagline() }}</span>@endif</span>
                </div>
                {{ $slot }}
            </div>
        </section>
    </main>
</body>
</html>
