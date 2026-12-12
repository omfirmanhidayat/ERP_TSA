@php
    $settings = auth()->user()->can('hris.settings.manage');
    $own = (bool) auth()->user()->employee;
    $hr = fn (string $label, string $route, array $params = []) => $isHr ? [$label, route($route, $params)] : null;
    $me = fn (string $label, string $route = 'hris.me') => $own ? [$label, route($route)] : null;
    $inbox = $counts['approvals'] || $isHr ? ['Buka persetujuan', route('hris.approvals.inbox')] : null;

    $processes = [
        'onboarding' => [
            'title' => 'Karyawan baru', 'summary' => 'Dari pelamar diterima sampai karyawan bisa absen dan digaji.',
            'lanes' => ['recruitment' => 'Rekrutmen', 'hr' => 'HR', 'employee' => 'Karyawan'],
            'steps' => [
                ['lane' => 'recruitment', 'title' => 'Pelamar diterima', 'text' => 'HRD mengubah status pelamar menjadi Diterima di dashboard Rekrutmen. Data diri, pas foto, KTP, dan CV langsung terkirim ke HRIS.'],
                ['lane' => 'hr', 'title' => 'Periksa calon karyawan', 'text' => 'Lihat pas foto, KTP, dan CV langsung di HRIS. Yang batal ditandai tidak dilanjutkan; data ganda atau keliru dihapus.', 'link' => $hr('Calon karyawan', 'hris.recruitment.index'), 'count' => $counts['candidates']],
                ['lane' => 'hr', 'title' => 'Isi data karyawan', 'text' => 'Klik Jadikan karyawan: nama, NIK, kontak, alamat, dan pas foto terisi dari lamaran. Lengkapi Project, jabatan, unit, atasan langsung, tanggal bergabung, dan rekening gaji.', 'link' => $hr('Tambah karyawan', 'hris.employees.create')],
                ['lane' => 'hr', 'title' => 'Tentukan lokasi kerja', 'text' => 'Tugaskan ke lokasi absen. Tanpa lokasi, karyawan tidak bisa absen.', 'link' => auth()->user()->can('hris.work_sites.manage') ? ['Belum punya lokasi', route('hris.work-sites.index').'#belum-ditugaskan'] : null, 'count' => $counts['without_site']],
                ['lane' => 'hr', 'title' => 'Tentukan jam kerja', 'text' => 'Jam masuk, pulang, dan hari kerja. Keterlambatan dihitung dari sini.', 'link' => $settings ? ['Belum punya jam kerja', route('hris.work-shifts.index').'#belum-ditugaskan'] : null, 'count' => $counts['without_shift']],
                ['lane' => 'hr', 'title' => 'Serahkan akun login', 'text' => 'Akun dibuat otomatis saat data disimpan: username dan kata sandi awal sama dengan NIP. Periksa role-nya, lalu sampaikan ke karyawan.', 'link' => $hr('Belum punya akun', 'hris.employees.index', ['missing' => 'account']), 'count' => $counts['without_account']],
                ['lane' => 'hr', 'title' => 'Atur gaji', 'text' => 'Gaji pokok, tunjangan, status pajak, dan nomor BPJS.', 'link' => $hr('Belum diatur', 'hris.payroll-components.index', ['unset' => 1])],
                ['lane' => 'employee', 'title' => 'Lengkapi kontak dan profil', 'text' => 'Karyawan dapat mengubah kontak dan data pribadi tertentu dari web atau Android.', 'link' => $me('Ubah data pribadi', 'hris.me.profile')],
                ['lane' => 'employee', 'title' => 'Absen pertama', 'text' => 'Dari lokasi kerja yang sudah ditentukan.'],
            ],
            'notes' => [
                'Karyawan yang tidak melalui aplikasi Rekrutmen ditambahkan langsung dari Tambah karyawan, mulai dari langkah 3.',
                'Menghapus calon karyawan hanya menghapus data dan berkasnya di HRIS. Data di aplikasi Rekrutmen dan karyawan yang sudah dibuat darinya tetap ada. Berkas lamaran karyawan tetap bisa dibuka dari tombol Berkas lamaran di profilnya.',
                'Karyawan tanpa lokasi absen atau tanpa akun tidak bisa absen sendiri. Karyawan tanpa jam kerja sementara mengikuti jam kerja utama.',
                'Menu Calon karyawan, Lokasi kerja, dan Jam kerja & libur menampilkan angka berwarna selama masih ada yang perlu ditindaklanjuti.',
            ],
        ],
        'attendance' => [
            'title' => 'Absensi harian', 'summary' => 'Setiap hari kerja, dan cara memperbaiki catatan yang keliru.',
            'lanes' => ['employee' => 'Karyawan', 'system' => 'Sistem', 'lead' => 'Atasan atau HR'],
            'steps' => [
                ['lane' => 'employee', 'title' => 'Absen masuk', 'text' => 'Foto dan posisi GPS dari web atau aplikasi.', 'link' => $me('Absensi saya')],
                ['lane' => 'system', 'title' => 'Cek lokasi dan jam', 'text' => 'Di luar radius ditolak. Lewat batas toleransi dicatat terlambat.'],
                ['lane' => 'lead', 'title' => 'Tindak lanjuti batas absen masuk', 'text' => 'Atasan langsung menerima pengingat bila anggota tim belum absen setelah batas masuk shift.', 'link' => $isLead ? ['Kehadiran Harian', route('hris.attendance.index')] : null],
                ['lane' => 'employee', 'title' => 'Absen pulang', 'text' => 'Cara yang sama saat selesai bekerja.'],
                ['lane' => 'employee', 'title' => 'Ajukan koreksi', 'text' => 'Hanya bila lupa absen atau jamnya keliru, paling lambat H+'.app(App\Services\AttendanceCorrections::class)->days().' dari tanggal absen.', 'link' => $me('Lihat riwayat')],
                ['lane' => 'lead', 'title' => 'Putuskan koreksi', 'text' => 'Disetujui: jam diperbarui. Ditolak: karyawan melihat alasannya.', 'link' => $isLead ? ['Koreksi masuk', route('hris.attendance.corrections')] : null, 'count' => $counts['corrections']],
                ['lane' => 'lead', 'title' => 'Cek rekap bulanan', 'text' => 'Pilih periode tanggal 1–31 atau 21–20 untuk memeriksa hari tanpa keterangan sebelum payroll.', 'link' => $isLead ? ['Rekap bulanan', route('hris.attendance.recap')] : null],
            ],
            'notes' => ['Tidak ada yang bisa memutuskan koreksinya sendiri.', 'Hari kerja tanpa absen, cuti, atau izin dihitung tanpa keterangan dan tidak dibayar.'],
        ],
        'requests' => [
            'title' => 'Cuti, izin, lembur, kasbon', 'summary' => 'Keempatnya memakai alur yang sama.',
            'lanes' => ['employee' => 'Karyawan', 'system' => 'Sistem', 'approver' => 'Penyetuju', 'hr' => 'HR'],
            'steps' => [
                ['lane' => 'employee', 'title' => 'Kirim pengajuan', 'text' => 'Karyawan mengajukan dari Android. Atasan dapat mencatat cuti, izin, dan lembur untuk diri sendiri serta timnya.'],
                ['lane' => 'system', 'title' => 'Periksa aturan', 'text' => 'Sisa cuti, tanggal bentrok, dan batas lembur. Bila alurnya otomatis dan masih di bawah batas, langsung disetujui.'],
                ['lane' => 'approver', 'title' => 'Setujui atau tolak', 'text' => 'Atasan langsung, atau sampai tiga lapis berurutan. Penolakan wajib diberi alasan.', 'link' => $inbox, 'count' => $counts['approvals']],
                ['lane' => 'system', 'title' => 'Catat akibatnya', 'text' => 'Cuti dan izin masuk absensi. Hari izin yang tidak dibayar, lembur, dan angsuran kasbon masuk gaji.'],
                ['lane' => 'employee', 'title' => 'Lihat hasilnya', 'text' => 'Status dan alasannya ada di aplikasi. Yang belum diputuskan bisa dibatalkan.'],
                ['lane' => 'hr', 'title' => 'Transfer kasbon', 'text' => 'Keuangan mentransfer nominal dikurangi biaya admin dan mencetak buktinya. Potongannya masuk gaji bulan berjalan.', 'link' => $hr('Daftar kasbon', 'hris.cash-advances.index')],
            ],
            'notes' => [$settings ? 'Penyetuju diatur di <a class="link" href="'.route('hris.approvals.index').'">Alur persetujuan</a>, izin yang dibayar di <a class="link" href="'.route('hris.request-types.index').'">Jenis izin & cuti</a>.' : 'Penyetuju tiap jenis pengajuan ditentukan HR.'],
        ],
        'payroll' => [
            'title' => 'Penggajian bulanan', 'summary' => 'Setelah bulan berakhir, dari absensi sampai slip gaji.',
            'lanes' => ['hr' => 'HR', 'system' => 'Sistem', 'finance' => 'Keuangan', 'employee' => 'Karyawan'],
            'steps' => [
                ['lane' => 'hr', 'title' => 'Buat periode', 'text' => 'Satu periode untuk satu bulan.', 'link' => $hr('Periode gaji', 'hris.payroll.index')],
                ['lane' => 'hr', 'title' => 'Bereskan data', 'text' => 'Koreksi, pengajuan, dan gaji yang belum diatur.', 'link' => $openPeriod ? [$openPeriod->title(), route('hris.payroll.show', $openPeriod)] : null],
                ['lane' => 'hr', 'title' => 'Atur skema dan catat WO', 'text' => 'Simpan skema Bonus WO per project. Isi jumlah WO karyawan project, atau tekan Isi dari WO Project untuk memakai WO yang selesai di Modul Project, lalu simpan sekaligus.', 'link' => $openPeriod ? ['Bonus WO', route('hris.payroll.wo-bonuses.index', $openPeriod)] : null],
                ['lane' => 'system', 'title' => 'Hitung', 'text' => 'Hitung hari dibayar, lembur, komponen Bonus WO yang berlaku, BPJS, PPh 21, serta angsuran kasbon.', 'link' => $settings ? ['Tarif yang dipakai', route('hris.payroll-rules.index')] : null],
                ['lane' => 'hr', 'title' => 'Periksa', 'text' => 'Buka slip yang punya catatan. Bila ada yang berubah, hitung ulang.'],
                ['lane' => 'finance', 'title' => 'Setujui', 'text' => 'Angka dikunci. Bisa dibuka kembali selama belum dibayar.'],
                ['lane' => 'finance', 'title' => 'Transfer', 'text' => 'Unduh daftar transfer, bayar lewat bank, lalu tandai sudah dibayar.'],
                ['lane' => 'employee', 'title' => 'Buka slip gaji', 'text' => 'Setelah gaji ditandai dibayar, masukkan tanggal lahir untuk membuka slip di web atau Android.', 'link' => $me('Slip gaji saya', 'hris.me.payslips')],
            ],
            'notes' => ['Gaji penuh didapat dari 25 hari dibayar, atau semua hari kerja bila bulan itu kurang dari 25. Libur nasional, cuti, dan izin berbayar ikut dibayar.', 'Pada Desember pajak dihitung ulang setahun, jadi potongannya bisa berbeda jauh dari bulan lain.'],
        ],
        'offboarding' => [
            'title' => 'Karyawan keluar', 'summary' => 'Agar akses tertutup dan gaji terakhir benar.',
            'lanes' => ['hr' => 'HR', 'system' => 'Sistem', 'employee' => 'Karyawan'],
            'steps' => [
                ['lane' => 'hr', 'title' => 'Ubah status jadi Resign', 'text' => 'Isi hari kerja terakhir di data karyawan.', 'link' => $hr('Data karyawan', 'hris.employees.index')],
                ['lane' => 'system', 'title' => 'Tutup akses', 'text' => 'Akun web dan aplikasi langsung tidak bisa dipakai.'],
                ['lane' => 'hr', 'title' => 'Hitung gaji terakhir', 'text' => 'Dibayar sampai hari terakhir. Pajaknya dihitung setahun.', 'link' => $hr('Periode gaji', 'hris.payroll.index')],
                ['lane' => 'hr', 'title' => 'Selesaikan kasbon', 'text' => 'Sisa yang belum terpotong muncul sebagai catatan di slip.', 'link' => $hr('Daftar kasbon', 'hris.cash-advances.index')],
                ['lane' => 'employee', 'title' => 'Terima slip terakhir', 'text' => 'Dicetak HR, karena akunnya sudah ditutup.'],
            ],
            'notes' => [],
        ],
    ];
    $process = $processes[$active];
@endphp
<x-layouts.app title="Alur proses">
    <x-page-head title="Alur proses" />
    <div class="panel">
        <nav class="tabs" aria-label="Proses">
            @foreach ($available as $key)<a class="tab" href="{{ route('hris.guide', ['p' => $key]) }}" @if ($key === $active) aria-current="true" @endif>{{ $processes[$key]['title'] }}</a>@endforeach
        </nav>
        <div class="border-b border-line-2 px-4 py-3.5"><h2 class="panel-title">{{ $process['title'] }}</h2><p class="text-[13px] text-muted">{{ $process['summary'] }}</p></div>
        <x-process-flow :lanes="$process['lanes']" :steps="$process['steps']" />
        @if ($process['notes'])<ul class="grid gap-1.5 border-t border-line-2 px-4 py-3 text-[13px] text-muted">@foreach ($process['notes'] as $note)<li>{!! $note !!}</li>@endforeach</ul>@endif
    </div>
</x-layouts.app>
