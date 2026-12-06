@props(['name', 'value' => null, 'per' => null])
<div class="relative">
    <span class="pointer-events-none absolute inset-y-0 left-3 flex items-center text-sm text-muted">Rp</span>
    <input id="{{ $name }}" name="{{ $name }}" type="text" inputmode="numeric" data-money value="{{ old($name, $value === null || $value === '' ? '' : (int) $value) }}" @error($name) aria-invalid="true" @enderror {{ $attributes->merge(['class' => 'input num pl-9']) }}>
</div>
