<header class="accounting-letterhead flex flex-wrap items-start justify-between gap-4 border-b-2 border-navy p-5 sm:px-8">
    <div class="flex min-w-0 items-center gap-4">
        <x-brand-logo :height="40" />
        <div>
            <p class="font-bold">{{ ($exampleDocument ?? false) ? 'PT Contoh Jaringan Nusantara' : $brand->company() }}</p>
            @if (! ($exampleDocument ?? false) && $brand->contactLine())
                <p class="text-xs text-muted">{{ $brand->contactLine() }}</p>
            @endif
            <h1 class="text-[13px] text-muted">{{ $heading }}</h1>
        </div>
    </div>
    @if (isset($dataNotice) || isset($number))
        <div class="text-right text-[13px]">
            @if (isset($number))<p class="num font-bold">{{ $number }}</p>@endif
            @if (isset($dataNotice))<p class="font-semibold text-fiber-ink">{{ $dataNotice }}</p>@endif
            @if (isset($status))<p class="text-muted">{{ $status }}</p>@endif
        </div>
    @endif
</header>
