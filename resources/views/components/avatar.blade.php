@props(['employee'])
@if ($employee->photo_path)
    <img src="{{ route('employees.photo', ['employee' => $employee->id, 'v' => substr(md5($employee->photo_path), 0, 8)]) }}" alt="" loading="lazy" {{ $attributes->merge(['class' => 'inline-block size-8 shrink-0 rounded-full bg-fiber-soft object-cover']) }}>
@else
    <span {{ $attributes->merge(['class' => 'inline-flex size-8 shrink-0 items-center justify-center rounded-full bg-fiber-soft text-[11px] font-bold text-navy-2']) }} aria-hidden="true">{{ $employee->initials() }}</span>
@endif
