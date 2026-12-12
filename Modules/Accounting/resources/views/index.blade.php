@php
    use App\Http\Controllers\AccountingController;
    use App\Services\AccountingEntryTemplates;
    $money = fn ($amount) => 'Rp '.number_format((float) $amount, 0, ',', '.');
    $period = ['from' => $from, 'to' => $to];
    $cashAccounts = $accounts->where('is_cash', true);
    $pettyCashAccounts = $accounts->where('is_petty_cash', true);
    $filters = array_filter([...$period, 'account' => $selectedAccount, 'search' => $search, 'project_id' => $selectedProject], fn ($value) => $value !== null);
    $createForm = AccountingController::CREATE_FORMS[$section] ?? null;
@endphp
<x-layouts.app :title="$title">
    <x-page-head :title="$title">
        @if ($section === 'petty-cash')
            <a class="btn" href="{{ route('accounting.guide', ['p' => 'petty-cash']) }}"><x-icon name="flow" class="size-4" />Alur proses</a>
        @endif
        @if (isset(AccountingEntryTemplates::MENUS[$section]))
            @include('accounting::entry-actions')
        @elseif ($createForm && auth()->user()->can($createForm[1]))
            <a class="btn btn-primary" href="{{ route('accounting.create', [$section, ...$filters, ...request()->only('preset')]) }}">
                <x-icon name="plus" class="size-4" />{{ $createForm[0] }}
            </a>
        @endif
    </x-page-head>

    @if ($section === 'fixed-assets')
        @include('accounting::asset-nav', ['current' => $assetTab])
    @endif

    @if ($section === 'fixed-assets' && $assetTab === 'register')
        <form method="GET" class="panel mb-3 flex flex-wrap items-end gap-3 p-4">
            <input type="hidden" name="tab" value="register">
            <x-field name="search" label="Cari aset"><x-input name="search" type="search" :value="$search" maxlength="100" placeholder="Nomor aset, nomor seri, atau nama barang" /></x-field>
            <button class="btn">Cari</button>
        </form>
    @endif

    @if ($section === 'ledger')
        <nav class="tabs panel mb-3" aria-label="Buku Besar">
            @foreach (AccountingController::LEDGER_TABS as $key => $label)
                <a class="tab" href="{{ route('accounting.section', ['ledger', ...$filters, 'tab' => $key]) }}" @if ($ledgerTab === $key) aria-current="true" @endif>{{ $label }}</a>
            @endforeach
        </nav>
    @endif

    @if ($errors->any())
        <ul role="alert" class="panel mb-4 space-y-1 p-4 text-sm text-danger">
            @foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach
        </ul>
    @endif

    @if (! in_array($section, ['payables', 'receivables'], true) && ($section !== 'ledger' || $ledgerTab !== 'accounts') && ($section !== 'fixed-assets' || $assetTab !== 'register'))
        <form method="GET" class="panel mb-4 flex flex-wrap items-end gap-3 p-4">
            @if ($section === 'ledger')<input type="hidden" name="tab" value="{{ $ledgerTab }}">@endif
            @if ($section === 'fixed-assets')<input type="hidden" name="tab" value="{{ $assetTab }}">@endif
            <label class="text-sm">Dari tanggal<input type="date" class="input mt-1" name="from" value="{{ $from }}" required></label>
            <label class="text-sm">Sampai tanggal<input type="date" class="input mt-1" name="to" value="{{ $to }}" min="{{ $from }}" required></label>
            @if (in_array($section, ['ledger', 'cash-bank', 'petty-cash'], true))
                <label class="text-sm">Akun<select name="account" class="input mt-1"><option value="">Semua akun</option>
                    @foreach ($section === 'petty-cash' ? $pettyCashAccounts : ($section === 'cash-bank' ? $cashAccounts : $accounts) as $account)
                        <option value="{{ $account->id }}" @selected((int) $selectedAccount === (int) $account->id)>{{ $account->code }} · {{ $account->name }}</option>
                    @endforeach
                </select></label>
            @endif
            @if (in_array($section, ['ledger', 'petty-cash'], true))
                <label class="text-sm">Cari jurnal<input type="search" class="input mt-1" name="search" value="{{ $search }}" maxlength="100" placeholder="Nomor dokumen atau keterangan"></label>
            @elseif ($section === 'invoicing')
                <x-field name="search" label="Cari invoice"><x-input name="search" type="search" :value="$search" maxlength="100" placeholder="Nomor, mitra, atau keterangan" /></x-field>
            @endif
            @if ($section !== 'fixed-assets')
                <x-project-field :value="$selectedProject" all module="accounting" empty="Semua project" />
            @endif
            <button class="btn">Tampilkan</button>
        </form>
    @endif

    @if (in_array($section, ['payables', 'receivables', 'invoicing'], true))
        @if (in_array($section, ['payables', 'receivables'], true))
            <form method="GET" class="panel mb-4 flex flex-wrap items-end gap-3 p-4">
                <x-field name="search" label="Cari dokumen"><x-input name="search" type="search" :value="$search" maxlength="100" placeholder="Nomor, mitra, atau keterangan" /></x-field>
                <x-project-field :value="$selectedProject" all module="accounting" empty="Semua project" />
                <button class="btn">Tampilkan</button>
            </form>
        @endif
        @include('accounting::documents')
    @elseif ($section === 'fixed-assets')
        @if ($assetTab === 'journals')
            @include('accounting::entries-history')
        @else
            @include('accounting::asset-register')
        @endif
    @elseif (isset(AccountingEntryTemplates::MENUS[$section]))
        @include('accounting::entry-templates')
    @elseif ($section === 'tax')
        <div class="panel mb-4 grid gap-4 p-4 sm:grid-cols-3">
            <div>Pajak masukan<strong class="block">{{ $money($data['tax']['bill'] ?? 0) }}</strong></div>
            <div>Pajak keluaran<strong class="block">{{ $money($data['tax']['invoice'] ?? 0) }}</strong></div>
            <div>Selisih keluaran − masukan<strong class="block">{{ $money(($data['tax']['invoice'] ?? 0) - ($data['tax']['bill'] ?? 0)) }}</strong></div>
        </div>
        <section class="panel">
            <div class="panel-head"><h2 class="panel-title">Pajak transaksi yang sudah diposting</h2></div>
            <div class="table-wrap"><table class="table">
                <thead><tr><th>Tanggal</th><th>Dokumen</th><th>Mitra</th><th>Dasar transaksi</th><th>Pajak</th></tr></thead>
                <tbody>
                @forelse ($data['rows'] as $row)
                    <tr><td>{{ $row->date }}</td><td>{{ $row->number }} · {{ $row->kind === 'bill' ? 'Masukan' : 'Keluaran' }}</td><td>{{ $row->party }}</td><td class="num">{{ $money($row->amount) }}</td><td class="num">{{ $money($row->tax) }}</td></tr>
                @empty
                    <tr><td colspan="5" class="text-muted">Belum ada pajak transaksi pada periode ini.</td></tr>
                @endforelse
                </tbody>
            </table></div>
            <div class="p-3">{{ $data['rows']->links() }}</div>
        </section>
    @elseif ($section === 'budgeting')
        @if (auth()->user()->can('accounting.budget.edit'))
            <section class="panel mb-4">
                <div class="panel-head"><h2 class="panel-title">Atur anggaran bulanan</h2></div>
                <form method="POST" action="{{ route('accounting.budgets.store') }}" class="grid gap-3 p-4 sm:grid-cols-2 lg:grid-cols-4">
                    @csrf
                    <label class="text-sm">Bulan<input type="month" class="input mt-1" name="month" value="{{ substr($from, 0, 7) }}" required></label>
                    @include('accounting::account-field', ['field' => 'account_id', 'label' => 'Akun', 'choices' => $accounts->whereIn('type', ['expense', 'revenue'])])
                    @include('accounting::unit-field')
                    <x-project-field flow="accounting_budget" :value="$selectedProject" input-id="budget_project_id" />
                    <x-field name="amount" label="Nominal anggaran (Rp)"><x-money name="amount" maxlength="15" required /></x-field>
                    <div><button class="btn btn-primary">Simpan anggaran</button></div>
                </form>
            </section>
        @endif
        <section class="panel">
            <div class="panel-head"><h2 class="panel-title">Budget vs Actual</h2><span class="text-xs text-muted">Realisasi jurnal terposting per bulan penuh</span></div>
            <div class="table-wrap"><table class="table">
                <thead><tr><th>Bulan</th><th>Akun</th><th>Divisi</th><th>Project</th><th>Anggaran</th><th>Realisasi</th><th>Selisih menguntungkan</th></tr></thead>
                <tbody>
                @forelse ($data['rows'] as $row)
                    @php($variance = ($row->amount - $row->actual) * ($row->type === 'expense' ? 1 : -1))
                    <tr><td>{{ substr($row->month, 0, 7) }}</td><td>{{ $row->code }} · {{ $row->name }}</td><td>{{ $row->division ?? 'Semua divisi' }}</td><td>{{ $row->project ?? 'Semua project' }}</td><td class="num">{{ $money($row->amount) }}</td><td class="num">{{ $money($row->actual) }}</td><td @class(['num', 'text-danger' => $variance < 0])>{{ $money($variance) }}</td></tr>
                @empty
                    <tr><td colspan="7" class="text-muted">Belum ada anggaran pada periode ini.</td></tr>
                @endforelse
                </tbody>
            </table></div>
        </section>
    @elseif ($section === 'petty-cash')
        @include('accounting::petty-cash')
    @else
        @include('accounting::ledger-cash')
    @endif
</x-layouts.app>
