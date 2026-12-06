@props(['height' => 40])
{{-- The company logo as set in the superuser portal: a light and a dark version that follow the theme, or one uploaded logo on a white plate in dark mode. --}}
@if ($brand->needsPlateOnDark())
    <img {{ $attributes->class('logo w-auto max-w-40 object-contain') }} src="{{ $brand->logoUrl() }}" style="height: {{ $height }}px" alt="">
@else
    <img {{ $attributes->class('logo logo-light w-auto max-w-40 object-contain') }} src="{{ $brand->logoUrl() }}" style="height: {{ $height }}px" alt=""><img {{ $attributes->class('logo logo-dark w-auto max-w-40 object-contain') }} src="{{ $brand->logoUrl(dark: true) }}" style="height: {{ $height }}px" alt="">
@endif
