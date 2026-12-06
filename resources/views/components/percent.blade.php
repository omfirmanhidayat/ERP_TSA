@props(['name', 'value' => null])
<div class="relative">
    <input id="{{ $name }}" name="{{ $name }}" type="number" min="0" max="100" step="0.01" required value="{{ old($name, $value) }}" @error($name) aria-invalid="true" @enderror {{ $attributes->merge(['class' => 'input num pr-9']) }}>
    <span class="pointer-events-none absolute inset-y-0 right-3 flex items-center text-sm text-muted">%</span>
</div>
