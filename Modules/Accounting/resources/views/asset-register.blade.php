@php
    use App\Services\AccountingAssetBridge;
    use App\Services\AccountingEntryTemplates;
    $costAccounts = AccountingEntryTemplates::choices($accounts, ['fixed-cost']);
    $depreciationAccounts = AccountingEntryTemplates::choices($accounts, ['depreciation']);
    $expenseAccounts = AccountingEntryTemplates::choices($accounts, ['operating', 'cost-of-sales']);
    $grantAccounts = AccountingEntryTemplates::choices($accounts, ['capital', 'other-income']);
@endphp

@if ($assetTab !== 'register')
<section class="panel mb-4">
    <div class="panel-head">
        <h2 class="panel-title">{{ $assetTab === 'acquisitions' ? 'Perolehan dari Modul Aset' : 'Penyusutan dari Modul Aset' }}</h2>
        @if ($assetData)
            <a class="btn" href="{{ $assetTab === 'acquisitions' ? route('asset.transactions.index', 'in') : route('asset.depreciation') }}">Buka sumber di Modul Aset</a>
        @endif
    </div>
    @if ($assetData)
        <p class="border-b border-line-2 px-4 py-3 text-sm text-muted">
            @if ($assetTab === 'acquisitions')
                Untuk pembelian tempo atau perolehan yang sudah dicatat, tautkan baris debit dari <a class="link" href="{{ route('accounting.section', 'ledger') }}">General Ledger</a>.
            @else
                Posting nominal penyusutan yang sudah dicatat di Modul Aset ke akun beban dan akumulasi penyusutan.
            @endif
        </p>
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>Dokumen sumber</th><th>Aset / cabang</th><th>Jenis</th><th class="text-right">Nominal jurnal</th><th>Accounting</th></tr></thead>
                <tbody>
                    @forelse ($assetData['sources'] as $source)
                        @php
                            $depreciation = $source->transaction->type === 'depreciation';
                            $grant = $source->transaction->reason === 'grant';
                            $amount = AccountingAssetBridge::amount($source, $depreciation);
                        @endphp
                        <tr>
                            <td>
                                <a class="text-fiber-ink hover:underline" href="{{ route('asset.transactions.show', $source->transaction) }}">{{ $source->transaction->number }}</a>
                                <span class="block text-xs text-muted">{{ $source->transaction->transacted_on->translatedFormat('d M Y') }}</span>
                            </td>
                            <td>{{ $source->asset->asset_tag }} · {{ $source->asset->item->name }}<span class="block text-xs text-muted">{{ $source->branchAfter?->name }}</span></td>
                            <td>{{ $depreciation ? 'Penyusutan' : ($grant ? 'Hibah' : 'Perolehan') }}</td>
                            <td class="num text-right whitespace-nowrap">{{ $money($amount) }}</td>
                            <td>
                                @if ($source->accounting_journal)
                                    <span class="text-ok">Jurnal #{{ $source->accounting_journal }}</span>
                                    @if ($depreciation)
                                        @can('accounting.adjustments.edit')
                                            <form method="POST" action="{{ route('accounting.assets.reverse', $source) }}" class="mt-1" data-confirm="Buat jurnal pembalik untuk penyusutan ini?">
                                                @csrf
                                                <button class="btn">Balik jurnal Accounting</button>
                                            </form>
                                        @endcan
                                    @endif
                                @elseif ($amount < 1)
                                    <span class="text-muted">Di bawah Rp 1</span>
                                @else
                                    <span class="text-muted">Belum terhubung</span>
                                    @can('accounting.adjustments.edit')
                                        <details class="mt-1 min-w-56">
                                            <summary class="cursor-pointer text-fiber-ink">Posting dari sumber</summary>
                                            <form method="POST" action="{{ route('accounting.assets.post', $source) }}" class="my-2 grid gap-2" data-confirm="Posting nominal sumber ini ke buku besar?">
                                                @csrf
                                                @include('accounting::account-field', ['field' => 'debit_account', 'label' => 'Akun debit', 'inputId' => 'source-debit-'.$source->id, 'choices' => $depreciation ? $expenseAccounts : $costAccounts])
                                                @include('accounting::account-field', ['field' => 'credit_account', 'label' => 'Akun kredit', 'inputId' => 'source-credit-'.$source->id, 'choices' => $depreciation ? $depreciationAccounts : ($grant ? $grantAccounts : $cashAccounts)])
                                                <button class="btn btn-primary">Posting jurnal</button>
                                            </form>
                                        </details>
                                        @unless ($depreciation)
                                            <details class="mt-1 min-w-56">
                                                <summary class="cursor-pointer text-fiber-ink">Tautkan jurnal yang sudah ada</summary>
                                                <form method="POST" action="{{ route('accounting.assets.post', $source) }}" class="my-2 grid gap-2" data-confirm="Tautkan aset tanpa membuat jurnal baru?">
                                                    @csrf
                                                    <label class="text-sm">ID baris debit General Ledger<input type="number" class="input mt-1" name="existing_line" min="1" required></label>
                                                    <button class="btn">Tautkan</button>
                                                </form>
                                            </details>
                                        @endunless
                                    @endcan
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="text-muted">Belum ada perolehan atau penyusutan dari Modul Aset pada periode ini.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="p-3">{{ $assetData['sources']->links() }}</div>
    @else
        <p class="p-4 text-sm text-muted">Register tersedia saat Modul Aset aktif dan akun Anda memiliki akses melihatnya.</p>
    @endif
</section>
@elseif ($assetData)
    <section class="panel">
        <div class="panel-head">
            <h2 class="panel-title">Register aset perusahaan</h2>
            <a class="btn" href="{{ route('asset.assets.index') }}">Buka Modul Aset</a>
        </div>
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>Aset</th><th>Cabang</th><th>Status / umur manfaat</th><th class="text-right">Harga perolehan</th><th class="text-right">Akumulasi</th><th class="text-right">Nilai buku</th></tr></thead>
                <tbody>
                    @forelse ($assetData['register'] as $asset)
                        <tr>
                            <td><a class="text-fiber-ink hover:underline" href="{{ route('asset.assets.show', $asset) }}">{{ $asset->asset_tag }} · {{ $asset->item->name }}</a><span class="block text-xs text-muted">{{ $asset->item->category->name }} · {{ $asset->acquired_on->translatedFormat('d M Y') }}</span></td>
                            <td>{{ $asset->branch->name }}</td>
                            <td>{{ $asset->statusLabel() }} @if ($asset->depreciation_method !== 'none')<span class="block text-xs text-muted">{{ $asset->useful_life_months }} bulan</span>@endif</td>
                            <td class="num text-right whitespace-nowrap">{{ $money($asset->acquisition_cost) }}</td>
                            <td class="num text-right whitespace-nowrap">{{ $money($asset->accumulated_depreciation) }}</td>
                            <td class="num text-right whitespace-nowrap">{{ $money($asset->bookValue()) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="text-muted">Belum ada aset dalam register.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="p-3">{{ $assetData['register']->links() }}</div>
    </section>
@else
    <p class="panel p-4 text-sm text-muted">Register tersedia saat Modul Aset aktif dan akun Anda memiliki akses melihatnya.</p>
@endif
