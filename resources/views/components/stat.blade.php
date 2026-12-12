@props(['label', 'icon', 'value', 'prefix' => null, 'suffix' => null, 'href' => null, 'order' => 0, 'alert' => false, 'side' => null])
@php
    $tag = $href ? 'a' : 'div';
    $masked = $prefix === 'Rp' && ! \App\Services\AmountVisibility::visible();
    $shown = $masked ? \App\Services\AmountVisibility::MASK : rtrim(rtrim(number_format((float) $value, 1, ',', '.'), '0'), ',');
@endphp
<{{ $tag }} @if ($href) href="{{ $href }}" @endif style="--i: {{ $order }}" @class(['panel rise block px-4 py-3', 'transition-[border-color,translate] hover:-translate-y-0.5 hover:border-fiber/50' => $href])>
    <span class="flex items-center justify-between gap-2 text-[13px] text-muted"><span class="truncate">{{ $label }}</span><x-icon :name="$icon" @class(['size-4', 'text-amber-ink' => $alert, 'text-fiber' => ! $alert]) /></span>
    <span class="mt-1 flex items-end justify-between gap-3">
        <span class="min-w-0 flex-1">
            <span class="num block text-2xl leading-8 font-bold tracking-tight whitespace-nowrap">@if ($prefix)<span class="mr-1 text-sm font-semibold text-muted">{{ $prefix }}</span>@endif<span @unless ($masked) data-count @endunless>{{ $shown }}</span>@if ($suffix && ! $masked)<span class="ml-1 text-sm font-semibold text-muted">{{ $suffix }}</span>@endif</span>
            <span class="num block truncate text-xs leading-4 text-muted">{!! \App\Services\AmountVisibility::maskHtml((string) $slot) !!}</span>
        </span>
        @if ($side)<span class="hidden shrink-0 sm:block">{{ $side }}</span>@endif
    </span>
</{{ $tag }}>
