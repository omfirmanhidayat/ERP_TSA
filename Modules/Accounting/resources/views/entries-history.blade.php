<section class="panel">
    <div class="panel-head"><h2 class="panel-title">Transaksi terposting</h2></div>
    <div class="table-wrap">
        <table class="table">
            <thead><tr><th>Tanggal / Jurnal</th><th>Keterangan</th><th>Akun</th><th>Debit</th><th>Kredit</th></tr></thead>
            <tbody>
                @forelse ($data['rows'] as $row)
                    <tr>
                        <td class="whitespace-nowrap">{{ $row->date }} · #{{ $row->journal_id }}</td>
                        <td>{{ $row->description }}</td>
                        <td>{{ $row->code }} · {{ $row->name }}</td>
                        <td class="num">{{ $row->debit ? $money($row->debit) : '–' }}</td>
                        <td class="num">{{ $row->credit ? $money($row->credit) : '–' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="text-muted">Belum ada transaksi di menu ini untuk periode yang ditampilkan.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="p-3">{{ $data['rows']->links() }}</div>
</section>
