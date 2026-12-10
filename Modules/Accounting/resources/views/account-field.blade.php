<div class="min-w-0">
    <label class="label" for="{{ $inputId ?? $field }}">{{ $label }}</label>
    <select class="input" id="{{ $inputId ?? $field }}" name="{{ $field }}" required>
        <option value="">Pilih akun</option>
        @foreach ($choices as $choice)
            <option value="{{ $choice->id }}" @selected((int) old($field, $default ?? null) === (int) $choice->id)>{{ $choice->code }} · {{ $choice->name }}</option>
        @endforeach
    </select>
    @error($field)<p class="error">{{ $message }}</p>@enderror
</div>
