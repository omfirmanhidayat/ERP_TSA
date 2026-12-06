@props(['status'])
@php
    [$label, $color] = match ($status) {
        'approved' => ['Disetujui', 'text-ok'],
        'fulfilled' => ['Diserahkan', 'text-ok'],
        'rejected' => ['Ditolak', 'text-danger'],
        'cancelled' => ['Dibatalkan', 'text-muted'],
        'pending', 'submitted' => ['Menunggu', 'text-amber-ink'],
        default => [ucfirst(str_replace('_', ' ', $status)), 'text-muted'],
    };
@endphp
<span {{ $attributes->merge(['class' => 'font-semibold whitespace-nowrap '.$color]) }}>{{ $label }}</span>
