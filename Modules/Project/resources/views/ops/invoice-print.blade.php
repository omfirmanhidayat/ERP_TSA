@php
    use App\Services\ProjectOrders;

    $date = fn ($value) => $value ? \Carbon\CarbonImmutable::parse($value)->translatedFormat('j F Y') : '—';
    $rupiah = fn ($value) => 'Rp'.number_format((int) $value, 0, ',', '.');
@endphp
<x-layouts.app :title="'Invoice '.$invoice->number">
    <div class="no-print mx-auto mb-4 flex max-w-3xl items-center justify-between gap-3">
        <a href="{{ route('project.show', [$project, 'tab' => 'billing', 'invoice' => $invoice->id]) }}" class="inline-flex items-center gap-1 text-[13px] font-medium text-muted hover:text-ink"><x-icon name="left" class="size-4" />Penagihan</a>
        <button type="button" class="btn" onclick="window.print()"><x-icon name="printer" class="size-4" />Cetak</button>
    </div>
    <article class="panel print-sheet accounting-print mx-auto max-w-3xl text-[13px]">
        @include('accounting::print-letterhead', ['heading' => 'Invoice', 'number' => $invoice->number])
        <dl class="grid gap-1.5 p-5 sm:grid-cols-2 sm:px-8">
            <div class="flex gap-3"><dt class="w-28 shrink-0 text-muted">Kepada</dt><dd class="font-medium">{{ $project->displayedClient() ?? '—' }}</dd></div>
            <div class="flex gap-3"><dt class="w-28 shrink-0 text-muted">Tanggal</dt><dd>{{ $date($invoice->issued_on) }}</dd></div>
            <div class="flex gap-3"><dt class="w-28 shrink-0 text-muted">Project</dt><dd>{{ $project->code }} · {{ $project->name }}</dd></div>
            <div class="flex gap-3"><dt class="w-28 shrink-0 text-muted">Jatuh tempo</dt><dd>{{ $date($invoice->due_on) }}</dd></div>
            @if ($invoice->period_start)<div class="flex gap-3"><dt class="w-28 shrink-0 text-muted">Periode</dt><dd>{{ $date($invoice->period_start) }} – {{ $date($invoice->period_end) }}</dd></div>@endif
            @if ($invoice->tax_invoice_number)<div class="flex gap-3"><dt class="w-28 shrink-0 text-muted">Faktur pajak</dt><dd class="num">{{ $invoice->tax_invoice_number }}</dd></div>@endif
        </dl>
        <div class="table-wrap"><table class="table">
            <thead><tr><th>Uraian</th><th class="text-right">Jumlah</th><th class="text-right">Nilai</th></tr></thead>
            <tbody>
                @foreach ($lines as $line)
                    <tr><td>{{ $line['label'] }}</td><td class="num text-right">{{ number_format((int) $line['quantity'], 0, ',', '.') }}</td><td class="num text-right">{{ $rupiah($line['amount']) }}</td></tr>
                @endforeach
            </tbody>
            <tfoot>
                <tr><th colspan="2" class="text-right">Jumlah</th><th class="num text-right">{{ $rupiah($invoice->gross) }}</th></tr>
                @if ($invoice->penalty)<tr><th colspan="2" class="text-right">{{ $invoice->billing_model === 'per_term' ? 'Retensi' : 'Denda / penalti' }}</th><th class="num text-right">−{{ $rupiah($invoice->penalty) }}</th></tr>@endif
                <tr><th colspan="2" class="text-right">Total tagihan</th><th class="num text-right">{{ $rupiah($invoice->net) }}</th></tr>
            </tfoot>
        </table></div>
        <p class="px-5 py-3 text-xs text-muted sm:px-8">Model penagihan: {{ ProjectOrders::BILLING_MODELS[$invoice->billing_model] ?? $invoice->billing_model }}. Belum termasuk PPN bila dikenakan sesuai faktur pajak.</p>
    </article>
</x-layouts.app>
