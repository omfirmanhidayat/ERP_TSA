@php
    $dateRange = isset($from, $to) ? ['from' => $from, 'to' => $to] : [];
@endphp
<nav class="tabs panel mb-3" aria-label="Aset Accounting">
    @foreach (\App\Http\Controllers\AccountingController::ASSET_TABS as $key => $label)
        <a class="tab" href="{{ route('accounting.section', ['fixed-assets', ...$dateRange, 'tab' => $key]) }}" @if ($current === $key) aria-current="true" @endif>{{ $label }}</a>
    @endforeach
    @can('asset.view')
        <a class="tab" href="{{ route('accounting.assets.disposals', $dateRange) }}" @if ($current === 'disposals') aria-current="true" @endif>Asset Disposal</a>
    @endcan
</nav>
