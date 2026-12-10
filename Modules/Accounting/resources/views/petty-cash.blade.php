@php
    $summary = $data['summary'];
    $balances = $data['balances'];
@endphp

<section class="mb-4 grid grid-cols-2 gap-3 lg:grid-cols-4" aria-label="Ringkasan Petty Cash">
    <x-stat label="Saldo Petty Cash" icon="wallet" prefix="Rp" suffix="juta" :value="$summary['balance'] / 1_000_000">{{ $money($summary['balance']) }}</x-stat>
    <x-stat label="Pengisian (periode)" icon="arrow-in" prefix="Rp" suffix="juta" :value="$summary['topup'] / 1_000_000" :order="1">{{ $money($summary['topup']) }}</x-stat>
    <x-stat label="Pengeluaran (periode)" icon="arrow-out" prefix="Rp" suffix="juta" :value="$summary['expense'] / 1_000_000" :order="2">{{ $money($summary['expense']) }}</x-stat>
    <x-stat label="Pengembalian (periode)" icon="bank" prefix="Rp" suffix="juta" :value="$summary['return'] / 1_000_000" :order="3">{{ $money($summary['return']) }}</x-stat>
</section>

<section class="panel mb-4">
    <div class="panel-head"><h2 class="panel-title">Mutasi Petty Cash</h2></div>
    <div class="table-wrap"><table class="table">
        <thead><tr><th>Tanggal / Jurnal</th><th>Keterangan</th><th>Akun Petty Cash</th><th class="text-right">Masuk (Debit)</th><th class="text-right">Keluar (Kredit)</th></tr></thead>
        <tbody>
        @forelse ($data['rows'] as $row)
            <tr>
                <td class="whitespace-nowrap">{{ $row->date }} · #{{ $row->journal_id }}</td>
                <td>{{ $row->description }}</td>
                <td>{{ $row->code }} · {{ $row->name }}</td>
                <td class="num text-right">{{ $row->debit > 0 ? $money($row->debit) : '–' }}</td>
                <td class="num text-right">{{ $row->credit > 0 ? $money($row->credit) : '–' }}</td>
            </tr>
        @empty
            <tr><td colspan="5" class="text-muted">Belum ada mutasi Petty Cash pada periode ini.</td></tr>
        @endforelse
        </tbody>
    </table></div>
    <div class="p-3">{{ $data['rows']->links() }}</div>
</section>

<section class="panel">
    <div class="panel-head"><h2 class="panel-title">Saldo akun Petty Cash</h2><span class="text-sm text-muted">Sampai {{ $to }}</span></div>
    <div class="table-wrap"><table class="table">
        <thead><tr><th>Akun</th><th class="text-right">Debit</th><th class="text-right">Kredit</th><th class="text-right">Saldo</th></tr></thead>
        <tbody>
        @forelse ($balances as $row)
            @php($balance = $row->debit - $row->credit)
            <tr>
                <td><a class="text-fiber-ink hover:underline" href="{{ route('accounting.section', ['petty-cash', ...$period, 'account' => $row->id]) }}">{{ $row->code }} · {{ $row->name }}</a></td>
                <td class="num text-right">{{ $money($row->debit) }}</td>
                <td class="num text-right">{{ $money($row->credit) }}</td>
                <td class="num text-right font-semibold">{{ $money($balance) }}</td>
            </tr>
        @empty
            <tr><td colspan="4" class="text-muted">Belum ada saldo akun Petty Cash.</td></tr>
        @endforelse
        </tbody>
        <tfoot>
            <tr class="font-semibold">
                <td>Total saldo</td>
                <td class="num text-right">{{ $money($balances->sum('debit')) }}</td>
                <td class="num text-right">{{ $money($balances->sum('credit')) }}</td>
                <td class="num text-right">{{ $money($balances->sum(fn ($row) => $row->debit - $row->credit)) }}</td>
            </tr>
        </tfoot>
    </table></div>
</section>
