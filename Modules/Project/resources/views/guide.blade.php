@php
    $user = auth()->user();
    $modules = app(\App\Services\ModuleRegistry::class);
    $connections = app(\App\Services\ModuleConnections::class);
    $hrisActive = $connections->linked('hris', 'project');
    $assetActive = $connections->linked('asset', 'project');
    $accountingActive = $connections->linked('accounting', 'project');
    $reportActive = $modules->isActive('report');

    $canProjectManage = $user->can('project.manage');
    $canWorkSites = $hrisActive && $user->can('hris.work_sites.manage');
    $canHrisEmployees = $hrisActive && $user->can('hris.employee.view');
    $canPayroll = $hrisActive && $user->can('hris.payroll.view');
    $canAssets = $assetActive && $user->can('asset.view');
    $canAccounting = $accountingActive && $user->can('accounting.view');
    $canReport = $reportActive && $user->can('report.access');
    $canManage = $user->can('project.manage');

    $link = fn (bool $allowed, string $label, string $route, array $params = []) => $allowed ? [$label, route($route, $params)] : null;

    $processes = [
        'overview' => [
            'title' => 'Alur Utama Project',
            'summary' => 'Alur menyeluruh dari persiapan master data, inisiasi project, RAB, penugasan tim & aset, hingga evaluasi realisasi.',
            'lanes' => ['project' => 'Project', 'operations' => 'HRIS & Aset', 'finance' => 'Accounting'],
            'steps' => [
                [
                    'lane' => 'project',
                    'title' => 'Siapkan master data',
                    'text' => 'Lengkapi Client berkode, Jenis Project dengan kategori dan template jadwal, serta Lokasi Kerja HRIS yang aktif.',
                    'link' => $link($canProjectManage, 'Pengaturan Project', 'project.settings'),
                ],
                [
                    'lane' => 'project',
                    'title' => 'Daftarkan project',
                    'text' => 'Isi kode, Client, jenis, PIC, Lokasi Kerja HRIS, jadwal, nilai kontrak, dan pagu. Template jadwal jenisnya ikut tersalin.',
                    'link' => $link($canProjectManage, 'Tambah Project', 'project.create') ?? ['Daftar Project', route('project.projects')],
                ],
                [
                    'lane' => 'project',
                    'title' => 'Catat kontrak & termin',
                    'text' => 'Simpan kontrak, addendum, dan termin pembayaran beserta retensinya di tab Kontrak & SPK.',
                    'link' => ['Daftar Project', route('project.projects')],
                ],
                ...(
                    $canAccounting
                        ? [[
                            'lane' => 'project',
                            'title' => 'Susun RAB',
                            'text' => 'Rinci item, volume, harga satuan, dan akun beban untuk kontrol anggaran.',
                            'link' => ['RAB Project', route('project.rab.index')],
                        ]]
                        : []
                ),
                [
                    'lane' => 'operations',
                    'title' => 'Tautkan tim & aset',
                    'text' => 'Tugaskan karyawan, bentuk regu dengan mandor, dan alokasikan unit aset ke project yang berjalan.',
                    'link' => $link($canHrisEmployees, 'Karyawan HRIS', 'hris.employees.index') ?? $link($canAssets, 'Daftar Aset', 'asset.assets.index'),
                ],
                [
                    'lane' => 'project',
                    'title' => 'Jadwalkan & unggah SPK',
                    'text' => 'Atur Milestone, Timeline, Gantt Chart, Kalender, dan unggah SPK di tab Kontrak & SPK.',
                    'link' => ['Daftar Project', route('project.projects')],
                ],
                [
                    'lane' => 'project',
                    'title' => 'Opname, QC & BAST',
                    'text' => 'Opname progres bersama client, catat QC dan rework, lalu cetak BA progres dan BAST di tab Kualitas & BAST.',
                    'link' => ['Alur kualitas', route('project.guide', ['p' => 'quality'])],
                ],
                [
                    'lane' => 'finance',
                    'title' => 'Catat biaya & Bonus WO',
                    'text' => 'Tautkan transaksi Accounting ke project serta kelola Bonus WO di Payroll HRIS.',
                    'link' => $link($canAccounting, 'Accounting', 'accounting.index') ?? $link($canPayroll, 'Periode Gaji', 'hris.payroll.index'),
                ],
                [
                    'lane' => 'project',
                    'title' => 'Tinjau realisasi',
                    'text' => 'Pantau kurva S, RAB vs Aktual, margin, dan arus kas di tab Laporan, serta rekap semua project di Laporan Project.',
                    'link' => $link($canReport, 'Laporan Project', 'report.projects') ?? ['Overview Project', route('project.index')],
                ],
            ],
            'notes' => [
                'Satu Project dapat dihubungkan ke lebih dari satu Lokasi Kerja HRIS; data nonaktif tetap dipertahankan pada Project lama agar riwayat tidak berubah.',
                'Client memiliki kode unik tersendiri selain nama agar pencarian dan pengelompokan lebih konsisten.',
            ],
        ],
        'planning' => [
            'title' => 'Jadwal, RAB & SPK',
            'summary' => 'Perencanaan teknis, penyusunan anggaran rinci (RAB), pemantauan jadwal, dan arsip dokumen SPK/WO.',
            'lanes' => ['project' => 'Project', 'finance' => 'Anggaran & RAB'],
            'steps' => [
                [
                    'lane' => 'project',
                    'title' => 'Atur master & lokasi',
                    'text' => 'Siapkan Client berkode, Jenis Project beserta template jadwalnya, dan Lokasi Kerja HRIS sebelum input project.',
                    'link' => $link($canProjectManage, 'Jenis & Template', 'project.settings', ['types']) ?? $link($canWorkSites, 'Lokasi Kerja HRIS', 'hris.work-sites.index'),
                ],
                [
                    'lane' => 'finance',
                    'title' => 'Susun & revisi RAB',
                    'text' => 'Isi komponen anggaran per kategori dan simpan revisi tiap perubahan lingkup.',
                    'link' => $link($canAccounting, 'Buka RAB Project', 'project.rab.index'),
                ],
                [
                    'lane' => 'project',
                    'title' => 'Susun area & pekerjaan',
                    'text' => 'Bagi lokasi menjadi area atau cluster, lalu isi pekerjaan dengan volume target dan target produksi harian atau mingguan di tab Pekerjaan.',
                    'link' => ['Daftar Project', route('project.projects')],
                ],
                [
                    'lane' => 'project',
                    'title' => 'Susun Milestone & Timeline',
                    'text' => 'Tambahkan milestone serta tugas dan tandai selesai untuk hitung progres.',
                    'link' => ['Daftar Project', route('project.projects')],
                ],
                [
                    'lane' => 'project',
                    'title' => 'Pantau Gantt & Kalender',
                    'text' => 'Tinjau durasi pengerjaan bulanan di Gantt Chart serta jatuh tempo di Kalender.',
                ],
                [
                    'lane' => 'project',
                    'title' => 'Catat kontrak & termin',
                    'text' => 'Simpan kontrak dan addendum; nilai dan tanggal selesai terbaru menjadi acuan project. Bagi nilainya menjadi termin dan retensi.',
                ],
                [
                    'lane' => 'project',
                    'title' => 'Unggah dokumen SPK / WO',
                    'text' => 'Simpan nomor, tanggal terbit, nominal, dan berkas SPK/WO pada tab Kontrak & SPK.',
                ],
            ],
            'notes' => [
                'Nilai pagu anggaran pada profil Project dan rincian akun di RAB menjadi acuan pembandingan terhadap realisasi jurnal Accounting.',
            ],
        ],
        'operations' => [
            'title' => 'Lapangan, Tim & Bonus WO',
            'summary' => 'Koordinasi penugasan karyawan, alokasi peralatan lapangan, hingga perhitungan Bonus WO di penggajian HRIS.',
            'lanes' => ['project' => 'Project', 'hris' => 'HRIS & Payroll', 'asset' => 'Gudang & Aset'],
            'steps' => [
                [
                    'lane' => 'project',
                    'title' => 'Buka Project aktif',
                    'text' => 'Penugasan tim & aset aktif selama status Project Perencanaan, Berjalan, atau Ditunda.',
                    'link' => ['Daftar Project', route('project.projects')],
                ],
                [
                    'lane' => 'hris',
                    'title' => 'Tugaskan karyawan',
                    'text' => 'Tambahkan personel dari tab Tim pada detail Project atau form Karyawan HRIS.',
                    'link' => $link($canHrisEmployees, 'Daftar Karyawan', 'hris.employees.index'),
                ],
                [
                    'lane' => 'project',
                    'title' => 'Bentuk regu lapangan',
                    'text' => 'Kelompokkan karyawan project menjadi regu dengan satu mandor di tab Tim.',
                    'link' => ['Daftar Project', route('project.projects')],
                ],
                [
                    'lane' => 'asset',
                    'title' => 'Alokasikan aset project',
                    'text' => 'Tautkan unit aset tersedia lewat tab Aset atau transaksi masuk/keluar Aset.',
                    'link' => $link($canAssets, 'Daftar Aset', 'asset.assets.index'),
                ],
                [
                    'lane' => 'project',
                    'title' => 'Jalankan WO & lapor progres',
                    'text' => 'Buat Work Order untuk regu atau teknisi, laporkan volume harian dengan foto dan lokasi, dan catat kendala di tab Lapangan.',
                    'link' => ['Daftar Project', route('project.projects')],
                ],
                [
                    'lane' => 'hris',
                    'title' => 'Catat Bonus WO Project',
                    'text' => 'Buka Bonus WO pada Periode Gaji, atur skema, lalu isi jumlah WO dari WO Project yang selesai.',
                    'link' => $link($canPayroll, 'Periode Gaji', 'hris.payroll.index'),
                ],
                [
                    'lane' => 'hris',
                    'title' => 'Hitung gaji periode',
                    'text' => 'Jalankan Hitung Gaji agar Bonus WO masuk ke rincian gaji dan slip karyawan.',
                ],
            ],
            'notes' => [
                'Perubahan catatan Bonus WO pada periode berstatus terbuka akan menandai periode perlu dihitung ulang sebelum disetujui.',
            ],
        ],
        'quality' => [
            'title' => 'Kualitas & Serah Terima',
            'summary' => 'Dari volume lapangan menjadi opname yang disetujui client, QC dengan rework, hingga BA progres, BAST, dan arsip dokumen.',
            'lanes' => ['field' => 'Lapangan', 'project' => 'Project', 'client' => 'Client'],
            'steps' => [
                [
                    'lane' => 'field',
                    'title' => 'Lapor progres harian',
                    'text' => 'Volume terpasang per pekerjaan dicatat dengan foto dan lokasi di tab Lapangan.',
                    'link' => ['Daftar Project', route('project.projects')],
                ],
                [
                    'lane' => 'field',
                    'title' => 'Catat QC & rework',
                    'text' => 'Periksa hasil WO atau area memakai checklist. Butir tidak sesuai menjadi rework sampai ditandai selesai.',
                    'link' => $canManage ? ['Checklist QC', route('project.settings.qc')] : null,
                ],
                [
                    'lane' => 'project',
                    'title' => 'Buat & verifikasi opname',
                    'text' => 'Opname mengambil volume laporan sampai akhir periode. Tim memeriksa lalu memverifikasi volumenya.',
                    'link' => null,
                ],
                [
                    'lane' => 'client',
                    'title' => 'Persetujuan client',
                    'text' => 'Volume hasil opname bersama dicatat beserta nama wakil client dan tanggal persetujuan.',
                    'link' => null,
                ],
                [
                    'lane' => 'project',
                    'title' => 'Cetak BA progres & BAST',
                    'text' => 'BA progres dibuat dari opname yang disetujui. BAST I dan II dibuat saat serah terima dan akhir pemeliharaan.',
                    'link' => null,
                ],
                [
                    'lane' => 'project',
                    'title' => 'Arsipkan dokumen',
                    'text' => 'Unggah BA bertanda tangan, as-built drawing, laporan, dan perizinan di tab Kontrak & SPK.',
                    'link' => null,
                ],
            ],
            'notes' => [
                'Progres yang disetujui client tampil di Overview Project dan menjadi dasar penagihan termin.',
                'Opname yang sudah disetujui tidak bisa dihapus.',
            ],
        ],
        'ftth' => [
            'title' => 'Jaringan FTTH',
            'summary' => 'Homepass dan homeconnected per cluster, titik ODC/ODP/tiang dengan peta, rekap WO, dan kabel per segmen ODN.',
            'lanes' => ['setup' => 'Pengaturan', 'field' => 'Lapangan', 'warehouse' => 'Inventory'],
            'steps' => [
                [
                    'lane' => 'setup',
                    'title' => 'Tandai jenis FTTH',
                    'text' => 'Pilih Project FTTH pada Jenis Project agar tab FTTH muncul di project berjenis itu.',
                    'link' => $canManage ? ['Jenis Project', route('project.settings', 'types')] : null,
                ],
                [
                    'lane' => 'setup',
                    'title' => 'Susun cluster & target homepass',
                    'text' => 'Buat cluster atau segmen di tab Pekerjaan, lalu isi target homepass di tab FTTH.',
                    'link' => null,
                ],
                [
                    'lane' => 'field',
                    'title' => 'Petakan titik jaringan',
                    'text' => 'Catat OLT, ODC, closure, ODP, dan tiang dengan koordinat GPS dan pemakaian port.',
                    'link' => null,
                ],
                [
                    'lane' => 'warehouse',
                    'title' => 'Keluarkan kabel per segmen',
                    'text' => 'Saat mencatat barang keluar ke project, pilih area/segmen ODN agar pemakaian kabel terbaca per segmen.',
                    'link' => null,
                ],
                [
                    'lane' => 'field',
                    'title' => 'Selesaikan WO pasang baru',
                    'text' => 'WO pasang baru yang selesai di sebuah cluster menambah homeconnected cluster itu.',
                    'link' => null,
                ],
                [
                    'lane' => 'setup',
                    'title' => 'Update homepass & RFS',
                    'text' => 'Perbarui homepass tercapai dan tanggal RFS, lalu unduh KML untuk Google Earth atau My Maps.',
                    'link' => null,
                ],
            ],
            'notes' => [
                'Peta di tab FTTH adalah sketsa posisi relatif; klik titik untuk membuka lokasinya di Google Maps.',
            ],
        ],
        'finance' => [
            'title' => 'Keuangan & Evaluasi',
            'summary' => 'Pencatatan biaya, material, dan pendapatan per Project hingga pembandingan RAB vs Aktual dan Laporan Project.',
            'lanes' => ['finance' => 'Accounting', 'project' => 'Evaluasi Project'],
            'steps' => [
                [
                    'lane' => 'finance',
                    'title' => 'Posting transaksi Project',
                    'text' => 'Pilih Project saat catat jurnal, tagihan, invoice, kas, persediaan, atau anggaran.',
                    'link' => $link($canAccounting, 'Buka Accounting', 'accounting.index'),
                ],
                [
                    'lane' => 'project',
                    'title' => 'Cek persediaan & keuangan',
                    'text' => 'Tinjau pemakaian material dari Inventory terhadap BOQ, beban aktual, kas keluar, dan pagu di detail Project.',
                    'link' => ['Daftar Project', route('project.projects')],
                ],
                [
                    'lane' => 'project',
                    'title' => 'Ajukan & cairkan dana',
                    'text' => 'Tim mengajukan dana di tab Dana, pengelola project menyetujui, lalu Accounting mencairkan dan jurnal kasnya masuk ke project.',
                    'link' => ['Daftar Project', route('project.projects')],
                ],
                [
                    'lane' => 'finance',
                    'title' => 'Tagih termin & bayar subkon',
                    'text' => 'Buat invoice dari termin dan tagihan dari kontrak subkon. Status bayar dan retensi dibaca kembali dari Accounting.',
                    'link' => $link($canAccounting, 'Invoicing', 'accounting.index'),
                ],
                [
                    'lane' => 'finance',
                    'title' => 'Bandingkan RAB vs Aktual',
                    'text' => 'Pantau selisih tiap komponen RAB terhadap realisasi jurnal per akun beban.',
                    'link' => $link($canAccounting, 'RAB Project', 'project.rab.index'),
                ],
                [
                    'lane' => 'project',
                    'title' => 'Tinjau Overview & Laporan',
                    'text' => 'Buka tab Laporan project untuk kurva S, profitabilitas, arus kas, produktivitas regu, dan material vs BOQ. Laporan Project merangkum progres fisik terhadap rencana dan margin semua project.',
                    'link' => $link($canReport, 'Laporan Project', 'report.projects') ?? ['Overview Project', route('project.index')],
                ],
            ],
            'notes' => [
                'Pengaturan kewajiban memilih Project pada setiap formulir HRIS, Aset, dan Accounting dikelola oleh Super Admin melalui Opsi Project.',
            ],
        ],
    ];

    $requested = request()->query('p');
    $active = is_string($requested) && isset($processes[$requested]) ? $requested : 'overview';
    $process = $processes[$active];
@endphp
<x-layouts.app title="Alur proses Project">
    <x-page-head title="Alur proses Project" meta="Panduan alur kerja Modul Project dan integrasinya dengan HRIS, Aset, Accounting, dan Laporan." />
    <div class="panel">
        <nav class="tabs" aria-label="Alur proses Project">
            @foreach ($processes as $key => $tab)
                <a class="tab" href="{{ route('project.guide', ['p' => $key]) }}" @if ($key === $active) aria-current="true" @endif>{{ $tab['title'] }}</a>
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
