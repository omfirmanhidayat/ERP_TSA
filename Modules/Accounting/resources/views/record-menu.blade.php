@if ($actions)
    <details data-menu class="relative max-w-full">
        <summary class="btn btn-primary">
            <x-icon name="plus" class="size-4 shrink-0" />
            <span>{{ $label }}</span>
            <x-icon name="down" class="size-4 shrink-0" />
        </summary>
        <div class="absolute left-0 z-20 mt-1 w-72 max-w-[calc(100vw-2rem)] rounded-lg border border-line bg-surface p-1.5 shadow-lg shadow-navy/10 sm:right-0 sm:left-auto">
            @foreach ($actions as $action => $url)
                <a href="{{ $url }}" class="block rounded-md px-3 py-2 text-sm font-medium hover:bg-mist focus-visible:bg-mist">{{ $action }}</a>
            @endforeach
        </div>
    </details>
@endif
