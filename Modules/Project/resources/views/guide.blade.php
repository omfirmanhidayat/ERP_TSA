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
                    'text' => 'Pilih alur project (NRO, IKR, Maintenance, atau Dismantle), lalu isi kode, Client, jenis, PIC, lokasi, dan tanggal. Di panel Tahapan & bagian, hilangkan centang tahapan, tab, atau bagian yang tidak dipakai. Template jadwal jenisnya ikut tersalin.',
                    'link' => $link($user->can('project.manage'), 'Tambah Project', 'project.create') ?? ['Daftar Project', route('project.projects')],
                ],
                [
                    'lane' => 'project',
                    'title' => '1 · Kontrak',
                    'text' => 'Catat kontrak, addendum, PO, termin, SPK, subkon, dan dokumen lewat tombol Tambah di tahap Kontrak.',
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
                'Tahapan, tab, dan bagian di dalam tab (misalnya PO, Termin, atau Subkon di Kontrak; Progres harian atau Kendala di Lapangan) bisa disembunyikan per project lewat Ubah Project. Data yang sudah tercatat tidak terhapus dan muncul lagi saat dicentang kembali.',
                'Nominal uang hanya tampil untuk role yang diberi izin "Lihat nominal Project" di Role & Akses; role lain melihat Rp •••.',
            ],
        ],
        'contract' => [
            'title' => 'Kontrak & SPK',
            'summary' => 'Semua yang mengikat project secara tertulis: kontrak dan addendum, PO, termin pembayaran, SPK, subkon atau mandor, dan dokumen. Bagian yang tidak dipakai bisa disembunyikan per project.',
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
                    'title' => 'Unggah PO & SPK',
                    'text' => 'Simpan nomor, tanggal, pemberi kerja, nilai, dan berkas PO atau SPK. PO dan SPK tercatat di bagian masing-masing; nomornya tidak boleh sama.',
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
    $register = fn (string $text) => $step('project', 'Daftarkan project', $text.' Pilih alurnya di form project, lalu centang tahapan, tab, dan bagian yang dipakai.', $link($user->can('project.manage'), 'Tambah Project', 'project.create') ?? ['Daftar Project', route('project.projects')]);
    $roles = [
        'title' => 'Role & Akses',
        'summary' => 'Role bawaan Modul Project dan bagian pekerjaan masing-masing. Super Admin bisa mengubah centangnya di Role & Akses.',
        'lanes' => ['office' => 'Kantor project', 'field' => 'Lapangan', 'finance' => 'Keuangan & Payroll'],
        'steps' => [
            $step('office', 'Project Manager', 'Seluruh tahap: project, kontrak, tarif, dispatch, QC, rekon, tagihan, fee teknisi, persetujuan opname dan dana, serta melihat nominal dan profitabilitas.', $user->can('access.manage') ? ['Role & Akses', route('access.index')] : null),
            $step('office', 'Admin Project', 'Pengaturan, kontrak, model tagih & tarif, inbox & impor WO, dispatch, pelanggan aktif, rekonsiliasi, penagihan, dan rekap fee.'),
            $step('office', 'QC Project', 'Memeriksa evidence WO yang di-closing teknisi: lulus, tolak untuk rework, atau buka kembali tiket; checklist QC dan berita acara.'),
            $step('field', 'Waspang', 'Mengawasi lapangan: dispatch, QC evidence, material & perangkat, progres, kendala, jaringan FTTH, opname, rekon, dan pengajuan dana.'),
            $step('field', 'Team Leader Lapangan', 'Dispatch regunya, mengerjakan WO lewat WO Saya, mencatat material dan perangkat, lapor progres, serta mengajukan dana dan material.'),
            $step('field', 'Teknisi Project', 'Hanya WO Saya: membuka order yang ditugaskan ke dirinya atau regunya, mengisi evidence, foto, material, perangkat, lalu closing. Tidak melihat daftar project.'),
            $step('finance', 'Finance', 'Mencairkan dana, mencatat invoice dan pembayaran di Accounting; nominal hanya tampil untuk role dengan izin nominal.'),
            $step('finance', 'HR / Payroll', 'Menerima jumlah WO dibayar dari tab Fee Teknisi ke Bonus WO, lalu memproses persetujuan dan slip gaji.'),
        ],
        'notes' => [
            'Izin Project dirinci per bagian: pengaturan, kontrak, perencanaan, lapangan, WO & material, kualitas, rekon & tagihan & fee, dana, laporan, dan nominal.',
            'Izin baru diberikan otomatis kepada role yang memegang izin asalnya: dispatch, WO Saya, dan material ke pemegang Catat lapangan; QC evidence ke pemegang Catat QC; tarif, pelanggan, dan penagihan ke pemegang Kelola kontrak; rekon ke pemegang opname; fee teknisi ke pemegang Kelola project.',
        ],
    ];
    $orderFlow = fn (string $workflow, string $noun) => [
        'title' => $workflow === 'maintenance' ? 'Tiket Gangguan' : ($workflow === 'dismantle' ? 'WO Dismantle' : 'Work Order'),
        'summary' => 'Satu '.$noun.' dari masuk inbox sampai lulus QC. Setiap langkah tercatat di riwayat order.',
        'lanes' => ['admin' => 'Admin / Dispatcher', 'field' => 'Teknisi (WO Saya)', 'qc' => 'QC'],
        'steps' => array_values(array_filter([
            $step('admin', 'Inbox', 'Order masuk lewat impor Excel dari ISP (No Order, pelanggan, ID layanan, alamat, jenis = kode tarif, area'.($workflow === 'dismantle' ? ', SN ONT' : '').') atau dibuat manual. Nomor order yang sudah ada dilewati.'),
            $step('admin', 'Validasi', 'Periksa data order di Inbox lalu Validasi. Order manual langsung tervalidasi.'),
            $step('admin', 'Dispatch & jadwal', 'Pilih tanggal dan regu atau teknisi di detail order. Pending dan Jadwal ulang tersedia bila pelanggan belum siap.'),
            $step('field', 'Kerjakan', 'Teknisi membuka WO Saya, menekan Mulai, lalu mengisi evidence: '.match ($workflow) {
                'ikr' => 'ODP & port, SN ONT, redaman, koordinat, material terpakai, dan foto wajib sesuai tarif.',
                'maintenance' => 'penyebab & tindakan, redaman, foto sebelum dan sesudah, serta material atau perangkat yang diganti.',
                'dismantle' => 'status tiap SN (berhasil, gagal, hilang, rusak), kondisi, foto perangkat, dan BA pelanggan. Kunjungan gagal dicatat dengan alasan, foto, dan koordinat sebagai dasar menolak penalti.',
                default => 'checklist, foto, dan material.',
            }),
            $step('field', 'Closing', 'Closing ditolak selama foto wajib atau data utama belum lengkap. Order berpindah ke Menunggu QC.'),
            $step('qc', 'QC evidence', 'QC melihat foto dan data lalu Lulus QC (order Selesai, waktu selesai = waktu closing) atau Tolak dengan alasan sehingga teknisi rework.'),
            $workflow === 'maintenance' ? $step('qc', 'Reopen', 'Tiket yang gangguannya muncul lagi dibuka kembali dan dihitung sebagai repeat issue.') : null,
        ])),
        'notes' => array_values(array_filter([
            'Harga, SLA respons/penyelesaian, denda, dan foto wajib diambil dari tarif yang dipilih di order (Kontrak › Model tagih & tarif).',
            $workflow === 'maintenance' ? 'Batas SLA = waktu lapor + SLA penyelesaian tarif, atau dari prioritas bila order tanpa tarif.' : null,
            $workflow === 'dismantle' ? 'Dismantle lingkup Jaringan dikerjakan seperti NRO: progres fisik per komponen bongkar dan opname.' : null,
            'Teknisi dengan role Teknisi Project hanya melihat order miliknya atau regunya.',
        ])),
    ];
    $closingFlow = fn (string $workflow) => [
        'title' => 'Rekon, Tagihan & Fee',
        'summary' => 'Penutupan bulanan: order yang lulus QC dicocokkan dengan data ISP, ditagih sesuai model penagihan kontrak, lalu fee teknisi dikirim ke Payroll.',
        'lanes' => ['project' => 'Admin Project', 'client' => 'Client / ISP', 'finance' => 'Accounting & Payroll'],
        'steps' => array_values(array_filter([
            $workflow === 'maintenance' ? $step('project', 'Pelanggan aktif', 'Kontrak flat: impor snapshot pelanggan aktif dari ISP tiap bulan di tab Pelanggan Aktif. Selisih bulan ke bulan (baru dan berhenti) tampil otomatis.') : null,
            $step('project', 'Buat rekonsiliasi', 'Pilih periode sampai tanggal cut-off. Rekon berisi order lulus QC dalam periode ditambah order pending dari rekon sebelumnya (carry-over).'),
            $step('project', 'Cocokkan dengan ISP', 'Unggah export status ISP. Hasil otomatis: Valid, Reject, Pending, Tidak ada di ISP, atau Tidak ada di tracker. Koreksi baris yang perlu.'),
            $step('client', 'BA rekon disepakati', 'Cetak BA rekon, minta tanda tangan client, lalu catat tanggal dan penanda tangannya. Hasil terkunci.'),
            $step('project', 'Buat tagihan', match ($workflow) {
                'maintenance' => 'Per tiket: tiket valid × harga − denda lewat SLA. Flat: pelanggan aktif × tarif per pelanggan − penalti SLA.',
                'dismantle' => 'Tarif berhasil untuk perangkat yang ditarik, tarif gagal bila tidak ada yang berhasil, dikurangi penalti perangkat hilang tanpa bukti kunjungan gagal.',
                default => 'WO valid × harga satuan per jenis − denda.',
            }),
            $step('project', 'Dokumen & kirim', 'Centang dokumen (invoice, faktur pajak, BA rekon, rekap, laporan SLA, BAST, BA perangkat), isi nomor invoice dan faktur, status kirim, jatuh tempo, dan follow-up.'),
            $step('finance', 'Fee teknisi', 'Tab Fee Teknisi: WO valid per teknisi dikurangi reject, lalu Kirim ke Bonus WO periode gaji. Persetujuan dan slip gaji di Payroll HRIS.'),
            $step('finance', 'Profitabilitas', 'Pendapatan tagihan dibandingkan fee teknisi, material dari Inventory, dan dana operasional per bulan; biaya per order'.($workflow === 'maintenance' ? ' dan tiket per 1.000 pelanggan.' : '.')),
        ])),
        'notes' => [
            'Model penagihan dipilih di Kontrak › Model tagih & tarif: Per WO (IKR), Per termin (NRO), Per tiket, atau Flat per pelanggan aktif. Satu mesin tagihan memakai rumus sesuai model.',
            'Rekon yang sudah ditagih tidak bisa dihapus; tagihan yang sudah dibuat tidak berubah bila tarif diubah.',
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
                    $step('project', '1 · Kontrak & PO', 'Catat kontrak induk atau PO, lalu di Model tagih & tarif: model Per WO, cut-off, jatuh tempo, dan harga satuan per jenis WO beserta SLA, denda, dan foto wajib.', ['Alur kontrak', $guide('ikr', 'contract')]),
                    $step('project', '2 · Order & Jadwal', 'Impor order ISP dari Excel ke Inbox, validasi, lalu dispatch ke regu atau teknisi dengan jadwal. Area kerja dan mandor diatur di tab Tim.', ['Alur work order', $guide('ikr', 'orders')]),
                    $step('operations', '3 · Instalasi & Material', 'Teknisi mengerjakan di WO Saya: ODP & port, SN ONT, redaman, koordinat, material, dan foto evidence, lalu closing. Material diserahkan dan diretur lewat Inventory.'),
                    $step('project', '4 · QC & Aktivasi', 'QC memeriksa evidence: Lulus QC menjadikan order Selesai, Tolak mengembalikannya ke teknisi untuk rework.'),
                    $step('finance', '5 · Rekon & Tagihan', 'Rekon per cut-off dengan export ISP, BA rekon, tagihan WO valid × harga − denda, lalu fee teknisi ke Payroll.', ['Alur rekon & tagihan', $guide('ikr', 'closing')]),
                    $step('project', 'Laporan', 'Order selesai per bulan, produktivitas teknisi dan regu, serta material per order.', $link($canReport, 'Laporan Project', 'report.projects') ?? ['Overview Project', route('project.index')]),
                ],
                'notes' => [
                    'Tab Lapangan project IKR terbuka di daftar Order Pelanggan; cari order dengan nama pelanggan atau ID layanan.',
                    'Order yang belum selesai melewati jadwal muncul di Perlu tindakan pada Overview Project.',
                    'Fee teknisi dihitung dari WO lulus QC dikurangi reject lalu dikirim ke Bonus WO di Payroll HRIS.',
                ],
            ],
            'components' => $componentsFlow('ikr'),
            'orders' => $orderFlow('ikr', 'work order pasang baru'),
            'closing' => $closingFlow('ikr'),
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
                    $step('project', '1 · Kontrak & SLA', 'Pilih model tagih: Per tiket (harga per jenis tiket) atau Flat per pelanggan aktif (misalnya Rp7.000 per pelanggan per bulan). Isi target SLA, lalu tarif dengan SLA respons, penyelesaian, dan denda.', ['Alur kontrak', $guide('maintenance', 'contract')]),
                    $step('project', 'Pelanggan aktif', 'Kontrak flat: impor snapshot pelanggan aktif dari ISP tiap bulan; histori dan selisihnya tampil di tab Pelanggan Aktif.'),
                    $step('project', '2 · Tiket & Penanganan', 'Tiket masuk lewat impor atau manual, didispatch ke regu siaga, dikerjakan di WO Saya, lalu lulus QC atau dibuka kembali (reopen).', ['Alur tiket', $guide('maintenance', 'tickets')]),
                    $step('project', 'Preventive maintenance', 'Jadwalkan kunjungan rutin per ODP/ODC atau area di tab Preventive; realisasi dibandingkan rencana per bulan.'),
                    $step('operations', '3 · Tim & Material', 'Bentuk regu siaga per area, atur stok minimum material per area, dan catat perangkat yang diganti di tiket.'),
                    $step('project', '4 · Monitoring SLA', 'Tab SLA: MTTR, kepatuhan respons dan penyelesaian, repeat issue, dan penalti otomatis dari tiket yang lewat batas.'),
                    $step('finance', '5 · Rekon & Tagihan', 'Rekon bulanan, BA rekon, tagihan per tiket atau flat × pelanggan aktif − penalti SLA, fee teknisi, dan profitabilitas.', ['Alur rekon & tagihan', $guide('maintenance', 'closing')]),
                    $step('project', 'Laporan', 'Capaian SLA, tiket per penyebab, tiket per 1.000 pelanggan, dan produktivitas regu.', $link($canReport, 'Laporan Project', 'report.projects') ?? ['Overview Project', route('project.index')]),
                ],
                'notes' => [
                    'Tiket yang masih terbuka setelah batas SLA ditandai Lewat SLA dan muncul di Perlu tindakan.',
                    'Isi penyebab dan tindakan saat menutup tiket agar gangguan berulang bisa dianalisis.',
                ],
            ],
            'components' => $componentsFlow('maintenance'),
            'tickets' => $orderFlow('maintenance', 'tiket gangguan'),
            'closing' => $closingFlow('maintenance'),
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
                    $step('project', '1 · Kontrak & Izin', 'Catat kontrak atau SPK bongkar, unggah izin, lalu isi tarif berhasil, tarif kunjungan gagal, dan penalti perangkat hilang.', ['Alur kontrak', $guide('dismantle', 'contract')]),
                    $step('project', '2 · Survei & Daftar Bongkar', 'Survei lokasi, buat area, lalu ambil komponen bongkar dan isi volumenya (meter kabel, batang tiang, unit ODP).'),
                    $step('operations', '3 · Pembongkaran', 'Lingkup Pelanggan: WO tarik perangkat per SN dikerjakan di WO Saya dengan status berhasil, gagal, hilang, atau rusak. Lingkup Jaringan: lapor volume terbongkar setiap hari.', ['Alur WO dismantle', $guide('dismantle', 'orders')]),
                    $step('operations', '4 · Perangkat & Material', 'Serahkan perangkat yang ditarik ke ISP dengan BA pengembalian; catat salvage kabel dan material (ke ISP, stok, atau scrap). Retur ke gudang tetap lewat Inventory.', ['Alur pengembalian', $guide('dismantle', 'recovery')]),
                    $step('project', '5 · BA Dismantle', 'Periksa lokasi bersih dengan checklist, lalu cetak BA dismantle.'),
                    $step('finance', '6 · Rekon & Tagihan', 'Rekon perangkat dengan data ISP, tagih tarif berhasil atau gagal dikurangi penalti, dan pantau retrieval rate.', ['Alur rekon & tagihan', $guide('dismantle', 'closing')]),
                ],
                'notes' => ['Progres dismantle dihitung dari volume terbongkar terhadap daftar bongkar di tab Daftar Bongkar.'],
            ],
            'components' => $componentsFlow('dismantle'),
            'orders' => $orderFlow('dismantle', 'WO tarik perangkat'),
            'closing' => $closingFlow('dismantle'),
            'recovery' => [
                'title' => 'Pengembalian Material',
                'summary' => 'Material hasil bongkar kembali ke gudang dan tercatat per project, tanpa dicatat dua kali.',
                'lanes' => ['field' => 'Lapangan', 'warehouse' => 'Gudang (Inventory)', 'project' => 'Project'],
                'steps' => [
                    $step('field', 'Kumpulkan & data', 'Pisahkan material yang masih layak dan yang rusak per lokasi bongkar.'),
                    $step('warehouse', 'Retur dari Lapangan', 'Gudang mencatat penerimaan di Inventory dengan jenis Retur dari Lapangan dan memilih project ini.'),
                    $step('project', 'Pantau Material & Perangkat', 'Tab Material & Perangkat membaca jumlah yang sudah diterima gudang dari Inventory, daftar SN yang ditarik, dan retrieval rate.'),
                    $step('project', 'BA pengembalian perangkat', 'Pilih perangkat berhasil ditarik yang belum diserahkan, isi penerima di ISP, lalu cetak BA pengembalian.'),
                    $step('project', 'Salvage', 'Catat material hasil bongkar dengan kondisi dan tujuannya: kembali ke ISP, masuk stok, atau scrap.'),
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
