@php
    $invoice = $document->kind === 'invoice';
    $title = $invoice ? 'Invoice' : 'Tagihan supplier';
    $money = fn ($amount) => 'Rp '.number_format((float) $amount, 0, ',', '.');
    $total = $document->amount + $document->tax;
    $balance = $total - $document->paid;
    $date = fn ($value) => \Carbon\CarbonImmutable::parse($value)->translatedFormat('j F Y');
    $back = route('accounting.section', $invoice ? 'invoicing' : 'payables');
@endphp
<x-layouts.app :title="$title.' '.$document->number">
    <div class="no-print mx-auto mb-4 flex max-w-3xl items-center justify-between gap-3">
        <a href="{{ $back }}" class="inline-flex items-center gap-1 text-[13px] font-medium text-muted hover:text-ink">
            <x-icon name="left" class="size-4" />{{ $invoice ? 'Invoicing' : 'Accounts Payable' }}
        </a>
        <button type="button" class="btn" onclick="window.print()"><x-icon name="printer" class="size-4" />Cetak</button>
    </div>
    <article class="panel print-sheet accounting-print mx-auto max-w-3xl text-[13px]">
        @include('accounting::print-letterhead', [
            'heading' => $title,
            'number' => $document->number,
            'exampleDocument' => (bool) $document->is_simulation,
            'dataNotice' => $document->is_simulation ? 'Dokumen contoh' : null,
            'status' => $balance === 0 ? 'Lunas' : ($document->paid > 0 ? 'Dibayar sebagian' : 'Terbuka'),
        ])

        <dl class="grid gap-x-8 gap-y-2 border-b border-line-2 p-5 sm:grid-cols-2 sm:px-8">
            @foreach (array_filter([
                ($invoice ? 'Pelanggan' : 'Supplier') => $document->party,
                'Tanggal' => $date($document->date),
                'Jatuh tempo' => $date($document->due_date),
                'Referensi' => $document->reference,
            ]) as $label => $value)
                <div class="flex gap-3"><dt class="w-24 shrink-0 text-muted">{{ $label }}</dt><dd class="min-w-0 font-medium">{{ $value }}</dd></div>
            @endforeach
        </dl>

        <div class="table-wrap">
            <table class="table">
                <thead><tr><th scope="col">Rincian</th><th scope="col" class="text-right">Nominal</th></tr></thead>
                <tbody>
                    <tr><td>{{ $document->description }}</td><td class="num text-right">{{ $money($document->amount) }}</td></tr>
                    <tr><td>Pajak</td><td class="num text-right">{{ $money($document->tax) }}</td></tr>
                    <tr class="font-semibold"><td>Total</td><td class="num text-right">{{ $money($total) }}</td></tr>
                    <tr><td>Sudah dilunasi</td><td class="num text-right">{{ $money($document->paid) }}</td></tr>
                </tbody>
            </table>
        </div>
        <p class="accounting-print-total num flex items-baseline justify-between gap-4 border-t border-line-2 bg-fiber-soft px-5 py-4 sm:px-8">
            <span class="font-semibold">Sisa tagihan</span><b class="text-xl">{{ $money($balance) }}</b>
        </p>
    </article>
</x-layouts.app>
