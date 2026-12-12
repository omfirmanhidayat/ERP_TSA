@php
    $page = fn ($section, $label) => [$label, route('accounting.section', $section)];
    $processes = [
        'ledger' => [
            'title' => 'Buku besar', 'summary' => 'Siapkan akun dan periksa keseimbangan jurnal.',
            'lanes' => ['finance' => 'Finance', 'system' => 'Sistem', 'review' => 'Pemeriksa'],
            'steps' => [
                ['lane' => 'finance', 'title' => 'Siapkan akun', 'text' => 'Pilih jenis dan kelompok laporan untuk akun yang dipakai.', 'link' => $page('ledger', 'Daftar akun')],
                ['lane' => 'finance', 'title' => 'Catat saldo awal dan jurnal', 'text' => 'Pilih project dan tanggal, lalu catat akun debit serta kredit. Jurnal umum mendukung sampai 30 baris.', 'link' => $page('ledger', 'General Ledger')],
                ['lane' => 'system', 'title' => 'Posting dan klasifikasi', 'text' => 'Sistem memeriksa keseimbangan dan memakai akun untuk mengelompokkan laporan.'],
                ['lane' => 'review', 'title' => 'Periksa neraca saldo', 'text' => 'Telusuri selisih atau transaksi melalui tanggal, akun, dan nomor dokumen.', 'link' => $page('ledger', 'Neraca saldo')],
            ],
            'notes' => ['Saldo awal piutang dan utang yang masih terbuka dicatat lewat dokumen pelanggan atau supplier.'],
        ],
        'receivables' => [
            'title' => 'Invoice & piutang', 'summary' => 'Dari draft invoice pelanggan sampai penerimaan dan saldo piutang.',
            'lanes' => ['finance' => 'Finance', 'system' => 'Sistem'],
            'steps' => [
                ['lane' => 'finance', 'title' => 'Buat draf invoice', 'text' => 'Masukkan pelanggan, referensi, akun pendapatan, nominal, pajak, dan jatuh tempo.', 'link' => $page('invoicing', 'Invoicing')],
                ['lane' => 'finance', 'title' => 'Posting dan cetak', 'text' => 'Periksa draf sebelum posting. Buka nomor invoice terposting untuk mencetak.'],
                ['lane' => 'system', 'title' => 'Catat piutang', 'text' => 'Sistem mencatat pendapatan, piutang, dan pajak dari invoice.'],
                ['lane' => 'finance', 'title' => 'Catat penerimaan', 'text' => 'Catat penerimaan sebagian atau penuh dan periksa sisa saldo.', 'link' => $page('receivables', 'Accounts Receivable')],
            ],
            'notes' => ['Gunakan Lihat jurnal untuk menelusuri posting dan penerimaan dari nomor invoice.', 'Invoice termin project dibuat dari tombol Buat invoice di tab Kontrak & SPK project. Pelanggan, nominal setelah retensi, dan project terisi otomatis, dan statusnya tampil kembali di project.'],
        ],
        'payables' => [
            'title' => 'Tagihan & utang', 'summary' => 'Periksa tagihan supplier, tanggal jatuh tempo, serta pelunasannya.',
            'lanes' => ['finance' => 'Finance', 'system' => 'Sistem'],
            'steps' => [
                ['lane' => 'finance', 'title' => 'Catat tagihan supplier', 'text' => 'Isi referensi faktur, akun beban atau aset, nominal, pajak, dan jatuh tempo.', 'link' => $page('payables', 'Accounts Payable')],
                ['lane' => 'finance', 'title' => 'Posting tagihan', 'text' => 'Periksa dokumen lalu posting. Nomor tagihan terposting membuka dokumen cetak.'],
                ['lane' => 'system', 'title' => 'Catat utang', 'text' => 'Tagihan dan pajak masuk ke buku besar. Saldo tampil di Accounts Payable.'],
                ['lane' => 'finance', 'title' => 'Catat pembayaran', 'text' => 'Pilih kas atau bank, isi tanggal serta nominal, lalu periksa sisa utang.'],
            ],
            'notes' => ['Untuk pembelian aset tempo, tautkan baris debit tagihan yang sudah terposting dari menu Aset Tetap & Penyusutan.', 'Tagihan subkon atau mandor project dibuat dari tombol Catat tagihan pada bagian Subkon & mandor di project, sehingga nilai tertagih dan dibayar terbaca di project.', 'Pengajuan dana project yang sudah disetujui dicairkan dari tab Dana project; jurnal kasnya diposting ke project tersebut.'],
        ],
        'cash' => [
            'title' => 'Kas, bank & pajak', 'summary' => 'Periksa mutasi kas, rekening koran, dan rekap pajak dokumen.',
            'lanes' => ['finance' => 'Finance', 'review' => 'Pemeriksa'],
            'steps' => [
                ['lane' => 'finance', 'title' => 'Catat transaksi kas', 'text' => 'Pilih penerimaan, pembayaran langsung, atau mutasi antar akun kas dan bank.', 'link' => $page('cash-bank', 'Cash & Bank')],
                ['lane' => 'finance', 'title' => 'Rekonsiliasi mutasi', 'text' => 'Cocokkan tanggal, nominal, dan referensi setiap mutasi dengan rekening koran.'],
                ['lane' => 'review', 'title' => 'Periksa pajak', 'text' => 'Cocokkan pajak masukan dan keluaran dengan tagihan dan invoice terposting.', 'link' => $page('tax', 'Tax')],
            ],
            'notes' => [],
        ],
        'petty-cash' => [
            'title' => 'Petty Cash', 'summary' => 'Pengisian dana kas kecil (imprest/top-up), pencatatan pengeluaran operasional kecil, serta pemeriksaan dan pengembalian sisa ke kas/bank.',
            'lanes' => ['finance' => 'Finance', 'system' => 'Sistem', 'review' => 'Pemeriksa'],
            'steps' => [
                ['lane' => 'finance', 'title' => 'Siapkan akun Petty Cash', 'text' => 'Pastikan akun kas kecil (mis. 1105 · Petty Cash) aktif dan ditandai sebagai akun Petty Cash.', 'link' => $page('ledger', 'Daftar akun')],
                ['lane' => 'finance', 'title' => 'Isi dana kas kecil (Top-up)', 'text' => 'Catat pengisian kas kecil dari rekening Kas atau Bank utama sebagai saldo awal operasional.', 'link' => $page('petty-cash', 'Menu Petty Cash')],
                ['lane' => 'finance', 'title' => 'Catat pengeluaran rutin', 'text' => 'Rekam pengeluaran operasional kecil (ATK, transport, konsumsi, materai) beserta akun beban dan project terkait.', 'link' => auth()->user()->can('accounting.petty_cash.edit') ? ['Catat Petty Cash', route('accounting.create', 'petty-cash')] : $page('petty-cash', 'Mutasi Petty Cash')],
                ['lane' => 'system', 'title' => 'Posting buku besar & saldo', 'text' => 'Sistem otomatis membentuk jurnal debit beban dan kredit Petty Cash serta memperbarui saldo kas kecil.'],
                ['lane' => 'review', 'title' => 'Periksa & kembalikan sisa', 'text' => 'Cocokkan uang fisik dengan saldo akun Petty Cash; catat pengembalian ke Kas/Bank bila ada sisa dana.', 'link' => $page('reports', 'Financial Reports')],
            ],
            'notes' => [
                'Menu Petty Cash muncul di sidebar Accounting › Transaksi untuk akun dengan izin Lihat Petty Cash atau Kelola Petty Cash.',
                'Untuk pengisian ulang atau pengembalian, pilih akun Kas atau Bank utama sebagai akun lawan.',
            ],
        ],
        'closing' => [
            'title' => 'Penyesuaian & laporan', 'summary' => 'Lengkapi jurnal periode dan periksa anggaran serta laporan keuangan.',
            'lanes' => ['finance' => 'Finance', 'review' => 'Pemeriksa'],
            'steps' => [
                ['lane' => 'finance', 'title' => 'Posting penyesuaian', 'text' => 'Catat pemakaian persediaan, akrual, prabayar, pinjaman, dan modal.', 'link' => $page('inventory', 'Persediaan')],
                ['lane' => 'finance', 'title' => 'Tautkan transaksi aset', 'text' => 'Posting atau tautkan perolehan dan penyusutan dari Modul Aset.', 'link' => $page('fixed-assets', 'Aset Tetap & Penyusutan')],
                ['lane' => 'finance', 'title' => 'Catat pelepasan', 'text' => 'Posting penjualan atau penghapusan dari dokumen keluaran aset. Laba atau rugi dihitung dari selisih hasil penjualan dan nilai buku.', 'link' => auth()->user()->can('asset.view') ? $page('asset-disposal', 'Asset Disposal') : null],
                ['lane' => 'review', 'title' => 'Bandingkan anggaran', 'text' => 'Periksa anggaran dan realisasi per akun, divisi, atau project.', 'link' => $page('budgeting', 'Budgeting')],
                ['lane' => 'review', 'title' => 'Periksa dan cetak', 'text' => 'Tinjau Neraca, Laba Rugi, dan Arus Kas sebelum mencetak atau menyimpan PDF.', 'link' => $page('reports', 'Financial Reports')],
            ],
            'notes' => ['Finance mencatat menurut izin per kelompok. CFO dapat membaca laporan. Posting dari register aset juga memerlukan izin Lihat aset.'],
        ],
    ];
    $requested = request()->query('p');
    $active = is_string($requested) && isset($processes[$requested]) ? $requested : 'ledger';
    $process = $processes[$active];
@endphp
<x-layouts.app title="Alur proses Accounting">
    <x-page-head title="Alur proses Accounting" meta="Langkah pencatatan dan pemeriksaan per proses, dari akun hingga laporan." />
    <div class="panel">
        <nav class="tabs" aria-label="Proses">
            @foreach ($processes as $key => $tab)
                <a class="tab" href="{{ route('accounting.guide', ['p' => $key]) }}" @if ($key === $active) aria-current="true" @endif>{{ $tab['title'] }}</a>
            @endforeach
        </nav>
        <div class="border-b border-line-2 px-4 py-3.5">
            <h2 class="panel-title">{{ $process['title'] }}</h2>
            <p class="text-[13px] text-muted">{{ $process['summary'] }}</p>
        </div>
        <x-process-flow :lanes="$process['lanes']" :steps="$process['steps']" />
        @if ($process['notes'])
            <ul class="grid gap-1.5 border-t border-line-2 px-4 py-3 text-[13px] text-muted">
                @foreach ($process['notes'] as $note)<li>{{ $note }}</li>@endforeach
            </ul>
        @endif
    </div>
</x-layouts.app>
