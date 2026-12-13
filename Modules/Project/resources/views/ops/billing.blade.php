@php
    use App\Services\ProjectClosing;
    use App\Services\ProjectOrders;

    $canBill = auth()->user()->can('project.billing.manage');
    $showAmounts = auth()->user()->can('project.amounts.view');
    $rupiah = fn ($value) => $showAmounts ? 'Rp'.number_format((int) $value, 0, ',', '.') : 'Rp •••';
    $date = fn ($value) => $value ? \Carbon\CarbonImmutable::parse($value)->translatedFormat('j M Y') : '—';
    $statusTone = ['draft' => 'bg-mist text-muted', 'sent' => 'bg-fiber-soft text-fiber-ink', 'paid' => 'bg-ok-soft text-ok', 'cancelled' => 'bg-mist text-muted line-through'];
    $documents = $current ? (json_decode((string) $current->documents, true) ?: []) : [];
    $lines = $current ? (json_decode((string) $current->lines, true) ?: []) : [];
@endphp
@foreach (['source', 'invoice'] as $key)
    @error($key)<p role="alert" class="panel mb-3 p-3 text-sm text-danger">{{ $message }}</p>@enderror
@endforeach
<section class="mb-3 grid grid-cols-2 gap-3 lg:grid-cols-4" aria-label="Ringkasan tagihan">
    <x-stat label="Belum dibayar" icon="receipt" prefix="Rp" :value="$showAmounts ? $totals['outstanding'] : 0" :order="0">Draf dan terkirim</x-stat>
    <x-stat label="Lewat jatuh tempo" icon="warn" prefix="Rp" :value="$showAmounts ? $totals['overdue'] : 0" :order="1" :alert="$totals['overdue'] > 0">Terkirim, belum lunas</x-stat>
    <x-stat label="Lunas" icon="check" prefix="Rp" :value="$showAmounts ? $totals['paid'] : 0" :order="2">Semua periode</x-stat>
    <x-stat label="Follow-up jatuh tempo" icon="bell" :value="$totals['followups']" :order="3" :alert="$totals['followups'] > 0">Jadwal follow-up hari ini atau lewat</x-stat>
</section>

<div class="panel">
    <div class="panel-head">
        <div><h2 class="panel-title">Tagihan</h2><p class="text-xs text-muted">Model {{ ProjectOrders::BILLING_MODELS[$model] }}: {{ match ($model) { 'flat_active' => 'pelanggan aktif × tarif flat − denda SLA', 'per_term' => 'persentase termin × nilai kontrak − retensi', default => 'order valid hasil rekon × harga satuan − denda' } }}.</p></div>
        @if ($canBill && $sources)<button type="button" class="btn btn-primary" data-open="invoice-dialog"><x-icon name="plus" class="size-4" />Buat tagihan</button>@endif
    </div>
    <div class="table-wrap"><table class="table">
        <thead><tr><th>Invoice</th><th>Periode</th><th class="text-right">Nilai</th><th>Jatuh tempo</th><th>Status</th></tr></thead>
        <tbody>
            @forelse ($invoices as $invoice)
                <tr @class(['bg-fiber-soft/40' => $current && $current->id === $invoice->id])>
                    <td><a class="num link font-semibold" href="{{ route('project.show', [$project, 'tab' => 'billing', 'invoice' => $invoice->id]) }}">{{ $invoice->number }}</a><span class="block text-xs text-muted">{{ $date($invoice->issued_on) }}{{ $invoice->tax_invoice_number ? ' · FP '.$invoice->tax_invoice_number : '' }}</span></td>
                    <td class="text-sm whitespace-nowrap">{{ $invoice->period_start ? $date($invoice->period_start).' – '.$date($invoice->period_end) : 'Termin' }}</td>
                    <td class="num text-right whitespace-nowrap">{{ $rupiah($invoice->net) }}@if ($invoice->penalty)<span class="block text-xs text-muted">Potongan {{ $rupiah($invoice->penalty) }}</span>@endif</td>
                    <td class="whitespace-nowrap">{{ $date($invoice->due_on) }}@if ($invoice->status === 'sent' && $invoice->due_on && $invoice->due_on < today()->toDateString())<span class="block text-xs font-semibold text-danger">Lewat jatuh tempo</span>@endif</td>
                    <td><span class="rounded-full px-2 py-0.5 text-xs font-semibold {{ $statusTone[$invoice->status] ?? '' }}">{{ ProjectClosing::INVOICE_STATUSES[$invoice->status] ?? $invoice->status }}</span></td>
                </tr>
            @empty
                <tr><td colspan="5" class="py-8! text-center text-muted">Belum ada tagihan. {{ $sources ? 'Buat dari rekon yang disepakati atau termin.' : ($model === 'per_term' ? 'Susun termin di tab Kontrak.' : 'Sepakati rekonsiliasi terlebih dahulu.') }}</td></tr>
            @endforelse
        </tbody>
    </table></div>
    @if ($invoices->hasPages())<div class="p-4">{{ $invoices->links() }}</div>@endif
