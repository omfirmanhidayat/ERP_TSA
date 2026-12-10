@php
    use App\Services\AccountingEntryTemplates;
    [, $summary, $links] = AccountingEntryTemplates::MENUS[$section];
@endphp

<section class="panel mb-4 flex flex-wrap items-center justify-between gap-3 p-4">
    <p class="text-sm text-muted">{{ $summary }}</p>
    <div class="flex flex-wrap gap-2">
        @foreach ($links as $destination => $link)
            <a class="btn" href="{{ route('accounting.section', $destination) }}">{{ $link }}</a>
        @endforeach
    </div>
</section>

@include('accounting::entries-history')
