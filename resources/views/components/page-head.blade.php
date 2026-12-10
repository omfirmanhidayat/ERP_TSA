@props(['title', 'back' => null, 'backLabel' => null, 'meta' => null])
<div class="mb-5 flex flex-wrap items-end justify-between gap-x-6 gap-y-3">
    <div class="min-w-0">
        @if ($back)<a href="{{ $back }}" class="mb-1 inline-flex items-center gap-1 text-sm text-fiber-ink hover:underline"><x-icon name="left" class="size-4" />{{ $backLabel }}</a>@endif
        <h1 class="font-display text-[22px] leading-tight font-normal tracking-[-0.56px] sm:text-[28px]">{{ $title }}</h1>
        @if ($meta)<p class="mt-1 max-w-3xl text-sm text-muted">{{ $meta }}</p>@endif
    </div>
    @if (trim($slot))<div class="flex w-full flex-wrap items-center gap-2 sm:w-auto">{{ $slot }}</div>@endif
</div>
