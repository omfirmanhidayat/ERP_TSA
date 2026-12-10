@props(['name', 'options' => [], 'value' => null, 'empty' => null, 'id' => null])
<select id="{{ $id ?? $name }}" name="{{ $name }}" @error($name) aria-invalid="true" @enderror {{ $attributes->merge(['class' => 'input']) }}>
    @if ($empty !== null)<option value="">{{ $empty }}</option>@endif
    @foreach ($options as $key => $text)
        <option value="{{ $key }}" @selected((string) old($name, $value) === (string) $key)>{{ $text }}</option>
    @endforeach
</select>
