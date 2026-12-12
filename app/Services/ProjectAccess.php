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
    ];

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
            'project.amounts.view', 'hris.employee.view', 'asset.view', 'inventory.view', 'inventory.requests.view', 'inventory.requests.create',
        ],
        'Admin Project' => [
            'project.view', 'project.settings.manage', 'project.reports.view', 'project.documents.view', 'project.contracts.manage',
            'project.plan.manage', 'project.opname.manage', 'project.funds.view', 'project.funds.request',
            'inventory.view', 'inventory.requests.view', 'inventory.requests.create',
        ],
        'Waspang' => [
            'project.view', 'project.reports.view', 'project.field.manage', 'project.network.manage', 'project.qc.manage',
            'project.opname.manage', 'project.funds.view', 'project.funds.request',
            'inventory.view', 'inventory.requests.view', 'inventory.requests.create',
        ],
        'Team Leader Lapangan' => ['project.view', 'project.field.manage', 'project.funds.view', 'project.funds.request', 'inventory.view', 'inventory.requests.view', 'inventory.requests.create'],
        'QC Project' => ['project.view', 'project.reports.view', 'project.documents.view', 'project.qc.manage', 'project.acceptance.manage'],
    ];

    /** @return array<string, array{0: string, 1: string}> */
    public static function permissions(): array
    {
        return [...self::GENERAL, ...self::CONTRACTS, ...self::WORK, ...self::QUALITY, ...self::FUNDS];
    }
}
