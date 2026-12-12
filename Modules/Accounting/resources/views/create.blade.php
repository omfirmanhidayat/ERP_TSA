@php
    use App\Http\Controllers\AccountingController;
    use App\Services\AccountingEntryTemplates;
    use App\Services\AccountingLedger;

    $journal = $section === 'ledger';
    $cash = $section === 'cash-bank';
    $pettyCash = $section === 'petty-cash';
    $bill = $section === 'payables';
    $document = $bill || $section === 'invoicing';
    $cashAccounts = $accounts->where('is_cash', true);
    $pettyCashAccounts = $accounts->where('is_petty_cash', true);
    $postedAccounts = $accounts->where('is_control', false);
    $pettyCashOffsetAccounts = $postedAccounts->where('is_petty_cash', false);
    $presets = AccountingEntryTemplates::PRESETS[$section] ?? [];
    $active = request()->query('preset', old('preset'));
    if ($presets && (! is_string($active) || ! isset($presets[$active]))) {
        $active = array_key_first($presets);
    }

    $canSubmit = true;
    if ($presets) {
        [$presetLabel, $debitGroups, $creditGroups, , $hint] = $presets[$active];
        $debitChoices = AccountingEntryTemplates::choices($accounts, $debitGroups);
        $creditChoices = AccountingEntryTemplates::choices($accounts, $creditGroups);
        $canSubmit = $debitChoices && $creditChoices;
    }
    [$action, $submit] = match (true) {
        $journal => [route('accounting.journals.store'), 'Posting jurnal'],
        $cash => [route('accounting.cash.store'), 'Posting transaksi kas'],
        $pettyCash => [route('accounting.petty-cash.store'), 'Posting Petty Cash'],
        $document => [route('accounting.documents.store'), 'Simpan draf'],
        default => [route('accounting.entries.store', $section), 'Posting transaksi'],
    };
@endphp

