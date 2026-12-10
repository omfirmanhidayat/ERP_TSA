@php
    $bill = $section === 'payables';
    $canEdit = auth()->user()->can('accounting.documents.edit');
@endphp
<section class="panel">
    <div class="panel-head"><h2 class="panel-title">{{ $bill ? 'Daftar tagihan supplier' : ($section === 'receivables' ? 'Daftar piutang pelanggan' : 'Daftar invoice') }}</h2></div>
    <div class="table-wrap"><table class="table">
        <thead><tr><th>Dokumen</th><th>Mitra</th><th>Jatuh tempo</th><th>Total</th><th>Saldo</th><th>Status</th>@if ($canEdit)<th>Tindakan</th>@endif</tr></thead>
        <tbody>
        @forelse ($data['rows'] as $row)
            @php
                $total = $row->amount + $row->tax;
                $balance = $total - $row->paid;
                $overdue = $row->posted_at && $balance > 0 && $row->due_date < $asOf;
                $status = ! $row->posted_at ? 'Draf' : ($balance === 0 ? 'Lunas' : ($row->paid > 0 ? 'Sebagian' : 'Terbuka'));
            @endphp
            <tr>
                <td>@if ($row->posted_at)<a class="font-semibold text-fiber-ink hover:underline" href="{{ route('accounting.documents.print', $row->id) }}">{{ $row->number }}</a>@else<strong>{{ $row->number }}</strong>@endif<span class="block text-xs text-muted">{{ $row->date }} · {{ $row->description }}</span>@if ($row->reference)<span class="block text-xs text-muted">{{ $row->reference }}</span>@endif</td>
                <td>{{ $row->party }}
                    @if ($row->posted_at)
                        <a class="link block text-xs" href="{{ route('accounting.section', ['ledger', 'from' => $row->date, 'to' => max($asOf, $row->date), 'search' => $row->number]) }}">Lihat jurnal</a>
                    @endif
                </td><td>{{ $row->due_date }}</td><td class="num whitespace-nowrap">{{ $money($total) }}</td>
                <td class="num whitespace-nowrap">{{ $row->posted_at ? $money($balance) : '—' }}</td>
                <td>{{ $status }}@if ($row->is_simulation)<span class="block text-xs text-muted">Data contoh</span>@endif@if ($overdue)<span class="block text-xs text-danger">Lewat jatuh tempo</span>@endif</td>
                @if ($canEdit)
                    <td>
                        @if (! $row->posted_at)
                            <form method="POST" action="{{ route('accounting.documents.post', $row->id) }}" data-confirm="Posting dokumen ini ke buku besar?">
                                @csrf
                                <button class="btn">Posting</button>
                            </form>
                        @elseif ($balance > 0 && $section !== 'invoicing')
                            <details class="min-w-48">
                                <summary class="cursor-pointer text-fiber-ink">{{ $bill ? 'Catat pembayaran' : 'Catat penerimaan' }}</summary>
                                <form method="POST" action="{{ route('accounting.documents.settle', $row->id) }}" class="mt-2 grid gap-2 pb-2">
                                    @csrf
                                    @include('accounting::account-field', ['field' => 'account_id', 'label' => 'Kas atau bank', 'inputId' => 'settlement-bank-'.$row->id, 'choices' => $cashAccounts])
                                    <div><label class="label" for="settlement-date-{{ $row->id }}">Tanggal pelunasan</label><input id="settlement-date-{{ $row->id }}" type="date" class="input" name="date" min="{{ $row->date }}" max="{{ today()->toDateString() }}" value="{{ today()->toDateString() }}" required></div>
                                    <div><label class="label" for="settlement-amount-{{ $row->id }}">Nominal pelunasan (Rp)</label><x-money :id="'settlement-amount-'.$row->id" name="amount" :value="$balance" maxlength="15" required /><p class="hint">Maksimal {{ $money($balance) }}</p></div>
                                    <button class="btn btn-primary">Catat pelunasan</button>
                                </form>
                            </details>
                        @endif
                    </td>
                @endif
            </tr>
        @empty
            <tr><td colspan="7" class="text-muted">Belum ada dokumen.</td></tr>
        @endforelse
        </tbody>
    </table></div>
    <div class="p-3">{{ $data['rows']->links() }}</div>
</section>
