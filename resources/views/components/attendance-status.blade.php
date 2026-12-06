@props(['status' => null])
@if ($status)
    <span {{ $attributes->merge(['class' => 'inline-flex items-center gap-2 whitespace-nowrap '.($status === App\Enums\AttendanceStatus::Absent ? 'font-semibold text-danger' : '')]) }}>
        <span class="size-2 shrink-0 rounded-full dot-{{ $status->value }}"></span>{{ $status->label() }}
    </span>
@else
    <span class="text-muted">–</span>
@endif