<x-layouts.app :title="$presetLabel ?? $title">
    <x-page-head :title="$presetLabel ?? $title" :back="route('accounting.section', [$section, ...$filters])" :back-label="AccountingController::SECTIONS[$section][0]" />

    <form action="{{ $action }}" method="POST" class="grid min-w-0 grid-cols-1 gap-3 lg:grid-cols-[minmax(16rem,22rem)_minmax(0,1fr)]" @unless ($document) data-confirm="Posting transaksi ini ke buku besar?" @endunless>
        @csrf
        @if ($document)<input type="hidden" name="kind" value="{{ $bill ? 'bill' : 'invoice' }}">@endif
        @foreach (['project_payment_term_id', 'project_subcontract_id'] as $link)
            @if (old($link, $prefill[$link] ?? null))<input type="hidden" name="{{ $link }}" value="{{ old($link, $prefill[$link] ?? null) }}">@endif
        @endforeach
        @if ($presets)<input type="hidden" name="preset" value="{{ $active }}">@endif

        <section class="panel min-w-0 self-start">
            <div class="panel-head"><h2 class="panel-title">Dokumen</h2></div>
            <div class="grid grid-cols-1 gap-4 p-4">
                @if ($document)
                    <x-field name="number" :label="$bill ? 'Nomor tagihan' : 'Nomor invoice'"><x-input name="number" maxlength="50" required /></x-field>
                    <x-field name="party" :label="$bill ? 'Nama supplier' : 'Nama pelanggan'"><x-input name="party" maxlength="150" :value="$prefill['party'] ?? null" required /></x-field>
                    <x-field name="reference" :label="$bill ? 'Referensi supplier' : 'Referensi penjualan'" optional><x-input name="reference" maxlength="100" :value="$prefill['reference'] ?? null" /></x-field>
                @endif

                <x-field name="date" :label="$document ? 'Tanggal dokumen' : 'Tanggal jurnal'">
                    <x-input name="date" type="date" :value="today()->toDateString()" max="{{ today()->toDateString() }}" required />
                </x-field>
                @if ($document)
                    <x-field name="due_date" label="Tanggal jatuh tempo"><x-input name="due_date" type="date" :value="today()->addDays(30)->toDateString()" required /></x-field>
                @endif

                @if ($cash)
                    <x-field name="kind" label="Jenis transaksi">
                        <x-select name="kind" :options="['receipt' => 'Penerimaan', 'payment' => 'Pembayaran', 'transfer' => 'Mutasi antar kas/bank']" value="receipt" required />
                    </x-field>
                @elseif ($pettyCash)
                    <x-field name="kind" label="Jenis transaksi Petty Cash">
                        <x-select name="kind" :options="['expense' => 'Pengeluaran kas kecil', 'topup' => 'Pengisian (top-up) dari kas/bank', 'return' => 'Pengembalian ke kas/bank']" value="expense" required />
                    </x-field>
                @endif

                <x-field name="description" :label="$document ? 'Keterangan transaksi' : 'Keterangan jurnal'">
                    <textarea id="description" name="description" class="input" rows="3" maxlength="255" required>{{ old('description', $prefill['description'] ?? '') }}</textarea>
                </x-field>
                @include('accounting::unit-field')
                <x-project-field :flow="$document ? 'accounting_document' : 'accounting_entry'" :value="$prefill['project_id'] ?? $filters['project_id'] ?? null" />
                @if ($journal || $cash || $pettyCash)
                    <x-field name="cash_flow" label="Klasifikasi arus kas" optional hint="Pilih klasifikasi apabila transaksi menambah atau mengurangi saldo kas.">
                        <x-select name="cash_flow" :options="AccountingLedger::FLOWS" empty="Pilih klasifikasi arus kas" />
                    </x-field>
                @endif
                <button class="btn btn-primary w-full justify-center" @disabled(! $canSubmit)>{{ $submit }}</button>
            </div>
        </section>

        @if ($journal)
            @include('accounting::journal-lines')
        @else
            <section class="panel min-w-0 self-start">
                <div class="panel-head"><h2 class="panel-title">Rincian transaksi</h2></div>
                <div class="grid grid-cols-1 gap-4 p-4 sm:grid-cols-2">
                    @if ($document)
                        @include('accounting::account-field', [
                            'field' => 'account_id',
                            'label' => $bill ? 'Akun beban atau aset' : 'Akun pendapatan',
                            'choices' => $postedAccounts->where('is_cash', false)->whereIn('type', $bill ? ['expense', 'asset'] : ['revenue']),
                        ])
                    @elseif ($cash)
                        @include('accounting::account-field', ['field' => 'bank', 'label' => 'Kas atau bank utama', 'choices' => $cashAccounts])
                        @include('accounting::account-field', ['field' => 'offset', 'label' => 'Akun lawan', 'choices' => $postedAccounts])
                    @elseif ($pettyCash)
                        @include('accounting::account-field', ['field' => 'petty_cash_account', 'label' => 'Akun Petty Cash', 'choices' => $pettyCashAccounts, 'default' => $pettyCashAccounts->first()?->id])
                        @include('accounting::account-field', ['field' => 'offset', 'label' => 'Akun lawan', 'choices' => $pettyCashOffsetAccounts])
                    @else
                        <p class="text-sm text-muted sm:col-span-2">{{ $hint }}</p>
                        @if ($canSubmit)
                            @include('accounting::account-field', ['field' => 'debit_account', 'label' => 'Akun debit', 'choices' => $debitChoices])
                            @include('accounting::account-field', ['field' => 'credit_account', 'label' => 'Akun kredit', 'choices' => $creditChoices])
                        @else
                            <p class="text-sm text-muted sm:col-span-2">Siapkan akun debit dan kredit di <a class="link" href="{{ route('accounting.section', ['ledger', 'tab' => 'accounts']) }}">Daftar Akun</a>.</p>
                        @endif
                    @endif

                    @if ($canSubmit)
                        <x-field name="amount" :label="$document ? 'Nilai sebelum pajak (Rp)' : 'Nominal transaksi (Rp)'">
                            <x-money name="amount" maxlength="15" :value="$prefill['amount'] ?? null" required />
                        </x-field>
                    @endif
                    @if ($document)
                        <x-field name="tax" label="Nominal pajak (Rp)" optional><x-money name="tax" :value="0" maxlength="15" /></x-field>
                    @elseif ($cash)
                        <p class="text-xs text-muted sm:col-span-2">Untuk mutasi antar kas/bank, pilih rekening sumber pada Kas atau bank utama dan rekening tujuan sebagai Akun lawan.</p>
                    @elseif ($pettyCash)
                        <p class="text-xs text-muted sm:col-span-2">Untuk pengeluaran kas kecil pilih akun beban/aset non-kas; untuk pengisian atau pengembalian pilih akun Kas atau Bank utama sebagai Akun lawan.</p>
                    @endif
                </div>
            </section>
        @endif
    </form>
</x-layouts.app>
