@php
    use App\Services\AccountingAssetBridge;
    use App\Services\AccountingEntryTemplates;

    $user = auth()->user();
    $actions = [];

    if ($section === 'fixed-assets') {
        $actionLabel = 'Catat aset tetap';
        if ($user->can('asset.view') && app(AccountingAssetBridge::class)->enabled()) {
            if ($user->can('asset.transactions.in.record')) {
                $actions['Catat pembelian aset di Modul Aset'] = route('asset.transactions.create', ['type' => 'in', 'reason' => 'purchase']);
                $actions['Catat hibah aset di Modul Aset'] = route('asset.transactions.create', ['type' => 'in', 'reason' => 'grant']);
            }
            if ($user->can('accounting.adjustments.edit')) {
                $actions['Posting atau tautkan perolehan'] = route('accounting.section', ['fixed-assets', ...$period, 'tab' => 'acquisitions']);
                $actions['Posting penyusutan'] = route('accounting.section', ['fixed-assets', ...$period, 'tab' => 'depreciation']);
            }
        }
    } elseif ($user->can($createForm[1])) {
        $actionLabel = $createForm[0];
        foreach (AccountingEntryTemplates::PRESETS[$section] as $key => [$label]) {
            $actions[$label] = route('accounting.create', [$section, ...$filters, 'preset' => $key]);
        }
    }
@endphp
@include('accounting::record-menu', ['label' => $actionLabel ?? null, 'actions' => $actions])
