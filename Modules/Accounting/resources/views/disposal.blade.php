@php
    use App\Services\AccountingAssetDisposal;
    $money = fn ($amount) => 'Rp '.number_format($amount, 0, ',', '.');
    $proceeds = AccountingAssetDisposal::proceeds($source);
    $book = AccountingAssetDisposal::bookValue($source);
    $difference = $proceeds - $book;
    $date = $source->transacted_on->toDateString();
    $sale = $source->reason === 'sale';
@endphp

<x-layouts.app :title="'Pelepasan '.$source->number">
    <x-page-head :title="$sale ? 'Penjualan aset' : 'Penghapusan aset'" :meta="$source->number.' · '.$source->transacted_on->translatedFormat('j F Y')" :back="route('accounting.assets.disposals')" back-label="Asset Disposal">
        <a class="btn" href="{{ route('asset.transactions.show', $source) }}">Buka dokumen sumber</a>
    </x-page-head>
    <div class="grid grid-cols-1 gap-3 lg:grid-cols-[minmax(0,1fr)_22rem]">
        <section class="panel min-w-0 self-start">
            <div class="panel-head"><h2 class="panel-title">Aset yang dilepas</h2><span class="text-sm text-muted">{{ $source->lines->count() }} unit</span></div>
            <div class="table-wrap">
                <table class="table">
                    <thead><tr><th>Aset</th><th class="text-right">Harga perolehan</th><th class="text-right">Nilai buku saat pelepasan</th></tr></thead>
                    <tbody>
                        @foreach ($source->lines as $line)
                            <tr>
                                <td><a class="link font-semibold" href="{{ route('asset.assets.show', $line->asset) }}">{{ $line->asset->asset_tag }}</a><span class="block text-xs text-muted">{{ $line->asset->item->name }}</span></td>
                                <td class="num text-right whitespace-nowrap">{{ $money($line->asset->acquisition_cost) }}</td>
                                <td class="num text-right whitespace-nowrap">{{ $money(round($line->value_before)) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>
        <section class="panel min-w-0 self-start">
            <div class="panel-head"><h2 class="panel-title">Ringkasan pelepasan</h2></div>
            <dl class="grid gap-3 p-4 text-sm">
                @foreach ([
                    'Cabang' => $source->branch?->name,
                    'Pembeli' => $sale ? $source->counterparty : null,
                    'Harga jual' => $sale ? $money($proceeds) : null,
                    'Nilai buku' => $money($book),
                ] as $label => $value)
                    @if ($value !== null)
                        <div class="flex items-baseline justify-between gap-2"><dt class="text-muted">{{ $label }}</dt><dd class="num text-right font-medium">{{ $value }}</dd></div>
                    @endif
                @endforeach
                <div class="flex justify-between gap-2 border-t border-line-2 pt-3 font-semibold">
                    <dt>{{ $difference >= 0 ? 'Laba pelepasan' : 'Rugi pelepasan' }}</dt>
                    <dd @class(['num', 'text-ok' => $difference > 0, 'text-danger' => $difference < 0])>{{ $money(abs($difference)) }}</dd>
                </div>
            </dl>
            <div class="border-t border-line-2 p-4">
                @if ($posting)
                    @if ($posting->journal_id)
                        <a class="link" href="{{ route('accounting.section', ['ledger', 'from' => $date, 'to' => $date, 'search' => $source->number]) }}">Lihat jurnal #{{ $posting->journal_id }}</a>
                    @else
                        <p class="text-sm text-ok">Selesai · tanpa nilai jurnal</p>
                    @endif
                @else
                    <p class="text-xs text-muted">Posting pelepasan memakai perolehan dan akumulasi penyusutan yang sudah terhubung di Accounting.</p>
                    @can('accounting.adjustments.edit')
                        <form method="POST" action="{{ route('accounting.assets.disposals.post', $source) }}" class="mt-3 grid gap-3" data-confirm="Posting pelepasan aset ini ke buku besar?">
                            @csrf
                            @if ($proceeds > 0)
                                @include('accounting::account-field', ['field' => 'proceeds_account', 'label' => 'Akun penerimaan hasil penjualan', 'choices' => $proceedsAccounts])
                            @endif
                            <button class="btn btn-primary justify-center">Posting pelepasan</button>
                        </form>
                    @endcan
                @endif
            </div>
        </section>
    </div>
</x-layouts.app>