</div>

@if ($current)
    <div class="mt-3 grid gap-3 lg:grid-cols-[minmax(0,1fr)_22rem]">
        <section class="panel min-w-0">
            <div class="panel-head">
                <div><h2 class="panel-title num">{{ $current->number }}</h2><p class="text-xs text-muted">{{ ProjectOrders::BILLING_MODELS[$current->billing_model] ?? $current->billing_model }} · {{ $date($current->issued_on) }}</p></div>
                <div class="flex gap-2">
                    <a class="btn" href="{{ route('project.invoices.print', [$project, $current->id]) }}"><x-icon name="printer" class="size-4" />Cetak</a>
                    @if ($canBill && $current->status === 'draft' && ! $accounting)
                        <form method="POST" action="{{ route('project.invoices.destroy', [$project, $current->id]) }}" data-confirm="Hapus tagihan {{ $current->number }}?">@csrf @method('DELETE')<button class="btn-icon" aria-label="Hapus tagihan"><x-icon name="trash" class="size-4" /></button></form>
                    @endif
                </div>
            </div>
            <div class="table-wrap"><table class="table">
                <thead><tr><th>Uraian</th><th class="text-right">Jumlah</th><th class="text-right">Nilai</th></tr></thead>
                <tbody>@foreach ($lines as $line)<tr><td>{{ $line['label'] }}</td><td class="num text-right">{{ number_format((int) $line['quantity'], 0, ',', '.') }}</td><td class="num text-right">{{ $rupiah($line['amount']) }}</td></tr>@endforeach</tbody>
                <tfoot><tr><th colspan="2" class="text-right">Potongan</th><th class="num text-right">{{ $rupiah($current->penalty) }}</th></tr><tr><th colspan="2" class="text-right">Total</th><th class="num text-right">{{ $rupiah($current->net) }}</th></tr></tfoot>
            </table></div>
            @if ($accounting)
                <p class="border-t border-line-2 px-4 py-2.5 text-sm">Di Accounting: <span class="num font-semibold">{{ $accounting->number }}</span> · dibayar {{ $rupiah($accounting->paid) }} dari {{ $rupiah($accounting->amount) }}</p>
            @endif
            <div class="border-t border-line-2 p-4">
                <h3 class="text-[13px] font-bold">Follow-up</h3>
                <ul class="mt-2 grid gap-2 text-sm">
                    @forelse ($followups as $followup)
                        <li><span class="text-muted">{{ $date($followup->followed_on) }} · {{ $followup->user_name ?? '—' }}</span><span class="block">{{ $followup->note }}</span>@if ($followup->next_on)<span class="block text-xs text-amber-ink">Berikutnya {{ $date($followup->next_on) }}</span>@endif</li>
                    @empty
                        <li class="text-muted">Belum ada follow-up.</li>
                    @endforelse
                </ul>
                @if ($canBill && in_array($current->status, ['draft', 'sent'], true))
                    <form method="POST" action="{{ route('project.invoices.followups.store', [$project, $current->id]) }}" class="mt-3 grid gap-2 sm:grid-cols-[9rem_minmax(0,1fr)_9rem_auto] sm:items-end">
                        @csrf
                        <x-field name="followed_on" label="Tanggal"><x-input name="followed_on" type="date" :value="today()->toDateString()" :max="today()->toDateString()" required /></x-field>
                        <x-field name="note" label="Hasil follow-up"><x-input name="note" maxlength="500" placeholder="Sudah di bagian finance client" required /></x-field>
                        <x-field name="next_on" label="Berikutnya" optional><x-input name="next_on" type="date" /></x-field>
                        <button class="btn">Catat</button>
                    </form>
                @endif
            </div>
        </section>
        <section class="panel self-start">
            <div class="panel-head"><h2 class="panel-title">Status & dokumen</h2></div>
            <form method="POST" action="{{ route('project.invoices.update', [$project, $current->id]) }}" class="grid gap-3 p-4">
                @csrf @method('PUT')
                <fieldset @disabled(! $canBill) class="grid gap-3">
                    <x-field name="number" label="Nomor invoice"><x-input name="number" maxlength="60" :value="$current->number" class="num" required /></x-field>
                    <x-field name="tax_invoice_number" label="Nomor faktur pajak" optional><x-input name="tax_invoice_number" maxlength="40" :value="$current->tax_invoice_number" class="num" /></x-field>
                    <x-field name="due_on" label="Jatuh tempo" optional><x-input name="due_on" type="date" :value="$current->due_on" /></x-field>
                    <x-field name="status" label="Status"><x-select name="status" :options="ProjectClosing::INVOICE_STATUSES" :value="$current->status" required /></x-field>
                    <div class="grid grid-cols-2 gap-3">
                        <x-field name="sent_on" label="Tanggal kirim" optional><x-input name="sent_on" type="date" :value="$current->sent_on" :max="today()->toDateString()" /></x-field>
                        <x-field name="paid_on" label="Tanggal lunas" optional><x-input name="paid_on" type="date" :value="$current->paid_on" :max="today()->toDateString()" /></x-field>
                    </div>
                    <fieldset><legend class="text-[13px] font-semibold">Checklist dokumen</legend>
                        <div class="mt-1.5 grid gap-1 text-sm">
                            @foreach (ProjectClosing::DOCUMENTS as $key => $label)
                                <label class="flex items-center gap-2"><input type="checkbox" class="check" name="documents[]" value="{{ $key }}" @checked(in_array($key, $documents, true))>{{ $label }}</label>
                            @endforeach
                        </div>
                    </fieldset>
                    <x-field name="notes" label="Catatan" optional><x-input name="notes" maxlength="500" :value="$current->notes" /></x-field>
                    @if ($canBill)<button class="btn btn-primary justify-center"><x-icon name="check" class="size-4" />Simpan</button>@endif
                </fieldset>
            </form>
        </section>
    </div>
@endif

@if ($canBill && $sources)
    <dialog id="invoice-dialog" class="box" aria-label="Buat tagihan" @if ($errors->hasAny(['source', 'issued_on', 'number']) && old('_form') === 'invoice') data-autoopen @endif>
        <form method="POST" action="{{ route('project.invoices.store', $project) }}" class="p-4">
            @csrf
            <input type="hidden" name="_form" value="invoice">
            <h2 class="text-base font-bold">Buat tagihan</h2>
            <div class="mt-4 grid gap-4">
                <x-field name="source" label="Dasar tagihan"><x-select name="source" :options="$sources" required /></x-field>
                <x-field name="issued_on" label="Tanggal invoice"><x-input name="issued_on" type="date" :value="today()->toDateString()" required /></x-field>
                <x-field name="number" label="Nomor invoice" optional hint="Kosongkan untuk nomor otomatis."><x-input name="number" maxlength="60" class="num" /></x-field>
            </div>
            <div class="mt-4 flex justify-end gap-2"><button type="button" class="btn" data-close>Batal</button><button class="btn btn-primary"><x-icon name="check" class="size-4" />Buat</button></div>
        </form>
    </dialog>
@endif
