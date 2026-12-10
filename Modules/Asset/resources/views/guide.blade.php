@php
    $link = fn (bool $allowed, string $label, string $route, array $params = []) => $allowed ? [$label, route($route, $params)] : null;
    $processes = [
        'purchase' => [
            'title' => 'Pengadaan aset', 'summary' => 'Dari barang dibeli sampai tercatat sebagai aset dengan nomornya sendiri.',
            'lanes' => ['user' => 'Pemakai', 'warehouse' => 'Gudang', 'system' => 'Sistem', 'finance' => 'Finance'],
            'steps' => [
                ['lane' => 'user', 'title' => 'Butuh barang', 'text' => 'Diajukan lewat permintaan aset, atau direncanakan oleh kepala divisi.'],
                ['lane' => 'warehouse', 'title' => 'Siapkan master', 'text' => 'Pastikan kategori dan item sudah ada. Kategori menentukan cara penyusutan.', 'link' => $link(\App\Services\AssetAccess::master(auth()->user(), 'items'), 'Item aset', 'asset.items')],
                ['lane' => 'finance', 'title' => 'Beli', 'text' => 'Pembelian lewat PO dan faktur pemasok.'],
                ['lane' => 'warehouse', 'title' => 'Catat aset masuk', 'text' => 'Pilih Project, item, jumlah, harga, nomor seri, garansi, dan cabang penerima.', 'link' => $link(\App\Services\AssetAccess::transaction(auth()->user(), 'in', write: true), 'Catat aset masuk', 'asset.transactions.create', ['type' => 'in', 'reason' => 'purchase'])],
                ['lane' => 'system', 'title' => 'Beri nomor aset', 'text' => 'Setiap unit mendapat nomor seperti LPT-260001, status tersedia, dan jadwal penyusutan.'],
                ['lane' => 'warehouse', 'title' => 'Tempel label', 'text' => 'Cetak nomor aset dan tempel di unitnya agar mudah dicek saat stock opname.'],
            ],
            'notes' => ['Barang di bawah nilai kapitalisasi perusahaan sebaiknya dicatat sebagai item dengan kategori tanpa penyusutan.'],
        ],
        'request' => [
            'title' => 'Permintaan dan serah terima', 'summary' => 'Karyawan meminta peralatan, gudang menyetujui dan menyerahkan dengan berita acara.',
            'lanes' => ['employee' => 'Karyawan', 'warehouse' => 'Gudang', 'system' => 'Sistem'],
            'steps' => [
                ['lane' => 'employee', 'title' => 'Minta aset', 'text' => 'Dari menu Aset saya atau aplikasi Android: barang, jumlah, kapan dibutuhkan, dan keperluannya.', 'link' => $link(\App\Services\AssetAccess::own(auth()->user()), 'Aset saya', 'asset.mine')],
                ['lane' => 'warehouse', 'title' => 'Setujui atau tolak', 'text' => 'Cek stok yang tersedia. Penolakan wajib diberi alasan.', 'link' => $link(\App\Services\AssetAccess::seesRequests(auth()->user()), 'Permintaan aset', 'asset.requests', ['status' => 'pending']), 'count' => $counts['pending']],
                ['lane' => 'warehouse', 'title' => 'Serahkan unit', 'text' => 'Tombol Serahkan membuka serah terima yang sudah terisi. Pilih unit dan kondisinya.', 'link' => $link(\App\Services\AssetAccess::seesRequests(auth()->user()), 'Siap diserahkan', 'asset.requests', ['status' => 'approved']), 'count' => $counts['waiting']],
                ['lane' => 'system', 'title' => 'Catat pemakai', 'text' => 'Status unit menjadi dipakai karyawan dan permintaan ditandai diserahkan.'],
                ['lane' => 'employee', 'title' => 'Tanda tangan BAST', 'text' => 'Berita acara dicetak dan ditandatangani karyawan, gudang, dan atasan.'],
                ['lane' => 'employee', 'title' => 'Kembalikan', 'text' => 'Saat tidak dipakai lagi atau keluar dari perusahaan, gudang mencatat pengembalian dan kondisinya.', 'link' => $link(\App\Services\AssetAccess::transaction(auth()->user(), 'assignment', write: true), 'Catat pengembalian', 'asset.transactions.create', ['type' => 'assignment', 'reason' => 'return'])],
            ],
            'notes' => ['Karyawan yang keluar harus mengembalikan semua aset sebelum gaji terakhir dibayar. Daftar aset yang dipegang ada di Serah terima karyawan.'],
        ],
        'transfer' => [
            'title' => 'Mutasi antar cabang', 'summary' => 'Memindahkan aset dari gudang ke basecamp atau sebaliknya.',
            'lanes' => ['origin' => 'Cabang asal', 'system' => 'Sistem', 'destination' => 'Cabang tujuan'],
            'steps' => [
                ['lane' => 'origin', 'title' => 'Catat aset keluar', 'text' => 'Alasan mutasi, pilih cabang tujuan dan unit yang dikirim. Cetak sebagai surat jalan.', 'link' => $link(\App\Services\AssetAccess::transaction(auth()->user(), 'out', write: true), 'Mutasi ke cabang lain', 'asset.transactions.create', ['type' => 'out', 'reason' => 'transfer'])],
                ['lane' => 'system', 'title' => 'Dalam mutasi', 'text' => 'Unit tidak bisa diserahkan atau dikirim lagi sampai diterima.', 'link' => $link(auth()->user()->can('asset.view'), 'Unit dalam mutasi', 'asset.assets.index', ['status' => 'in_transit']), 'count' => $counts['in_transit']],
                ['lane' => 'destination', 'title' => 'Terima mutasi', 'text' => 'Cek fisik dan kondisi, lalu catat aset masuk dengan alasan terima mutasi.', 'link' => $link(\App\Services\AssetAccess::transaction(auth()->user(), 'in', write: true), 'Terima mutasi', 'asset.transactions.create', ['type' => 'in', 'reason' => 'transfer_in'])],
                ['lane' => 'system', 'title' => 'Pindah lokasi', 'text' => 'Unit tersedia di cabang tujuan dan masuk hitungan stoknya.'],
            ],
            'notes' => ['Lokasi yang keliru tanpa barang berpindah dikoreksi lewat Penyesuaian, bukan mutasi.'],
        ],
        'trouble' => [
            'title' => 'Rusak, hilang, dihapus', 'summary' => 'Perbaikan, laporan kehilangan, dan penghapusan aset.',
            'lanes' => ['user' => 'Pemakai', 'warehouse' => 'Gudang', 'finance' => 'Finance'],
            'steps' => [
                ['lane' => 'user', 'title' => 'Lapor ke gudang', 'text' => 'Rusak atau hilang dilaporkan secepatnya beserta kronologinya.'],
                ['lane' => 'warehouse', 'title' => 'Kirim perbaikan', 'text' => 'Aset keluar dengan alasan perbaikan, isi nama bengkel atau vendor.', 'link' => $link(\App\Services\AssetAccess::transaction(auth()->user(), 'out', write: true), 'Kirim perbaikan', 'asset.transactions.create', ['type' => 'out', 'reason' => 'service']), 'count' => $counts['maintenance']],
                ['lane' => 'warehouse', 'title' => 'Atau catat hilang', 'text' => 'Pilih penyebab, pemakai yang bertanggung jawab, kronologi, dan ganti rugi bila ada.', 'link' => $link(\App\Services\AssetAccess::transaction(auth()->user(), 'lost', write: true), 'Laporkan hilang', 'asset.transactions.create', ['type' => 'lost', 'reason' => 'theft'])],
                ['lane' => 'finance', 'title' => 'Tetapkan ganti rugi', 'text' => 'Bila karena kelalaian, ganti rugi bisa dipotong dari gaji dalam batas aturan.'],
                ['lane' => 'warehouse', 'title' => 'Hapuskan', 'text' => 'Rusak berat atau tidak ekonomis diperbaiki: aset keluar dengan alasan dihapuskan atau dijual.', 'link' => $link(\App\Services\AssetAccess::transaction(auth()->user(), 'out', write: true), 'Hapuskan aset', 'asset.transactions.create', ['type' => 'out', 'reason' => 'disposal'])],
            ],
            'notes' => ['Aset yang ditemukan kembali dicatat lewat Penyesuaian dengan alasan aset hilang ditemukan.'],
        ],
        'depreciation' => [
            'title' => 'Depresiasi dan stock opname', 'summary' => 'Setiap akhir bulan, dan pemeriksaan fisik berkala.',
            'lanes' => ['finance' => 'Finance', 'system' => 'Sistem', 'warehouse' => 'Gudang'],
            'steps' => [
                ['lane' => 'finance', 'title' => 'Buka depresiasi', 'text' => 'Periksa rincian penyusutan bulan berikutnya yang belum dicatat.', 'link' => $link(\App\Services\AssetAccess::depreciation(auth()->user()), 'Depresiasi', 'asset.depreciation')],
                ['lane' => 'finance', 'title' => 'Catat bulan itu', 'text' => 'Bulan dicatat berurutan. Bulan terakhir bisa dibatalkan bila datanya keliru.'],
                ['lane' => 'system', 'title' => 'Perbarui nilai buku', 'text' => 'Akumulasi penyusutan tiap aset bertambah, nilai buku di overview ikut turun.'],
                ['lane' => 'warehouse', 'title' => 'Stock opname', 'text' => 'Cocokkan fisik dengan daftar aset per cabang. Unduh Excel untuk lembar hitung.', 'link' => $link(auth()->user()->can('asset.view'), 'Daftar aset', 'asset.assets.index', ['status' => 'held'])],
                ['lane' => 'warehouse', 'title' => 'Catat selisih', 'text' => 'Kondisi, lokasi, atau nilai yang berbeda dikoreksi lewat Penyesuaian.', 'link' => $link(\App\Services\AssetAccess::transaction(auth()->user(), 'adjustment', write: true), 'Penyesuaian', 'asset.transactions.create', ['type' => 'adjustment', 'reason' => 'condition'])],
            ],
            'notes' => ['Garis lurus membagi rata nilai yang disusutkan selama umur manfaat. Saldo menurun memakai dua kali tarif garis lurus dari nilai buku. Umur manfaat fiskal mengikuti PMK 72 tahun 2023.'],
        ],
    ];
    $process = $processes[$active];
@endphp
<x-layouts.app title="Alur proses aset">
    <x-page-head title="Alur proses aset" meta="Siapa melakukan apa, dari barang dibeli sampai dihapus dari daftar aset." />
    <div class="panel">
        <nav class="tabs" aria-label="Proses">
            @foreach ($available as $key)<a class="tab" href="{{ route('asset.guide', ['p' => $key]) }}" @if ($key === $active) aria-current="true" @endif>{{ $processes[$key]['title'] }}</a>@endforeach
        </nav>
        <div class="border-b border-line-2 px-4 py-3.5"><h2 class="panel-title">{{ $process['title'] }}</h2><p class="text-[13px] text-muted">{{ $process['summary'] }}</p></div>
        <x-process-flow :lanes="$process['lanes']" :steps="$process['steps']" />
        @if ($process['notes'])<ul class="grid gap-1.5 border-t border-line-2 px-4 py-3 text-[13px] text-muted">@foreach ($process['notes'] as $note)<li>{{ $note }}</li>@endforeach</ul>@endif
    </div>
</x-layouts.app>
