@php
    use App\Services\AccountingReportAccounts;
    $cash = $section === 'cash-bank';
    $balances = $cash ? $data['balances'] : $data['trial'];
    $canEdit = auth()->user()->can($cash ? 'accounting.cash.edit' : 'accounting.ledger.edit');
@endphp

@if ($cash || $ledgerTab === 'journal')
<section class="panel mb-4">
    <div class="panel-head"><h2 class="panel-title">{{ $cash ? 'Mutasi dan rekonsiliasi' : 'Jurnal dan buku besar' }}</h2>
        @if (! $cash && $data['opening'] !== null)<span class="text-sm text-muted">Saldo awal (debit − kredit) {{ $money($data['opening']) }}</span>@endif
    </div>
    <div class="table-wrap"><table class="table">
        <thead><tr><th>Tanggal / Jurnal</th><th>Keterangan</th><th>Akun</th><th>Debit</th><th>Kredit</th>@if ($cash)<th>Rekonsiliasi</th>@endif</tr></thead>
        <tbody>
        @forelse ($data['rows'] as $row)
            <tr>
                <td class="whitespace-nowrap">{{ $row->date }} · #{{ $row->journal_id }}
                    @unless ($cash)<span class="block text-xs text-muted">ID baris {{ $row->id }}</span>@endunless
                </td><td>{{ $row->description }}</td><td>{{ $row->code }} · {{ $row->name }}</td><td class="num">{{ $money($row->debit) }}</td><td class="num">{{ $money($row->credit) }}</td>
                @if ($cash)
                    <td>
                        @if ($row->cleared_on){{ $row->cleared_on }} · {{ $row->statement_reference }}
                        @else
                            @if ($canEdit)
                                <details class="min-w-48">
                                    <summary class="cursor-pointer text-fiber-ink">Cocokkan mutasi</summary>
                                    <form method="POST" action="{{ route('accounting.cash.reconcile', $row->id) }}" class="mt-2 grid gap-2">
                                        @csrf
                                        <div><label class="label" for="cleared-on-{{ $row->id }}">Tanggal mutasi bank</label><input id="cleared-on-{{ $row->id }}" type="date" class="input" name="cleared_on" min="{{ $row->date }}" max="{{ today()->toDateString() }}" required></div>
                                        <div><label class="label" for="statement-reference-{{ $row->id }}">Referensi rekening koran</label><input id="statement-reference-{{ $row->id }}" class="input" name="statement_reference" maxlength="100" required></div>
                                        <div><label class="label" for="statement-amount-{{ $row->id }}">Nominal rekening koran (Rp)</label><x-money :id="'statement-amount-'.$row->id" name="statement_amount" maxlength="15" required /></div>
                                        <button class="btn">Cocokkan</button>
                                    </form>
                                </details>
                            @else
                                Belum dicocokkan
                            @endif
                        @endif
                    </td>
                @endif
            </tr>
        @empty
            <tr><td colspan="{{ $cash ? 6 : 5 }}" class="text-muted">Belum ada jurnal pada periode ini.</td></tr>
        @endforelse
        </tbody>
    </table></div>
    <div class="p-3">{{ $data['rows']->links() }}</div>
</section>
@endif

@if ($cash || $ledgerTab === 'trial')
<section class="panel mb-4">
    <div class="panel-head"><h2 class="panel-title">{{ $cash ? 'Saldo kas dan bank' : 'Neraca saldo' }}</h2><span class="text-sm text-muted">Sampai {{ $to }}</span></div>
    <div class="table-wrap"><table class="table">
        <thead><tr><th>Akun</th><th>Saldo debit</th><th>Saldo kredit</th></tr></thead>
        <tbody>
        @forelse ($balances as $row)
            @php
                $balance = $row->debit - $row->credit;
            @endphp
            <tr><td><a class="text-fiber-ink hover:underline" href="{{ route('accounting.section', [$section, ...$period, 'account' => $row->id]) }}">{{ $row->code }} · {{ $row->name }}</a></td><td class="num">{{ $money(max(0, $balance)) }}</td><td class="num">{{ $money(max(0, -$balance)) }}</td></tr>
        @empty
            <tr><td colspan="3" class="text-muted">Belum ada saldo terposting.</td></tr>
        @endforelse
        </tbody>
        <tfoot><tr class="font-semibold"><td>Total</td>
            <td>{{ $money($balances->sum(fn ($row) => max(0, $row->debit - $row->credit))) }}</td>
            <td>{{ $money($balances->sum(fn ($row) => max(0, $row->credit - $row->debit))) }}</td>
        </tr></tfoot>
    </table></div>
