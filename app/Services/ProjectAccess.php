<?php

namespace App\Services;

/**
 * Permissions of the Project module, grouped as the Role & Akses page shows them, and the project roles
 * the app starts with. Withdrawing cash stays an Accounting permission (accounting.cash.edit).
 */
final class ProjectAccess
{
    /** @var array<string, array{0: string, 1: string}> */
    public const GENERAL = [
        'project.view' => ['Lihat Project', 'Daftar, overview, milestone, dan pilihan project pada modul terkait. Rincian sumber mengikuti izin tiap modul.'],
        'project.manage' => ['Buat & ubah project', 'Daftarkan project, ubah data induk, PIC, status, dan jenis project (alur NRO, IKR, Maintenance, Dismantle).'],
        'project.delete' => ['Hapus project', 'Hapus project yang belum dipakai Accounting, Aset, Inventory, atau Payroll, beserta seluruh datanya.'],
        'project.settings.manage' => ['Pengaturan Project', 'Client, Jenis Project beserta alurnya, template milestone, dan template QC.'],
        'project.reports.view' => ['Lihat laporan Project', 'Tab Laporan: kurva S, produktivitas regu, rekap WO, material, dan arus kas (nominal mengikuti izin nominal).'],
    ];

    /** @var array<string, array{0: string, 1: string}> */
    public const CONTRACTS = [
        'project.documents.view' => ['Lihat kontrak & dokumen', 'Baca kontrak, addendum, termin, SPK, subkon, dan dokumen project, serta unduh berkasnya.'],
        'project.contracts.manage' => ['Kelola kontrak & dokumen', 'Catat dan ubah kontrak, addendum, termin, SPK, subkon, serta unggah dan hapus dokumen. Perlu izin lihat kontrak.'],
    ];

    /** @var array<string, array{0: string, 1: string}> */
    public const WORK = [
        'project.plan.manage' => ['Kelola perencanaan', 'Milestone, jadwal, area/cluster, daftar pekerjaan & target volume, regu, dan terapkan template.'],
        'project.field.manage' => ['Catat lapangan', 'Progres harian, Work Order / order pasang baru / tiket gangguan, dan kendala lapangan.'],
        'project.network.manage' => ['Kelola jaringan FTTH', 'Titik jaringan, homepass, impor KML, dan status cluster.'],
    ];

    /** @var array<string, array{0: string, 1: string}> */
    public const ORDERS = [
        'project.orders.dispatch' => ['Inbox & dispatch WO', 'Impor dan validasi order/tiket dari ISP, jadwalkan ke regu atau teknisi, pending, jadwal ulang, dan batalkan.'],
        'project.orders.work' => ['Kerjakan WO sendiri (WO Saya)', 'Buka order yang ditugaskan ke dirinya atau regunya, isi evidence, foto, material, perangkat, lalu closing. Tidak perlu izin Lihat Project.'],
        'project.orders.qc' => ['QC evidence WO', 'Periksa evidence order yang sudah di-closing, luluskan, tolak untuk rework, atau buka kembali tiket.'],
        'project.materials.manage' => ['Material & perangkat lapangan', 'Stok minimum per area, material salvage, status perangkat yang ditarik, dan BA pengembalian perangkat ke ISP.'],
    ];

    /** @var array<string, array{0: string, 1: string}> */
    public const CLOSING = [
        'project.rates.manage' => ['Model tagih & tarif', 'Model penagihan kontrak, cut-off, tarif per jenis WO/tiket, SLA, denda, dan foto wajib.'],
        'project.customers.manage' => ['Basis pelanggan aktif', 'Impor snapshot pelanggan aktif bulanan dari ISP untuk kontrak flat.'],
        'project.recon.manage' => ['Rekonsiliasi', 'Buat rekonsiliasi per periode, unggah status ISP, koreksi hasil, dan catat BA rekon yang disepakati.'],
        'project.billing.manage' => ['Penagihan', 'Buat tagihan dari rekon atau termin, checklist dokumen, nomor invoice & faktur, status kirim, lunas, dan follow-up.'],
        'project.fees.manage' => ['Fee teknisi', 'Rekap WO valid dan reject per teknisi, lalu kirim jumlahnya ke Bonus WO Payroll HRIS.'],
    ];

    /** @var array<string, array{0: string, 1: string}> */
    public const QUALITY = [
        'project.qc.manage' => ['Catat QC', 'Pemeriksaan QC per checklist dan tindak lanjut rework.'],
        'project.opname.manage' => ['Buat & verifikasi opname', 'Susun opname atau rekon volume, lalu verifikasi internal.'],
        'project.opname.approve' => ['Setujui opname', 'Catat persetujuan client atas opname yang sudah diverifikasi.'],
        'project.acceptance.manage' => ['Kelola berita acara', 'BA progres, BAST I/II, BA pemeliharaan, dan BA dismantle.'],
    ];

