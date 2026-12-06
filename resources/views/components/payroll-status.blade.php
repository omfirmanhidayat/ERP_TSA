@props(['status'])
@php
    $color = ['draft' => 'text-muted', 'calculated' => 'text-amber-ink', 'approved' => 'text-fiber', 'paid' => 'text-ok'][$status] ?? 'text-muted';
@endphp
<span {{ $attributes->merge(['class' => 'font-semibold whitespace-nowrap '.$color]) }}>{{ App\Models\PayrollPeriod::STATUSES[$status] ?? ucfirst($status) }}</span>
