@props(['status', 'dot' => false])
@php
    $dots = [
        'available' => 'bg-as-available', 'assigned' => 'bg-as-assigned', 'in_transit' => 'bg-as-in_transit', 'maintenance' => 'bg-as-maintenance',
        'loaned' => 'bg-as-loaned', 'lost' => 'bg-as-lost', 'disposed' => 'bg-as-disposed',
    ];
@endphp
@if ($dot)
    <span {{ $attributes->merge(['class' => 'inline-block size-2 shrink-0 rounded-full '.($dots[$status] ?? 'bg-st-idle')]) }}></span>
@else
    <span {{ $attributes->merge(['class' => 'inline-flex items-center gap-1.5 whitespace-nowrap']) }}><span class="size-2 shrink-0 rounded-full {{ $dots[$status] ?? 'bg-st-idle' }}"></span>{{ App\Models\Asset::STATUSES[$status] ?? $status }}</span>
@endif
