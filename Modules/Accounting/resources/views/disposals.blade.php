@php
    use App\Services\AccountingAssetDisposal;
    $money = fn ($amount) => 'Rp '.number_format($amount, 0, ',', '.');
    $actions = [];
    foreach (AccountingAssetDisposal::REASONS as $key => $label) {
        if (auth()->user()->can('accounting.adjustments.edit')) {
            $actions['Posting '.mb_strtolower($label)] = route('accounting.assets.disposals', ['from' => $from, 'to' => $to, 'reason' => $key]);
        }
        if (auth()->user()->can('asset.transactions.out.record')) {
            $actions['Catat '.mb_strtolower($label).' di Modul Aset'] = route('asset.transactions.create', ['type' => 'out', 'reason' => $key]);
        }
    }
@endphp
<x-layouts.app title="Asset Disposal">
    <x-page-head title="Asset Disposal" meta="Posting penjualan dan penghapusan aset dari dokumen yang sudah dicatat di Modul Aset.">
        <a class="btn" href="{{ route('asset.transactions.index', 'out') }}">Aset keluar di Modul Aset</a>
        @include('accounting::record-menu', ['label' => 'Catat pelepasan aset', 'actions' => $actions])
    </x-page-head>
    @include('accounting::asset-nav', ['current' => 'disposals'])
    @if ($reason)
        <p class="mb-3 text-sm text-muted">Pilih dokumen {{ mb_strtolower(AccountingAssetDisposal::REASONS[$reason]) }} di bawah untuk membuka formulir posting.</p>
    @endif
    <section class="panel">
        <form method="GET" class="flex flex-wrap items-end gap-3 border-b border-line-2 p-4">
            <x-field name="from" label="Dari tanggal pelepasan"><x-input name="from" type="date" :value="$from" required /></x-field>
            <x-field name="to" label="Sampai tanggal pelepasan"><x-input name="to" type="date" :value="$to" :min="$from" required /></x-field>
            <x-field name="reason" label="Jenis pelepasan"><x-select name="reason" :value="$reason" :options="AccountingAssetDisposal::REASONS" empty="Semua pelepasan" /></x-field>
            <button class="btn">Tampilkan</button>
        </form>
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>Dokumen aset</th><th>Transaksi</th><th class="text-right">Nilai buku</th><th class="text-right">Hasil penjualan</th><th class="text-right">Laba / rugi</th><th>Status Accounting</th></tr></thead>
                <tbody>
                    @forelse ($disposals as $source)
                        @php
                            $proceeds = AccountingAssetDisposal::proceeds($source);
                            $book = AccountingAssetDisposal::bookValue($source);
                            $difference = $proceeds - $book;
                        @endphp
                        <tr>
                            <td><a class="link font-semibold" href="{{ route('accounting.assets.disposals.show', $source->id) }}">{{ $source->number }}</a><span class="block text-xs text-muted">{{ $source->transacted_on->translatedFormat('j M Y') }} · {{ $source->lines->count() }} unit</span></td>
                            <td>{{ AccountingAssetDisposal::REASONS[$source->reason] }}<span class="block text-xs text-muted">{{ $source->branch?->name }}</span></td>
                            <td class="num text-right whitespace-nowrap">{{ $money($book) }}</td>
                            <td class="num text-right whitespace-nowrap">{{ $money($proceeds) }}</td>
                            <td @class(['num text-right whitespace-nowrap', 'text-danger' => $difference < 0, 'text-ok' => $difference > 0])>{{ $money($difference) }}</td>
                            <td>{{ $source->posting_id ? ($source->journal_id ? 'Jurnal #'.$source->journal_id : 'Selesai · tanpa nilai jurnal') : 'Belum diposting' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="text-muted">Belum ada dokumen penjualan atau penghapusan aset pada periode ini.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="p-3">{{ $disposals->links() }}</div>
    </section>
</x-layouts.app>
