@props(['name', 'label', 'hint' => null, 'optional' => false])
@php($key = str_replace(['[', ']'], ['.', ''], $name))
<div {{ $attributes }}>
    <label class="label" for="{{ $name }}">{{ $label }}@if ($optional) <span class="font-normal text-muted">(opsional)</span>@endif</label>
    {{ $slot }}
    @error($key)<p class="error">{{ $message }}</p>@else @if ($hint)<p class="hint">{{ $hint }}</p>@endif @enderror
</div>
