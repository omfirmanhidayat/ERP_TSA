@props(['name', 'value' => null, 'type' => 'text'])
<input id="{{ $name }}" name="{{ $name }}" type="{{ $type }}" value="{{ $type === 'password' ? '' : old($name, $value) }}" @error($name) aria-invalid="true" @enderror {{ $attributes->merge(['class' => 'input']) }}>
