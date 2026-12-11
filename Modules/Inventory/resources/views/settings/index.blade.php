<x-layouts.app title="Pengaturan Inventory">
    <x-page-head title="Pengaturan Inventory" meta="Metode valuasi FIFO/Average, penguncian periode tutup buku, prefiks penomoran otomatis, dan role approval bertingkat.">
        <a href="{{ route('inventory.activity') }}" class="btn"><x-icon name="activity" class="size-4" />Log aktivitas Inventory</a>
        @if (auth()->user()->can('access.manage'))
            <a href="{{ route('access.index', ['module' => 'inventory']) }}" class="btn"><x-icon name="key" class="size-4" />Role & Akses Portal</a>
        @endif
    </x-page-head>

    <form method="POST" action="{{ route('inventory.settings.update') }}" class="grid gap-3">
        @csrf @method('PUT')

        <section class="panel">
            <div class="panel-head"><h2 class="panel-title">Metode Valuasi, Tutup Buku & Reset Penomoran</h2></div>
            <div class="grid gap-4 p-5 sm:grid-cols-3">
                <x-field name="valuation_method" label="Metode Valuasi Aktif">
                    <select id="valuation_method" name="valuation_method" class="input" required>
                        <option value="average" @selected($settings['valuation_method'] === 'average')>Weighted Average (Rata-rata Tertimbang)</option>
                        <option value="fifo" @selected($settings['valuation_method'] === 'fifo')>FIFO (First In, First Out)</option>
                    </select>
                </x-field>
                <x-field name="period_lock_date" label="Tanggal Tutup Buku Periode" optional hint="Transaksi pada atau sebelum tanggal ini akan ditolak.">
                    <input id="period_lock_date" name="period_lock_date" type="date" class="input" value="{{ old('period_lock_date', $settings['period_lock_date']) }}">
                </x-field>
                <x-field name="number_reset" label="Reset Nomor Dokumen">
                    <select id="number_reset" name="number_reset" class="input" required>
                        <option value="monthly" @selected($settings['number_reset'] === 'monthly')>Setiap Bulan (YYYYMM)</option>
                        <option value="yearly" @selected($settings['number_reset'] === 'yearly')>Setiap Tahun (YYYY)</option>
                    </select>
                </x-field>
            </div>
        </section>

        <section class="panel">
            <div class="panel-head"><h2 class="panel-title">Prefiks Penomoran Dokumen Otomatis</h2></div>
            <div class="grid gap-3 p-5 sm:grid-cols-3 lg:grid-cols-5">
                @foreach ([
                    'grn' => 'Barang Masuk (GRN)',
                    'out' => 'Barang Keluar (OUT)',
                    'trf' => 'Transfer Gudang (TRF)',
                    'ret' => 'Retur (RET)',
                    'adj' => 'Adjustment (ADJ)',
                    'opn' => 'Stock Opname (OPN)',
                    'mr' => 'Material Request (MR)',
                    'pr' => 'Purchase Request (PR)',
                    'po' => 'Purchase Order (PO)',
                ] as $key => $label)
                    <x-field :name="'prefix_'.$key" :label="$label">
                        <input id="prefix_{{ $key }}" name="prefix_{{ $key }}" class="input font-mono uppercase" maxlength="12" value="{{ old('prefix_'.$key, $settings['prefix_'.$key]) }}" required>
                    </x-field>
                @endforeach
            </div>
        </section>

        <section class="panel">
            <div class="panel-head"><h2 class="panel-title">Role Approval Bertingkat</h2></div>
            <div class="grid gap-4 p-5 sm:grid-cols-2 lg:grid-cols-4">
                @foreach ([
                    'mr_approval_l1_role' => 'MR Tahap 1',
                    'mr_approval_l2_role' => 'MR Tahap 2',
                    'pr_approval_l1_role' => 'PR Tahap 1',
                    'pr_approval_l2_role' => 'PR Tahap 2',
                ] as $field => $label)
                    <x-field :name="$field" :label="$label">
                        <select id="{{ $field }}" name="{{ $field }}" class="input" required>
                            @foreach ($roles as $roleName)
                                <option value="{{ $roleName }}" @selected(old($field, $settings[$field]) === $roleName)>{{ $roleName }}</option>
                            @endforeach
                        </select>
                    </x-field>
                @endforeach
            </div>
        </section>

        <div class="flex justify-end"><button class="btn btn-primary"><x-icon name="check" class="size-4" />Simpan Pengaturan Inventory</button></div>
    </form>
</x-layouts.app>
