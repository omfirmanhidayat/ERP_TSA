@props(['minutes' => null])
@if ($minutes !== null)
    {{ intdiv($minutes, 60) }} j {{ str_pad((string) ($minutes % 60), 2, '0', STR_PAD_LEFT) }} m
@else
    <span class="text-muted">–</span>
@endif
