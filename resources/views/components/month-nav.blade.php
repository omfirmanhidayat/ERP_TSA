@props(['month', 'route', 'params' => [], 'max' => null])
@php
    /** The latest month that may be opened; this month unless the page allows a later one. */
    $latest = $max ?? today()->startOfMonth();
    $next = $month->addMonth();
@endphp
<form method="GET" action="{{ route($route, $params) }}" data-filter class="flex items-center gap-1.5">
    @foreach (request()->except(['month', 'page', ...array_keys($params)]) as $key => $value)@if (is_string($value) && $value !== '')<input type="hidden" name="{{ $key }}" value="{{ $value }}">@endif @endforeach
    <a class="btn-icon" href="{{ route($route, [...$params, ...request()->except('page'), 'month' => $month->subMonth()->format('Y-m')]) }}" aria-label="Bulan sebelumnya"><x-icon name="left" /></a>
    <input type="month" name="month" value="{{ $month->format('Y-m') }}" max="{{ $latest->format('Y-m') }}" aria-label="Bulan" class="input input-sm w-44">
    @if ($next->greaterThan($latest))<span class="btn-icon pointer-events-none opacity-40"><x-icon name="right" /></span>@else<a class="btn-icon" href="{{ route($route, [...$params, ...request()->except('page'), 'month' => $next->format('Y-m')]) }}" aria-label="Bulan berikutnya"><x-icon name="right" /></a>@endif
</form>
