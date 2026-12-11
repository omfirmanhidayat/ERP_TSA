@php
    $user = auth()->user();
    $canMaster = \App\Services\InventoryAccess::can($user, 'inventory.master.view');
    $canTx = \App\Services\InventoryAccess::can($user, 'inventory.transactions.view');
    $canReq = \App\Services\InventoryAccess::can($user, 'inventory.requests.view');
    $canApprove = \App\Services\InventoryAccess::can($user, 'inventory.requests.approve');
    $canReports = \App\Services\InventoryAccess::can($user, 'inventory.reports.view');
    $canSettings = \App\Services\InventoryAccess::can($user, 'inventory.settings.manage');

    $link = fn (bool $allowed, string $label, string $route) => $allowed ? [$label, route($route)] : null;

    $processes = [
        'technician' => [
            'title' => 'Alur Permintaan Barang Teknisi (Mobile & Web)',
            'summary' => 'Teknisi lapangan mengajukan Material Request langsung dari aplikasi Android trivo atau web, disetujui bertingkat sesuai role, lalu dikeluarkan gudang ke project terkait.',
            'lanes' => ['mobile' => 'Teknisi (Mobile / Web)', 'approver' => 'Approval Bertingkat', 'warehouse' => 'Gudang'],
            'steps' => [
                [
                    'lane' => 'mobile',
                    'title' => 'Ajukan Material Request',
                    'text' => 'Teknisi memilih barang, jumlah/UoM, gudang tujuan, serta Project langsung dari menu Permintaan Barang di aplikasi trivo atau web.',
                    'link' => $link($canReq, 'Permintaan Barang', 'inventory.requests.index'),
                ],
                [
                    'lane' => 'approver',
                    'title' => 'Approval Tahap 1 (Atasan)',
                    'text' => 'Notifikasi masuk otomatis ke aplikasi/web Atasan untuk verifikasi kebutuhan lapangan dan project.',
                    'link' => $link($canApprove, 'Antrean Persetujuan', 'inventory.requests.index'),
                ],
                [
                    'lane' => 'warehouse',
                    'title' => 'Approval Tahap 2 (Warehouse)',
                    'text' => 'Gudang memverifikasi ketersediaan stok per rak/bin sebelum menyetujui permintaan.',
                    'link' => $link($canReports, 'Cek Stok Gudang', 'inventory.reports.current-stock'),
                ],
                [
                    'lane' => 'warehouse',
                    'title' => 'Penyerahan / Barang Keluar',
                    'text' => 'Gudang menekan Serahkan Barang untuk otomatis mencatat Barang Keluar (OUT) tertaut ke project dan teknisi.',
                    'link' => $link($canTx, 'Transaksi Barang Keluar', 'inventory.transactions.issue'),
                ],
                [
                    'lane' => 'mobile',
                    'title' => 'Pantau Status & Retur Sisa',
                    'text' => 'Teknisi melihat status Disetujui / Diserahkan secara real-time di HP; material sisa dapat dikembalikan lewat Retur Lapangan.',
                    'link' => $link($canTx, 'Retur Lapangan', 'inventory.transactions.return'),
                ],
            ],
        ],
        'procurement' => [
            'title' => 'Pengadaan, Pembelian (PR/PO) & Barang Masuk',
            'summary' => 'Dari pantauan stok minimum hingga pembuatan Purchase Request, Purchase Order, penerimaan GRN, dan pembentukan layer valuasi FIFO / Weighted Average.',
            'lanes' => ['warehouse' => 'Gudang & Sistem', 'finance' => 'Approval & Finance', 'supplier' => 'Penerimaan Supplier'],
            'steps' => [
                [
                    'lane' => 'warehouse',
                    'title' => 'Cek Reorder Alert / Ajukan PR',
                    'text' => 'Saat stok menyentuh batas minimum, buat Purchase Request (PR) dari daftar barang atau alert.',
                    'link' => $link($canReports, 'Reorder Alert', 'inventory.reports.reorder-alerts'),
                ],
                [
                    'lane' => 'finance',
                    'title' => 'Approval PR Bertingkat',
                    'text' => 'PR melewati persetujuan Atasan dan Finance sebelum diubah menjadi dokumen Purchase Order resmi.',
                    'link' => $link($canReq, 'Daftar PR', 'inventory.requests.index'),
                ],
                [
                    'lane' => 'finance',
                    'title' => 'Terbitkan & Setujui PO',
                    'text' => 'Konversi PR menjadi Purchase Order ke supplier pilihan beserta harga beli dan satuan PO.',
                    'link' => $link($canReq, 'Purchase Order', 'inventory.purchase-orders.index'),
                ],
                [
                    'lane' => 'supplier',
                    'title' => 'Barang Masuk (GRN)',
                    'text' => 'Terima barang dari PO (parsial atau penuh) atau input GRN manual ke gudang, rak, dan bin tujuan.',
                    'link' => $link($canTx, 'Barang Masuk (GRN)', 'inventory.transactions.grn'),
                ],
                [
                    'lane' => 'warehouse',
                    'title' => 'Update Layer FIFO & Avg Cost',
                    'text' => 'Sistem otomatis mengonversi UoM ke satuan dasar, memperbarui harga rata-rata, dan membuat batch FIFO.',
                    'link' => $link($canReports, 'Nilai Persediaan', 'inventory.reports.valuation'),
                ],
            ],
        ],
        'control' => [
            'title' => 'Kontrol Gudang, Opname, Monitoring & Tutup Buku',
            'summary' => 'Penjagaan akurasi stok antar gudang/rak, audit opname fisik, analisis aging/pemakaian project, serta penguncian periode tutup buku.',
            'lanes' => ['master' => 'Master & Pengaturan', 'ops' => 'Kontrol Stok', 'audit' => 'Monitoring & Audit'],
            'steps' => [
                [
                    'lane' => 'master',
                    'title' => 'Siapkan Master & Role',
                    'text' => 'Lengkapi barang, kategori/sub-kategori, konversi UoM, gudang-rak-bin, supplier, serta atur Role & Akses di Portal Superuser.',
                    'link' => $link($canMaster, 'Master Barang', 'inventory.master.items'),
                ],
                [
                    'lane' => 'ops',
                    'title' => 'Transfer & Retur Barang',
                    'text' => 'Catat mutasi transfer antar gudang, retur rusak ke supplier, maupun pengembalian sisa proyek.',
                    'link' => $link($canTx, 'Transfer Gudang', 'inventory.transactions.transfer'),
                ],
                [
                    'lane' => 'ops',
                    'title' => 'Adjustment & Stock Opname',
                    'text' => 'Rekam koreksi selisih atau buat lembar Stock Opname (hitung fisik vs sistem) lalu posting selisih otomatis.',
                    'link' => $link($canTx, 'Stock Opname', 'inventory.transactions.opname'),
                ],
                [
                    'lane' => 'audit',
                    'title' => 'Pantau Laporan Lengkap',
                    'text' => 'Tinjau Kartu Stok, Laporan Mutasi, Valuasi FIFO/Average, Pemakaian per Project/Teknisi, dan Aging/Slow Moving.',
                    'link' => $link($canReports, 'Kartu Stok', 'inventory.reports.stock-card'),
                ],
                [
                    'lane' => 'master',
                    'title' => 'Tutup Buku & Log Aktivitas',
                    'text' => 'Kunci tanggal periode tutup buku, atur prefiks nomor otomatis, dan audit seluruh riwayat perubahan.',
                    'link' => $link($canSettings, 'Pengaturan Inventory', 'inventory.settings.index'),
                ],
            ],
        ],
    ];
    $requested = request()->query('p');
    $active = is_string($requested) && isset($processes[$requested]) ? $requested : 'technician';
    $process = $processes[$active];
@endphp
<x-layouts.app title="Alur proses">
    <x-page-head title="Alur proses Inventory" meta="Panduan lengkap keterhubungan permintaan teknisi dari mobile app & web, approval bertingkat, PO, transaksi gudang, hingga laporan dan tutup buku." />

    <div class="panel">
        <nav class="tabs" aria-label="Alur proses Inventory">
            @foreach ($processes as $key => $tab)
                <a class="tab" href="{{ route('inventory.guide', ['p' => $key]) }}" @if ($key === $active) aria-current="true" @endif>{{ $tab['title'] }}</a>
            @endforeach
        </nav>
        <div class="border-b border-line-2 px-4 py-3.5">
            <h2 class="panel-title">{{ $process['title'] }}</h2>
            <p class="text-[13px] text-muted">{{ $process['summary'] }}</p>
        </div>
        <x-process-flow :lanes="$process['lanes']" :steps="$process['steps']" />
    </div>
</x-layouts.app>
