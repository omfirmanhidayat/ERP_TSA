@php
    $user = auth()->user();
    $modules = app(\App\Services\ModuleRegistry::class);
    $connections = app(\App\Services\ModuleConnections::class);
    $hrisActive = $connections->linked('hris', 'project');
    $assetActive = $connections->linked('asset', 'project');
    $accountingActive = $connections->linked('accounting', 'project');
    $reportActive = $modules->isActive('report');

    $canProjectManage = $user->can('project.settings.manage');
    $canWorkSites = $hrisActive && $user->can('hris.work_sites.manage');
    $canHrisEmployees = $hrisActive && $user->can('hris.employee.view');
    $canPayroll = $hrisActive && $user->can('hris.payroll.view');
    $canAssets = $assetActive && $user->can('asset.view');
    $canAccounting = $accountingActive && $user->can('accounting.view');
    $canReport = $reportActive && $user->can('report.access');
    $canManage = $user->can('project.settings.manage');

    $link = fn (bool $allowed, string $label, string $route, array $params = []) => $allowed ? [$label, route($route, $params)] : null;

    $processes = [
        'overview' => [
            'title' => 'Tahapan Project',
            'summary' => 'Urutan kerja project sesuai tab di halaman project: Kontrak, Perencanaan, Pelaksanaan, Kualitas & Serah Terima, Biaya & Dana, lalu Laporan.',
            'lanes' => ['project' => 'Project', 'operations' => 'Lapangan, HRIS & Aset', 'finance' => 'Accounting'],
            'steps' => [
                [
                    'lane' => 'project',
                    'title' => 'Siapkan master data',
                    'text' => 'Lengkapi Client, Jenis Project beserta alurnya (NRO, IKR, Maintenance, Dismantle), komponen pekerjaan, tanda FTTH, template jadwal, dan checklist QC.',
                    'link' => $link($canProjectManage, 'Pengaturan Project', 'project.settings'),
                ],
                [
                    'lane' => 'project',
                    'title' => 'Daftarkan project',
                    'text' => 'Isi kode, Client, jenis, PIC, lokasi, dan tanggal. Template jadwal jenisnya ikut tersalin.',
                    'link' => $link($user->can('project.manage'), 'Tambah Project', 'project.create') ?? ['Daftar Project', route('project.projects')],
                ],
                [
                    'lane' => 'project',
                    'title' => '1 · Kontrak',
                    'text' => 'Catat kontrak, addendum, termin, SPK, subkon, dan dokumen lewat tombol Tambah di tahap Kontrak.',
                    'link' => ['Alur kontrak', route('project.guide', ['p' => 'contract'])],
                ],
                [
                    'lane' => 'project',
                    'title' => '2 · Perencanaan',
                    'text' => 'Susun milestone dan timeline, area atau cluster, ambil komponen pekerjaan dan isi volume targetnya, serta RAB.',
                    'link' => ['Alur perencanaan', route('project.guide', ['p' => 'planning'])],
                ],
                [
                    'lane' => 'operations',
                    'title' => '3 · Pelaksanaan',
                    'text' => 'Tugaskan tim dan aset, jalankan WO, lapor progres harian, catat kendala, dan pantau material.',
                    'link' => ['Alur pelaksanaan', route('project.guide', ['p' => 'operations'])],
                ],
                [
                    'lane' => 'project',
                    'title' => '4 · Kualitas & Serah Terima',
                    'text' => 'Opname bersama client, QC dan rework, lalu cetak BA progres, BAST I, dan BAST II.',
                    'link' => ['Alur kualitas', route('project.guide', ['p' => 'quality'])],
                ],
                [
                    'lane' => 'finance',
                    'title' => '5 · Biaya & Dana',
                    'text' => 'Ajukan dan cairkan dana, tagih termin, bayar subkon, dan bandingkan RAB dengan realisasi.',
                    'link' => ['Alur biaya', route('project.guide', ['p' => 'finance'])],
                ],
                [
                    'lane' => 'project',
                    'title' => 'Laporan',
                    'text' => 'Overview project menunjukkan status tiap tahap; tab Laporan berisi kurva S, profitabilitas, arus kas, dan produktivitas regu.',
                    'link' => $link($canReport, 'Laporan Project', 'report.projects') ?? ['Overview Project', route('project.index')],
                ],
            ],
            'notes' => [
                'Overview Project menampilkan hal yang perlu tindakan: opname menunggu client, dana menunggu persetujuan atau pencairan, kendala tingkat tinggi, WO lewat jadwal, dan project tanpa kontrak.',
                'Nominal uang hanya tampil untuk role yang diberi izin "Lihat nominal Project" di Role & Akses; role lain melihat Rp •••.',
            ],
        ],
        'contract' => [
            'title' => 'Kontrak & SPK',
            'summary' => 'Semua yang mengikat project secara tertulis: kontrak dan addendum, termin pembayaran, SPK, subkon atau mandor, dan dokumen.',
            'lanes' => ['project' => 'Project', 'finance' => 'Accounting'],
            'steps' => [
                [
                    'lane' => 'project',
                    'title' => 'Catat kontrak & addendum',
                    'text' => 'Nilai dan tanggal selesai dari kontrak atau addendum terbaru menjadi acuan project.',
                    'link' => ['Daftar Project', route('project.projects')],
                ],
                [
                    'lane' => 'project',
                    'title' => 'Bagi menjadi termin',
                    'text' => 'Isi porsi tiap termin, retensi, rencana tagih, dan syarat penagihan sampai totalnya 100%.',
                ],
                [
                    'lane' => 'project',
                    'title' => 'Unggah SPK',
                    'text' => 'Simpan nomor, tanggal, pemberi kerja, nilai, dan berkas SPK.',
                ],
                [
                    'lane' => 'project',
                    'title' => 'Kontrak subkon & mandor',
                    'text' => 'Catat pekerjaan yang diserahkan ke pihak ketiga beserta nilai dan retensinya.',
                ],
                [
                    'lane' => 'finance',
                    'title' => 'Invoice & tagihan',
                    'text' => 'Buat invoice dari termin dan catat tagihan subkon; status bayarnya dibaca kembali dari Accounting.',
                    'link' => $link($canAccounting, 'Accounting', 'accounting.index'),
                ],
                [
                    'lane' => 'project',
                    'title' => 'Arsipkan dokumen',
                    'text' => 'As-built, berita acara bertanda tangan, perizinan, dan berkas lain disimpan di bagian Dokumen.',
                ],
            ],
            'notes' => [
                'Semua isian di tahap Kontrak dibuka dari satu tombol Tambah, dan tiap bagian punya daftar sendiri yang bisa diurutkan per kolom.',
            ],
        ],
        'planning' => [
            'title' => 'Perencanaan',
            'summary' => 'Jadwal, area dan pekerjaan dengan volume target, serta anggaran rinci (RAB).',
            'lanes' => ['project' => 'Project', 'finance' => 'Anggaran & RAB'],
            'steps' => [
                [
                    'lane' => 'project',
                    'title' => 'Atur master & lokasi',
                    'text' => 'Siapkan Client, Jenis Project beserta template jadwalnya, dan Lokasi Kerja HRIS sebelum input project.',
                    'link' => $link($canProjectManage, 'Jenis & Template', 'project.settings', ['types']) ?? $link($canWorkSites, 'Lokasi Kerja HRIS', 'hris.work-sites.index'),
                ],
                [
                    'lane' => 'project',
                    'title' => 'Susun Milestone & Timeline',
                    'text' => 'Tambahkan milestone serta tugas dan tandai selesai untuk menghitung progres.',
                    'link' => ['Daftar Project', route('project.projects')],
                ],
                [
                    'lane' => 'project',
                    'title' => 'Pantau Gantt & Kalender',
                    'text' => 'Tinjau durasi pengerjaan di Gantt Chart serta jatuh tempo di Kalender.',
                ],
                [
                    'lane' => 'project',
                    'title' => 'Susun area & pekerjaan',
                    'text' => 'Bagi lokasi menjadi area atau cluster, lalu isi pekerjaan dengan volume target dan target produksi di tab Pekerjaan.',
                ],
                [
                    'lane' => 'finance',
                    'title' => 'Susun & revisi RAB',
                    'text' => 'Isi komponen anggaran per kategori, tautkan ke barang Inventory, dan simpan revisi tiap perubahan lingkup.',
                    'link' => $link($canAccounting && $user->can('project.amounts.view'), 'Buka RAB Project', 'project.rab.index'),
                ],
            ],
            'notes' => [
                'Pagu anggaran dan rincian RAB menjadi acuan pembandingan terhadap realisasi jurnal Accounting.',
            ],
        ],
        'operations' => [
            'title' => 'Pelaksanaan',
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
        'finance' => [
            'title' => 'Biaya, Dana & Laporan',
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
    ];

    $guide = fn (string $workflow, string $process) => route('project.guide', ['w' => $workflow, 'p' => $process]);
    $step = fn (string $lane, string $title, string $text, ?array $link = null) => ['lane' => $lane, 'title' => $title, 'text' => $text, 'link' => $link];
    $setup = fn (string $label) => $step('project', 'Siapkan master data', 'Buat Jenis Project dengan alur '.$label.', periksa komponen pekerjaan dan template jadwalnya, lalu Client dan checklist QC.', $link($canProjectManage, 'Pengaturan Project', 'project.settings'));
    $componentsFlow = function (string $workflow) use ($step) {
        $phases = \App\Services\ProjectComponents::DEFAULTS[$workflow];
        $lanes = collect(array_keys($phases))->mapWithKeys(fn (string $phase, int $index) => ['phase'.$index => $phase])->all();
        $steps = [];
        foreach (array_values($phases) as $index => $components) {
            foreach ($components as [$name, $unit, $daily]) {
                $steps[] = $step('phase'.$index, $name, 'Satuan '.$unit.($daily ? ' · target produksi '.$daily.' '.$unit.' per hari' : ' · tanpa target harian'));
            }
        }
        $tab = \App\Services\ProjectWorkflow::tabLabel($workflow, 'work', 'Pekerjaan');

        return [
            'title' => 'Komponen Pekerjaan',
            'summary' => 'Rincian pekerjaan standar '.\App\Services\ProjectWorkflow::TYPES[$workflow].' per tahap. Tiap project mengambil komponen yang dikerjakannya lalu mengisi volume targetnya.',
            'lanes' => $lanes,
            'steps' => $steps,
            'notes' => [
                'Komponen ini bawaan untuk Jenis Project baru. Hapus yang tidak dikerjakan atau tambah komponen sendiri di Pengaturan Project, kolom Komponen pekerjaan pada Jenis Project.',
                'Di project, buka tab '.$tab.' lalu pilih Ambil dari komponen dan isi volume target per area. Progres harian dilaporkan per komponen.',
                'Mengubah atau menghapus komponen tidak mengubah daftar pekerjaan project yang sudah dibuat.',
            ],
        ];
    };
    $register = fn (string $text) => $step('project', 'Daftarkan project', $text, $link($user->can('project.manage'), 'Tambah Project', 'project.create') ?? ['Daftar Project', route('project.projects')]);
    $roles = [
        'title' => 'Role & Akses',
        'summary' => 'Role bawaan Modul Project dan bagian pekerjaan masing-masing. Super Admin bisa mengubah centangnya di Role & Akses.',
        'lanes' => ['office' => 'Kantor project', 'field' => 'Lapangan', 'finance' => 'Accounting'],
        'steps' => [
            $step('office', 'Admin Project', 'Pengaturan Project, kontrak, termin, SPK, dokumen, perencanaan, dan menyusun opname atau rekon.', $user->can('access.manage') ? ['Role & Akses', route('access.index')] : null),
            $step('office', 'Project Manager', 'Seluruh tahap project: buat dan ubah project, setujui opname dan dana, berita acara, serta melihat nominal.'),
            $step('field', 'Waspang', 'Mengawasi lapangan: progres, WO atau tiket, kendala, jaringan FTTH, QC, opname, dan pengajuan dana.'),
            $step('field', 'Team Leader Lapangan', 'Menjalankan WO, order, atau tiket regunya, lapor progres dan kendala, serta mengajukan dana dan material.'),
            $step('office', 'QC Project', 'Memeriksa hasil kerja dengan checklist QC, menindaklanjuti rework, dan membuat berita acara.'),
            $step('finance', 'Finance', 'Mencairkan dana yang disetujui dan menagih termin; nominal hanya tampil untuk role dengan izin nominal.'),
        ],
        'notes' => [
            'Izin Project dirinci per bagian: pengaturan, kontrak, perencanaan, lapangan, jaringan FTTH, QC, opname, persetujuan opname, berita acara, dana, laporan, dan nominal.',
            'Role lama tetap memegang izin yang sama seperti sebelumnya; izin rinci diberikan otomatis kepada role yang sebelumnya memegang Kelola Project atau Catat Lapangan Project.',
        ],
    ];

    $flows = [
        'nro' => array_slice($processes, 0, 1, true) + ['components' => $componentsFlow('nro')] + $processes + ['roles' => $roles],
        'ikr' => [
            'overview' => [
                'title' => 'Tahapan Project',
                'summary' => 'IKR memasang layanan di rumah pelanggan. Pekerjaan datang sebagai order per pelanggan dan ditagih lewat rekon bulanan.',
                'lanes' => ['project' => 'Project', 'operations' => 'Lapangan & Gudang', 'finance' => 'Accounting'],
                'steps' => [
                    $setup('IKR'),
                    $register('Satu project per wilayah atau periode kontrak, misalnya IKR Bandung Timur 2027.'),
                    $step('project', '1 · Kontrak & PO', 'Catat kontrak induk atau PO, harga per SSL, dan termin bulanan.', ['Alur kontrak', $guide('ikr', 'contract')]),
                    $step('project', '2 · Order & Jadwal', 'Terima order pasang baru dengan nama pelanggan, ID layanan, dan alamat, lalu jadwalkan regu atau teknisi.', ['Alur order', $guide('ikr', 'orders')]),
                    $step('operations', '3 · Instalasi & Material', 'Teknisi memasang dan mengaktifkan layanan, mengambil drop cable dan ONT dari gudang, lalu menandai order selesai.'),
                    $step('project', '4 · QC & Aktivasi', 'QC hasil pasang dengan checklist; yang gagal masuk rework sampai lulus.'),
                    $step('finance', '5 · Rekon & Tagihan', 'Rekon order selesai tiap bulan sebagai opname, setujui client, cetak BA, lalu tagih termin.', ['Alur biaya', $guide('ikr', 'finance')]),
                    $step('project', 'Laporan', 'Order selesai per bulan, produktivitas teknisi dan regu, serta material per order.', $link($canReport, 'Laporan Project', 'report.projects') ?? ['Overview Project', route('project.index')]),
                ],
                'notes' => [
                    'Tab Lapangan project IKR terbuka di daftar Order Pelanggan; cari order dengan nama pelanggan atau ID layanan.',
                    'Order yang belum selesai melewati jadwal muncul di Perlu tindakan pada Overview Project.',
                    'Order selesai ikut dihitung untuk Bonus WO di Payroll HRIS.',
                ],
            ],
            'components' => $componentsFlow('ikr'),
            'orders' => [
                'title' => 'Order Pasang Baru',
                'summary' => 'Satu order adalah satu pelanggan, dari diterima sampai aktif dan direkon.',
                'lanes' => ['admin' => 'Admin Project', 'field' => 'Teknisi & regu', 'qc' => 'QC'],
                'steps' => [
                    $step('admin', 'Terima order', 'Buat order di tab Order Pelanggan: pelanggan, ID layanan, alamat, dan ODP.'),
                    $step('admin', 'Jadwalkan', 'Pilih tanggal, regu, dan teknisi. Jadwal tampil di Kalender.'),
                    $step('field', 'Ambil material', 'Ajukan permintaan barang ke gudang untuk drop cable, ONT, dan aksesori.'),
                    $step('field', 'Pasang & aktivasi', 'Lapor progres dengan foto dan lokasi GPS, lalu tandai order Selesai.'),
                    $step('qc', 'QC hasil pasang', 'Periksa dengan checklist QC; yang tidak sesuai masuk rework.'),
                    $step('admin', 'Rekon bulanan', 'Order selesai dalam periode disusun sebagai opname atau rekon untuk ditagih.'),
                ],
                'notes' => ['Order dengan kendala, misalnya ODP penuh atau pelanggan tidak di tempat, dicatat di Kendala agar terlihat di overview.'],
            ],
            'contract' => $processes['contract'],
            'finance' => $processes['finance'],
            'ftth' => $processes['ftth'],
            'roles' => $roles,
        ],
        'maintenance' => [
            'overview' => [
                'title' => 'Tahapan Project',
                'summary' => 'Maintenance dan troubleshoot menangani gangguan sebagai tiket dengan prioritas dan batas waktu SLA, ditagih per bulan.',
                'lanes' => ['project' => 'Project', 'operations' => 'Regu siaga', 'finance' => 'Accounting'],
                'steps' => [
                    $setup('Maintenance'),
                    $register('Satu project per kontrak pemeliharaan, misalnya Maintenance FTTH Cimahi 2027.'),
                    $step('project', '1 · Kontrak & SLA', 'Catat kontrak, termin bulanan, dan target SLA. Batas SLA tiket: Kritis 4 jam, Tinggi 8 jam, Sedang 24 jam, Rendah 72 jam.', ['Alur kontrak', $guide('maintenance', 'contract')]),
                    $step('project', '2 · Tiket & Penanganan', 'Catat tiket gangguan dengan prioritas dan waktu lapor; batas SLA dihitung otomatis.', ['Alur tiket', $guide('maintenance', 'tickets')]),
                    $step('operations', '3 · Tim & Material', 'Bentuk regu siaga, tugaskan aset kerja, dan siapkan material cadangan dari gudang.'),
                    $step('project', '4 · Verifikasi & BA', 'Verifikasi tiket yang ditutup dengan checklist, lalu buat BA pemeliharaan.'),
                    $step('finance', '5 · Biaya & Tagihan', 'Ajukan dana operasional dan tagih termin bulanan; capaian SLA menjadi dasar perhitungan denda bila ada.', ['Alur biaya', $guide('maintenance', 'finance')]),
                    $step('project', 'Laporan', 'Capaian SLA, tiket per penyebab, dan produktivitas regu.', $link($canReport, 'Laporan Project', 'report.projects') ?? ['Overview Project', route('project.index')]),
                ],
                'notes' => [
                    'Tiket yang masih terbuka setelah batas SLA ditandai Lewat SLA dan muncul di Perlu tindakan.',
                    'Isi penyebab dan tindakan saat menutup tiket agar gangguan berulang bisa dianalisis.',
                ],
            ],
            'components' => $componentsFlow('maintenance'),
            'tickets' => [
                'title' => 'Tiket Gangguan',
                'summary' => 'Dari laporan pelanggan atau NOC sampai tiket ditutup dan diverifikasi.',
                'lanes' => ['admin' => 'Admin / Helpdesk', 'field' => 'Regu siaga', 'qc' => 'Verifikasi'],
                'steps' => [
                    $step('admin', 'Terima laporan', 'Buat tiket: keluhan, pelanggan, ID layanan, lokasi, dan waktu lapor.'),
                    $step('admin', 'Tentukan prioritas', 'Prioritas menentukan batas SLA; tiket diurutkan dari yang paling mendesak.'),
                    $step('field', 'Tangani di lokasi', 'Regu atau teknisi yang ditugaskan memperbaiki dan melaporkan progres dengan foto.'),
                    $step('field', 'Tutup tiket', 'Tandai Selesai dan isi penyebab serta tindakan. Waktu selesai dibandingkan dengan batas SLA.'),
                    $step('qc', 'Verifikasi', 'Periksa hasil perbaikan dengan checklist; buka rework bila gangguan belum hilang.'),
                ],
                'notes' => [],
            ],
            'contract' => $processes['contract'],
            'finance' => $processes['finance'],
            'roles' => $roles,
        ],
        'dismantle' => [
            'overview' => [
                'title' => 'Tahapan Project',
                'summary' => 'Dismantle membongkar jaringan atau perangkat, mengembalikan material ke gudang, dan ditutup dengan BA dismantle.',
                'lanes' => ['project' => 'Project', 'operations' => 'Lapangan & Gudang', 'finance' => 'Accounting'],
                'steps' => [
                    $setup('Dismantle'),
                    $register('Satu project per paket bongkar, misalnya Dismantle Kabel Udara Ruas A.'),
                    $step('project', '1 · Kontrak & Izin', 'Catat kontrak atau SPK bongkar dan unggah izin di dokumen kategori Perizinan.', ['Alur kontrak', $guide('dismantle', 'contract')]),
                    $step('project', '2 · Survei & Daftar Bongkar', 'Survei lokasi, buat area, lalu ambil komponen bongkar dan isi volumenya (meter kabel, batang tiang, unit ODP).'),
                    $step('operations', '3 · Pembongkaran', 'Jalankan WO bongkar per lokasi dan lapor volume terbongkar setiap hari.'),
                    $step('operations', '4 · Pengembalian Material', 'Gudang mencatat material bongkaran sebagai Retur dari Lapangan ke project ini.', ['Alur pengembalian', $guide('dismantle', 'recovery')]),
                    $step('project', '5 · BA Dismantle', 'Periksa lokasi bersih dengan checklist, lalu cetak BA dismantle.'),
                    $step('finance', '6 · Biaya & Tagihan', 'Ajukan dana operasional dan tagih termin sesuai BA.', ['Alur biaya', $guide('dismantle', 'finance')]),
                ],
                'notes' => ['Progres dismantle dihitung dari volume terbongkar terhadap daftar bongkar di tab Daftar Bongkar.'],
            ],
            'components' => $componentsFlow('dismantle'),
            'recovery' => [
                'title' => 'Pengembalian Material',
                'summary' => 'Material hasil bongkar kembali ke gudang dan tercatat per project, tanpa dicatat dua kali.',
                'lanes' => ['field' => 'Lapangan', 'warehouse' => 'Gudang (Inventory)', 'project' => 'Project'],
                'steps' => [
                    $step('field', 'Kumpulkan & data', 'Pisahkan material yang masih layak dan yang rusak per lokasi bongkar.'),
                    $step('warehouse', 'Retur dari Lapangan', 'Gudang mencatat penerimaan di Inventory dengan jenis Retur dari Lapangan dan memilih project ini.'),
                    $step('project', 'Pantau Material Kembali', 'Tab Material Kembali membaca jumlah yang sudah diterima gudang dari Inventory.'),
                    $step('project', 'Lampirkan ke BA', 'Jumlah material kembali menjadi lampiran BA dismantle.'),
                ],
                'notes' => ['Data material tetap milik Inventory; Modul Project hanya membacanya saat Inventory terhubung.'],
            ],
            'contract' => $processes['contract'],
            'finance' => $processes['finance'],
            'roles' => $roles,
        ],
    ];

    $workflow = request()->query('w');
    $workflow = is_string($workflow) && isset($flows[$workflow]) ? $workflow : 'nro';
    $processes = $flows[$workflow];

    $requested = request()->query('p');
    $active = is_string($requested) && isset($processes[$requested]) ? $requested : 'overview';
    $process = $processes[$active];
@endphp
<x-layouts.app title="Alur proses Project">
    <x-page-head title="Alur proses Project" meta="Panduan alur kerja Modul Project dan integrasinya dengan HRIS, Aset, Accounting, dan Laporan." />
    <div class="panel">
        <nav class="tabs" aria-label="Jenis project">
            @foreach (\App\Services\ProjectWorkflow::TYPES as $key => $label)
                <a class="tab" href="{{ route('project.guide', ['w' => $key]) }}" @if ($key === $workflow) aria-current="true" @endif>{{ $label }}</a>
            @endforeach
        </nav>
        <div class="border-b border-line-2 bg-mist/50 px-4 py-2.5">
            <p class="text-[13px] text-muted">{{ \App\Services\ProjectWorkflow::DESCRIPTIONS[$workflow] }}</p>
            <nav class="mt-2 flex flex-wrap gap-1.5" aria-label="Alur proses Project">
                @foreach ($processes as $key => $tab)
                    <a @class(['rounded-full px-3 py-1 text-[13px] font-medium', 'bg-surface text-fiber-ink shadow-sm ring-1 ring-fiber/20' => $key === $active, 'text-muted hover:bg-surface hover:text-ink' => $key !== $active]) href="{{ route('project.guide', ['w' => $workflow, 'p' => $key]) }}" @if ($key === $active) aria-current="true" @endif>{{ $tab['title'] }}</a>
                @endforeach
            </nav>
        </div>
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