</section>
@endif

@if (! $cash && $ledgerTab === 'accounts')
    <section class="panel">
        <div class="panel-head"><h2 class="panel-title">Daftar akun</h2></div>
        @if ($canEdit)
            <form method="POST" action="{{ route('accounting.accounts.store') }}" class="grid gap-3 p-4 sm:grid-cols-2 lg:grid-cols-4">
                @csrf
                <x-field name="code" label="Kode akun"><x-input name="code" maxlength="20" required /></x-field>
                <x-field name="name" label="Nama akun"><x-input name="name" maxlength="120" required /></x-field>
                <x-field name="type" label="Jenis akun"><x-select name="type" :options="\App\Services\AccountingLedger::TYPES" required /></x-field>
                <div class="flex flex-wrap items-center gap-4">
                    <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="is_cash" value="1" class="check">Akun kas/bank</label>
                    <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="is_petty_cash" value="1" class="check">Kas kecil (Petty Cash)</label>
                </div>
                <label class="text-sm">Kelompok laporan<select class="input mt-1" name="report_group">
                    <option value="">Otomatis menurut jenis akun</option>
                    @foreach (App\Services\AccountingLedger::TYPES as $type => $typeLabel)
                        <optgroup label="{{ $typeLabel }}">
                            @foreach (AccountingReportAccounts::GROUPS as $key => [$groupType, $label])
                                @if ($groupType === $type)<option value="{{ $key }}" @selected(old('report_group') === $key)>{{ $label }}</option>@endif
                            @endforeach
                        </optgroup>
                    @endforeach
                </select></label>
                <div class="col-span-full"><button class="btn btn-primary">Tambah akun</button></div>
            </form>
        @endif
        <div class="table-wrap"><table class="table">
            <thead><tr><th>Kode</th><th>Nama akun</th><th>Jenis</th><th>Penggunaan</th><th>Kelompok laporan</th></tr></thead>
            <tbody>
                @foreach ($accounts as $account)
                    @php
                        $groups = AccountingReportAccounts::groupsFor($account->type, (bool) $account->is_cash);
                        $current = AccountingReportAccounts::group($account);
                    @endphp
                    <tr>
                        <td>{{ $account->code }}</td><td>{{ $account->name }}</td><td>{{ App\Services\AccountingLedger::TYPES[$account->type] }}</td>
                        <td>{{ $account->is_control ? 'Akun kontrol dokumen' : ($account->is_petty_cash ? 'Petty Cash' : ($account->is_cash ? 'Kas / Bank' : 'Umum')) }}</td>
                        <td>
                            {{ AccountingReportAccounts::GROUPS[$current][1] }}
                            @if ($canEdit)
                                @if (count($groups) > 1)
                                    <details class="mt-1 min-w-48">
                                        <summary class="cursor-pointer text-xs text-fiber-ink">Ubah kelompok</summary>
                                        <form method="POST" action="{{ route('accounting.accounts.group', $account->id) }}" class="my-2 grid gap-2" data-confirm="Kelompok baru akan diterapkan ke laporan semua periode. Lanjutkan?">
                                            @csrf
                                            @method('PATCH')
                                            <select class="input" name="report_group" aria-label="Kelompok laporan {{ $account->name }}" required>
                                                @foreach ($groups as $key => [, $label])
                                                    <option value="{{ $key }}" @selected($key === $current)>{{ $label }}</option>
                                                @endforeach
                                            </select>
                                            <button class="btn">Simpan kelompok</button>
                                        </form>
                                    </details>
                                @endif
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table></div>
    </section>
@endif
