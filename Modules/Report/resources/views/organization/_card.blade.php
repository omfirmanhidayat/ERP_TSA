{{-- One box of the organization chart: role in capitals, a white strip, and a photo or badge on the right. --}}
@php
    $rank = min(max((int) ($rank ?? 7), 1), 7);
    $person ??= null;
@endphp
<div @class(['org-card', 'org-r'.$rank, 'org-has-children' => $children]) title="{{ $tooltip ?? '' }}">
    <div class="org-text">
        <p class="org-role">{{ $role }}</p>
        @if ($href ?? null)
            <a href="{{ $href }}" class="org-name hover:underline">{{ $name }}</a>
        @else
            <span class="org-name">{{ $name }}</span>
        @endif
        @if ($note ?? null)<span class="org-note">{{ $note }}</span>@endif
    </div>
    <div class="org-photo">
        @if ($badge ?? null)
            <span class="org-initials org-badge"><b>{{ $badge }}</b>@if ($badgeNote ?? null)<small>{{ $badgeNote }}</small>@endif</span>
        @elseif ($person?->photo_path)
            <img src="{{ route('employees.photo', ['employee' => $person->id, 'v' => substr(md5($person->photo_path), 0, 8)]) }}" alt="Foto {{ $person->full_name }}" loading="lazy">
        @else
            <span class="org-initials" aria-hidden="true">{{ $initials ?? $person?->initials() ?? '–' }}</span>
        @endif
    </div>
</div>
