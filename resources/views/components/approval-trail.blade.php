@props(['trail'])
@php
    $current = collect($trail)->search(fn (array $layer) => $layer['state'] === 'waiting');
    $last = collect($trail)->last(fn (array $layer) => in_array($layer['state'], ['approved', 'rejected'], true));
@endphp
@if ($current !== false)
    <span class="block text-xs text-muted">{{ $trail[$current]['who'] }}@if (count($trail) > 1), lapis {{ $current + 1 }} dari {{ count($trail) }}@endif</span>
@elseif ($last)
    <span class="block text-xs text-muted">{{ $last['label'] === 'Otomatis' ? 'Otomatis oleh sistem' : $last['who'] }}</span>
@endif
