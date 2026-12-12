@php
    $user = auth()->user();
    $canMaster = \App\Services\InventoryAccess::can($user, 'inventory.master.view');
    $canTx = \App\Services\InventoryAccess::can($user, 'inventory.transactions.view');
    $canReq = \App\Services\InventoryAccess::can($user, 'inventory.requests.view');
    $canApprove = \App\Services\InventoryAccess::can($user, 'inventory.requests.approve');
    $canReports = \App\Services\InventoryAccess::can($user, 'inventory.reports.view');
    $canSettings = \App\Services\InventoryAccess::can($user, 'inventory.settings.manage');

    $link = fn (bool $allowed, string $label, string $route, array $params = []) => $allowed ? [$label, route($route, $params)] : null;

    $processes = [
        'technician' => [
            'tab' => 'Permintaan teknisi',
            'title' => 'Alur Permintaan Barang Teknisi',
            'summary' => 'Teknisi mengajukan Material Request dari aplikasi Android trivo atau web, disetujui bertingkat, lalu dikeluarkan gudang ke project terkait.',
            'lanes' => ['mobile' => 'Teknisi', 'approver' => 'Atasan', 'warehouse' => 'Gudang'],
            'steps' => [
                [
                    'lane' => 'mobile',
                    'title' => 'Ajukan Material Request',
                    'text' => 'Pilih barang, jumlah/UoM, gudang, dan project dari aplikasi trivo atau web.',
                    'link' => $link($canReq, 'Permintaan barang', 'inventory.requests.index'),
                ],
                [
                    'lane' => 'approver',
                    'title' => 'Approval tahap 1 (Atasan)',
                    'text' => 'Atasan meninjau kebutuhan lapangan. Penolakan wajib disertai alasan.',
                    'link' => $link($canApprove, 'Antrean persetujuan', 'inventory.requests.index'),
                    'count' => $counts['pending'] ?? 0,
                ],
                [
                    'lane' => 'warehouse',
                    'title' => 'Approval tahap 2 (Gudang)',
                    'text' => 'Gudang memeriksa ketersediaan saldo per rak/bin sebelum menyetujui.',
                    'link' => $link($canReports, 'Stok saat ini', 'inventory.reports.current-stock'),
                ],
                [
                    'lane' => 'warehouse',
                    'title' => 'Serahkan barang keluar',
                    'text' => 'Gudang menyerahkan material dan otomatis mencatat Barang Keluar ke project. Pilih area/segmen ODN agar kabel terbaca per segmen di tab FTTH.',
                    'link' => $link($canTx, 'Barang keluar', 'inventory.transactions.issue'),
                    'count' => $counts['approved_mr'] ?? 0,
                ],
                [
                    'lane' => 'mobile',
                    'title' => 'Pantau status & retur',
                    'text' => 'Teknisi memantau status real-time di HP; sisa material dicatat lewat Retur.',
                    'link' => $link($canTx, 'Retur barang', 'inventory.transactions.return'),
                ],
            ],
            'notes' => [
                'Material Request dari aplikasi mobile trivo terhubung langsung dengan antrean persetujuan web dan notifikasi real-time.',
                'Saat barang diserahkan gudang, stok berkurang otomatis dengan biaya HPP sesuai metode valuasi aktif (FIFO / Weighted Average).',
            ],
        ],
        'procurement' => [
            'tab' => 'Pengadaan & GRN',
            'title' => 'Pengadaan, PO & Barang Masuk',
            'summary' => 'Dari pantauan stok minimum hingga Purchase Request, Purchase Order, penerimaan GRN, dan pembentukan batch valuasi.',
            'lanes' => ['warehouse' => 'Gudang', 'finance' => 'Finance', 'system' => 'Sistem'],
            'steps' => [
                [
                    'lane' => 'warehouse',
                    'title' => 'Cek Reorder Alert',
                    'text' => 'Pantau barang yang mencapai atau berada di bawah batas minimum stok.',
                    'link' => $link($canReports, 'Reorder alert', 'inventory.reports.reorder-alerts'),
                    'count' => $counts['low_stock'] ?? 0,
                ],
                [
                    'lane' => 'finance',
                    'title' => 'Ajukan & setujui PR',
                    'text' => 'Buat Purchase Request dan selesaikan persetujuan Atasan serta Finance.',
                    'link' => $link($canReq, 'Purchase Request', 'inventory.requests.index', ['type' => 'pr']),
                ],
                [
                    'lane' => 'finance',
                    'title' => 'Terbitkan & setujui PO',
                    'text' => 'Konversi PR menjadi Purchase Order ke supplier beserta harga dan UoM beli.',
                    'link' => $link($canReq, 'Purchase Order', 'inventory.purchase-orders.index'),
                    'count' => $counts['open_po'] ?? 0,
                ],
                [
                    'lane' => 'warehouse',
                    'title' => 'Terima barang (GRN)',
                    'text' => 'Catat penerimaan dari PO (parsial atau penuh) maupun GRN manual ke rak/bin.',
                    'link' => $link($canTx, 'Barang masuk (GRN)', 'inventory.transactions.grn'),
                ],
                [
                    'lane' => 'system',
                    'title' => 'Hitung FIFO & Avg Cost',
                    'text' => 'Sistem mengonversi UoM ke satuan dasar, memperbarui avg cost, dan membuat batch FIFO.',
                    'link' => $link($canReports, 'Nilai persediaan', 'inventory.reports.valuation'),
                ],
            ],
            'notes' => [
                'Penerimaan dari Purchase Order secara otomatis memperbarui sisa kuantitas PO hingga statusnya menjadi Diterima penuh.',
            ],
        ],
        'control' => [
            'tab' => 'Kontrol & opname',
            'title' => 'Kontrol Gudang, Opname & Tutup Buku',
            'summary' => 'Penjagaan akurasi stok antar gudang/rak, pemeriksaan fisik opname, analisis aging, dan penguncian periode tutup buku.',
            'lanes' => ['master' => 'Master', 'warehouse' => 'Gudang', 'audit' => 'Laporan'],
            'steps' => [
                [
                    'lane' => 'master',
                    'title' => 'Lengkapi master & UoM',
                    'text' => 'Atur item, kategori, konversi satuan, gudang/rak/bin, dan data supplier.',
                    'link' => $link($canMaster, 'Master barang', 'inventory.master.items'),
                ],
                [
                    'lane' => 'warehouse',
                    'title' => 'Transfer & retur stok',
                    'text' => 'Catat perpindahan antar gudang, retur supplier, maupun retur sisa lapangan.',
                    'link' => $link($canTx, 'Transfer gudang', 'inventory.transactions.transfer'),
                ],
                [
                    'lane' => 'warehouse',
                    'title' => 'Adjustment & opname',
                    'text' => 'Rekam koreksi selisih atau buat lembar Stock Opname lalu posting otomatis.',
                    'link' => $link($canTx, 'Stock opname', 'inventory.transactions.opname'),
                ],
                [
                    'lane' => 'audit',
                    'title' => 'Tinjau laporan stok',
                    'text' => 'Periksa Kartu Stok, Laporan Mutasi, Pemakaian Project, dan Aging / Slow Moving.',
                    'link' => $link($canReports, 'Kartu stok', 'inventory.reports.stock-card'),
                ],
                [
                    'lane' => 'master',
                    'title' => 'Tutup buku & audit log',
                    'text' => 'Kunci tanggal periode tutup buku, atur penomoran otomatis, dan cek log aktivitas.',
                    'link' => $link($canSettings, 'Pengaturan Inventory', 'inventory.settings.index'),
                ],
            ],
            'notes' => [
                'Pengaturan hak akses pengguna untuk modul Inventory dikelola terpusat melalui Portal Superuser › Role & Akses.',
            ],
        ],
    ];

    $requested = request()->query('p');
    $active = is_string($requested) && isset($processes[$requested]) ? $requested : 'technician';
    $process = $processes[$active];
@endphp
<x-layouts.app title="Alur proses">
    <x-page-head title="Alur proses" />

    <div class="panel">
        <nav class="tabs" aria-label="Proses">
            @foreach ($processes as $key => $tab)
                <a class="tab" href="{{ route('inventory.guide', ['p' => $key]) }}" @if ($key === $active) aria-current="true" @endif>{{ $tab['tab'] }}</a>
            @endforeach
        </nav>
        <div class="border-b border-line-2 px-4 py-3.5">
            <h2 class="panel-title">{{ $process['title'] }}</h2>
            <p class="text-[13px] text-muted">{{ $process['summary'] }}</p>
        </div>
        <x-process-flow :lanes="$process['lanes']" :steps="$process['steps']" />
        @if ($process['notes'])
            <ul class="grid gap-1.5 border-t border-line-2 px-4 py-3 text-[13px] text-muted">
                @foreach ($process['notes'] as $note)
                    <li>{{ $note }}</li>
                @endforeach
            </ul>
        @endif
    </div>
</x-layouts.app>