    /** @var array<string, array{0: string, 1: string}> */
    public const FUNDS = [
        'project.funds.view' => ['Lihat dana lapangan', 'Tab Dana: pengajuan dana operasional dan statusnya.'],
        'project.funds.request' => ['Ajukan dana lapangan', 'Ajukan dan batalkan pengajuan dana operasional project.'],
        'project.funds.approve' => ['Setujui dana lapangan', 'Setujui atau tolak pengajuan dana. Pencairan tetap oleh Accounting.'],
    ];

    /** New permissions and the existing ones whose holders receive them, so nobody loses what they could do. */
    public const GRANTED_WITH = [
        'project.settings.manage' => ['project.manage'],
        'project.delete' => ['project.manage'],
        'project.reports.view' => ['project.view'],
        'project.contracts.manage' => ['project.manage'],
        'project.plan.manage' => ['project.manage'],
        'project.network.manage' => ['project.manage', 'project.field.manage'],
        'project.qc.manage' => ['project.manage', 'project.field.manage'],
        'project.opname.manage' => ['project.manage'],
        'project.opname.approve' => ['project.manage'],
        'project.acceptance.manage' => ['project.manage'],
        'project.funds.view' => ['project.view'],
        'project.funds.request' => ['project.field.manage'],
        'project.funds.approve' => ['project.manage'],
        'project.orders.dispatch' => ['project.field.manage'],
        'project.orders.work' => ['project.field.manage'],
        'project.orders.qc' => ['project.qc.manage'],
        'project.materials.manage' => ['project.field.manage'],
        'project.rates.manage' => ['project.contracts.manage'],
        'project.customers.manage' => ['project.contracts.manage'],
        'project.recon.manage' => ['project.opname.manage'],
        'project.billing.manage' => ['project.contracts.manage'],
        'project.fees.manage' => ['project.manage'],
    ];

    /** Permissions added with the operations of IKR, Maintenance, and Dismantle contracts. */
    public const OPERATIONS = ['project.orders.dispatch', 'project.orders.work', 'project.orders.qc', 'project.materials.manage', 'project.rates.manage',
        'project.customers.manage', 'project.recon.manage', 'project.billing.manage', 'project.fees.manage'];

    /**
     * Project roles the app starts with. The Super Admin may change them on the Role & Akses page afterwards.
     *
     * @var array<string, list<string>>
     */
    public const ROLES = [
        'Project Manager' => [
            'project.view', 'project.manage', 'project.delete', 'project.reports.view', 'project.documents.view', 'project.contracts.manage',
            'project.plan.manage', 'project.field.manage', 'project.network.manage', 'project.qc.manage', 'project.opname.manage',
            'project.opname.approve', 'project.acceptance.manage', 'project.funds.view', 'project.funds.request', 'project.funds.approve',
            'project.orders.dispatch', 'project.orders.qc', 'project.materials.manage', 'project.rates.manage', 'project.customers.manage',
            'project.recon.manage', 'project.billing.manage', 'project.fees.manage', 'project.amounts.view', 'hris.employee.view', 'asset.view', 'inventory.view', 'inventory.requests.view', 'inventory.requests.create',
        ],
        'Admin Project' => [
            'project.view', 'project.settings.manage', 'project.reports.view', 'project.documents.view', 'project.contracts.manage',
            'project.plan.manage', 'project.opname.manage', 'project.funds.view', 'project.funds.request',
            'project.orders.dispatch', 'project.rates.manage', 'project.customers.manage', 'project.recon.manage', 'project.billing.manage', 'project.fees.manage',
            'project.amounts.view', 'inventory.view', 'inventory.requests.view', 'inventory.requests.create',
        ],
        'Waspang' => [
            'project.view', 'project.reports.view', 'project.field.manage', 'project.network.manage', 'project.qc.manage',
            'project.opname.manage', 'project.funds.view', 'project.funds.request', 'project.orders.dispatch', 'project.orders.qc', 'project.materials.manage',
            'project.recon.manage', 'inventory.view', 'inventory.requests.view', 'inventory.requests.create',
        ],
        'Team Leader Lapangan' => ['project.view', 'project.field.manage', 'project.orders.dispatch', 'project.orders.work', 'project.materials.manage',
            'project.funds.view', 'project.funds.request', 'inventory.view', 'inventory.requests.view', 'inventory.requests.create'],
        'QC Project' => ['project.view', 'project.reports.view', 'project.documents.view', 'project.qc.manage', 'project.orders.qc', 'project.acceptance.manage'],
        'Teknisi Project' => ['project.orders.work', 'inventory.view', 'inventory.requests.view', 'inventory.requests.create'],
    ];

    /** @return array<string, array{0: string, 1: string}> */
    public static function permissions(): array
    {
        return [...self::GENERAL, ...self::CONTRACTS, ...self::WORK, ...self::ORDERS, ...self::QUALITY, ...self::CLOSING, ...self::FUNDS];
    }
}
