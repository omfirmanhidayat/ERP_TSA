@props(['name', 'value' => null, 'per' => null, 'id' => null])
@php
    $key = str_replace(['[', ']'], ['.', ''], $name);
    $resolved = old($key, $value === null || $value === '' ? '' : (int) $value);
@endphp
<div class="relative">
    <span class="pointer-events-none absolute inset-y-0 left-3 flex items-center text-sm text-muted">Rp</span>
    <input id="{{ $id ?? $name }}" name="{{ $name }}" type="text" inputmode="numeric" data-money value="{{ is_scalar($resolved) ? $resolved : '' }}" @error($key) aria-invalid="true" @enderror {{ $attributes->merge(['class' => 'input num pl-9']) }}>
</div>
