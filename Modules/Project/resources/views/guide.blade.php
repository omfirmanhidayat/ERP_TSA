@php
    $user = auth()->user();
    $modules = app(\App\Services\ModuleRegistry::class);
    $hrisActive = $modules->isActive('hris');
    $assetActive = $modules->isActive('asset');
    $accountingActive = $modules->isActive('accounting');
    $reportActive = $modules->isActive('report');

    $canProjectManage = $user->can('project.manage');
    $canWorkSites = $hrisActive && $user->can('hris.work_sites.manage');
    $canHrisEmployees = $hrisActive && $user->can('hris.employee.view');
    $canPayroll = $hrisActive && $user->can('hris.payroll.view');
    $canAssets = $assetActive && $user->can('asset.view');
    $canAccounting = $accountingActive && $user->can('accounting.view');
    $canReport = $reportActive && $user->can('report.access');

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
                    'text' => 'Lengkapi Client (kode & nama), Jenis Project, serta pastikan Lokasi Kerja HRIS yang akan dipakai sudah aktif.',
                    'link' => $link($canProjectManage, 'Pengaturan Project', 'project.settings'),
                ],
                [
                    'lane' => 'project',
                    'title' => 'Daftarkan project',
                    'text' => 'Isi kode, Client, Jenis Project, pilih satu atau lebih Lokasi Kerja HRIS, jadwal, ruang lingkup, dan pagu anggaran.',
                    'link' => $link($canProjectManage, 'Tambah Project', 'project.create') ?? ['Daftar Project', route('project.projects')],
                ],
                ...(
                    $canAccounting
                        ? [[
                            'lane' => 'project',
                            'title' => 'Susun RAB',
                            'text' => 'Rinci komponen material, jasa, dan beban berikut volume, harga satuan, serta akun beban untuk kontrol anggaran.',
                            'link' => ['RAB Project', route('project.rab.index')],
                        ]]
                        : []
                ),
                [
                    'lane' => 'operations',
                    'title' => 'Tautkan tim dan aset',
                    'text' => 'Tugaskan karyawan dari detail Project atau data Karyawan HRIS, dan alokasikan unit aset melalui detail Project atau transaksi Aset.',
                    'link' => $link($canHrisEmployees, 'Karyawan HRIS', 'hris.employees.index') ?? $link($canAssets, 'Daftar Aset', 'asset.assets.index'),
                ],
                [
                    'lane' => 'project',
                    'title' => 'Jadwalkan pekerjaan & unggah SPK',
                    'text' => 'Kelola Milestone dan tugas di Timeline, pantau durasi di Gantt Chart & Kalender, lalu unggah dokumen SPK/WO di tab SPK.',
                    'link' => ['Daftar Project', route('project.projects')],
                ],
                [
                    'lane' => 'finance',
                    'title' => 'Catat biaya & Bonus WO',
                    'text' => 'Tautkan project pada jurnal, tagihan, invoice, kas, atau persediaan di Accounting serta skema Bonus WO pada Periode Gaji HRIS.',
                    'link' => $link($canAccounting, 'Accounting', 'accounting.index') ?? $link($canPayroll, 'Periode Gaji', 'hris.payroll.index'),
                ],
                [
                    'lane' => 'project',
                    'title' => 'Tinjau realisasi',
                    'text' => 'Bandingkan progres milestone, RAB vs Aktual, pemakaian kas & beban, serta ringkasan portofolio pada Overview & Laporan Project.',
                    'link' => $link($canReport, 'Laporan Project', 'report.projects') ?? ['Overview Project', route('project.index')],
                ],
            ],
            'notes' => [
                'Satu Project dapat dihubungkan ke lebih dari satu Lokasi Kerja HRIS; data nonaktif tetap dipertahankan pada Project lama agar riwayat tidak berubah.',
                'Client kini memiliki kode unik tersendiri selain nama agar pencarian dan pengelompokan lebih konsisten.',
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
                    'text' => 'Pastikan Client berkode, Jenis Project, dan Lokasi Kerja HRIS tersedia sebelum membuat Project.',
                    'link' => $link($canWorkSites, 'Lokasi Kerja HRIS', 'hris.work-sites.index') ?? $link($canProjectManage, 'Client & Jenis', 'project.settings'),
                ],
                [
                    'lane' => 'finance',
                    'title' => 'Susun & revisi RAB',
                    'text' => 'Isi komponen anggaran per kategori dan tautkan akun beban. Simpan revisi setiap ada perubahan ruang lingkup.',
                    'link' => $link($canAccounting, 'Buka RAB Project', 'project.rab.index'),
                ],
                [
                    'lane' => 'project',
                    'title' => 'Susun Milestone & Timeline',
                    'text' => 'Tambahkan milestone dan tugas pada detail Project; tandai selesai untuk menghitung persentase progres secara otomatis.',
                    'link' => ['Daftar Project', route('project.projects')],
                ],
                [
                    'lane' => 'project',
                    'title' => 'Pantau Gantt & Kalender',
                    'text' => 'Tinjau rentang waktu pengerjaan per bulan melalui tab Gantt Chart dan jadwal jatuh tempo pada tab Kalender.',
                ],
                [
                    'lane' => 'project',
                    'title' => 'Unggah dokumen SPK / WO',
                    'text' => 'Simpan nomor, tanggal terbit, nominal, dan berkas PDF/gambar SPK pada tab SPK (izin dokumen) untuk arsip privat.',
                ],
            ],
            'notes' => [
                'Nilai pagu anggaran pada profil Project dan rincian akun di RAB menjadi acuan pembandingan terhadap realisasi jurnal Accounting.',
            ],
        ],
        'operations' => [
            'title' => 'Tim, Aset & Bonus WO',
            'summary' => 'Koordinasi penugasan karyawan, alokasi peralatan lapangan, hingga perhitungan Bonus WO di penggajian HRIS.',
            'lanes' => ['project' => 'Project', 'hris' => 'HRIS & Payroll', 'asset' => 'Gudang & Aset'],
            'steps' => [
                [
                    'lane' => 'project',
                    'title' => 'Buka detail Project aktif',
                    'text' => 'Penugasan tim dan penautan aset hanya tersedia selama status Project masih terbuka (Perencanaan, Berjalan, atau Ditunda).',
                    'link' => ['Daftar Project', route('project.projects')],
                ],
                [
                    'lane' => 'hris',
                    'title' => 'Tugaskan karyawan',
                    'text' => 'Tambahkan personel dari tab Tim pada Project atau saat mengisi form Karyawan di HRIS.',
                    'link' => $link($canHrisEmployees, 'Daftar Karyawan', 'hris.employees.index'),
                ],
                [
                    'lane' => 'asset',
                    'title' => 'Alokasikan aset project',
                    'text' => 'Tautkan unit aset yang berstatus tersedia/dipakai melalui tab Aset atau saat mencatat transaksi masuk/keluar aset.',
                    'link' => $link($canAssets, 'Daftar Aset', 'asset.assets.index'),
                ],
                [
                    'lane' => 'hris',
                    'title' => 'Catat Bonus WO Project',
                    'text' => 'Di menu Periode Gaji HRIS, buka Bonus WO untuk memilih aturan skema per Project, tim kerja, atau input work order karyawan.',
                    'link' => $link($canPayroll, 'Periode Gaji', 'hris.payroll.index'),
                ],
                [
                    'lane' => 'hris',
                    'title' => 'Hitung gaji periode',
                    'text' => 'Jalankan Hitung Gaji agar Bonus WO masuk ke komponen penghasilan kotor dan tampil terperinci pada tabel gaji serta slip.',
                ],
            ],
            'notes' => [
                'Perubahan catatan Bonus WO pada periode berstatus terbuka akan menandai periode perlu dihitung ulang sebelum disetujui.',
            ],
        ],
        'finance' => [
            'title' => 'Keuangan & Evaluasi',
            'summary' => 'Pencatatan biaya, material, dan pendapatan per Project hingga pembandingan RAB vs Aktual dan Laporan Project.',
            'lanes' => ['finance' => 'Accounting', 'project' => 'Evaluasi Project'],
            'steps' => [
                [
                    'lane' => 'finance',
                    'title' => 'Posting transaksi ke Project',
                    'text' => 'Pilih Project saat mencatat General Ledger, tagihan supplier, invoice pelanggan, kas/bank, mutasi persediaan, maupun anggaran.',
                    'link' => $link($canAccounting, 'Buka Accounting', 'accounting.index'),
                ],
                [
                    'lane' => 'project',
                    'title' => 'Periksa persediaan & keuangan',
                    'text' => 'Tab Persediaan menampilkan mutasi material, sedangkan tab Keuangan meringkas daftar jurnal, beban aktual, kas keluar, dan anggaran.',
                    'link' => ['Daftar Project', route('project.projects')],
                ],
                [
                    'lane' => 'finance',
                    'title' => 'Bandingkan RAB vs Aktual',
                    'text' => 'Pantau selisih tiap komponen anggaran RAB terhadap realisasi jurnal terposting berdasarkan akun beban dan Project terkait.',
                    'link' => $link($canAccounting, 'RAB Project', 'project.rab.index'),
                ],
                [
                    'lane' => 'project',
                    'title' => 'Tinjau Overview & Laporan',
                    'text' => 'Pantau distribusi status, agenda 30 hari, keterlibatan tim/aset, serta ekspor/evaluasi lintas Project dari Laporan Project.',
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
