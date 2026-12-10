@props(['name', 'label', 'hint' => null, 'optional' => false, 'inputId' => null, 'requiredLabel' => false])
@php($key = str_replace(['[', ']'], ['.', ''], $name))
<div {{ $attributes }}>
    <label class="label" for="{{ $inputId ?? $name }}">{{ $label }}@if ($requiredLabel) <span aria-hidden="true" class="text-danger">*</span>@elseif ($optional) <span class="font-normal text-muted">(opsional)</span>@endif</label>
    {{ $slot }}
    @error($key)<p class="error">{{ $message }}</p>@else @if ($hint)<p class="hint">{{ $hint }}</p>@endif @enderror
</div>
