<?php

namespace App\Services;

use App\Models\Project;

/**
 * How a project is worked, chosen by its type: NRO builds a network, IKR connects customers one order at a time,
 * Maintenance answers trouble tickets against an SLA, and Dismantle takes a network down and brings the material back.
 *
 * Each workflow orders the project page into its own stages, names the tabs in its own words, and sets what a
 * Work Order means in it.
 */
final class ProjectWorkflow
{
    public const DEFAULT = 'nro';

    /** @var array<string, string> */
    public const TYPES = [
        'nro' => 'NRO / Pembangunan jaringan',
        'ikr' => 'IKR / Pasang baru pelanggan',
        'maintenance' => 'Maintenance / Troubleshoot',
        'dismantle' => 'Dismantle / Pembongkaran',
    ];

    /** @var array<string, string> */
    public const DESCRIPTIONS = [
        'nro' => 'Membangun jaringan baru dari kontrak, desain, dan BOQ sampai BAST. Progres dihitung dari volume terpasang.',
        'ikr' => 'Pasang baru di rumah pelanggan. Pekerjaan datang sebagai order per pelanggan, ditagih lewat rekon bulanan.',
        'maintenance' => 'Menangani gangguan dan pemeliharaan rutin sebagai tiket dengan prioritas dan batas waktu SLA.',
        'dismantle' => 'Membongkar jaringan atau perangkat, mengembalikan material ke gudang, lalu menutup dengan BA dismantle.',
    ];

    /**
     * Stages of the project page per workflow, each with the tabs it holds, in the order the work happens.
     *
     * @var array<string, array<string, array{0: string, 1: list<string>}>>
     */
    public const STAGES = [
        'nro' => [
            'overview' => ['Ringkasan', ['overview']],
            'contract' => ['Kontrak', ['contract']],
            'plan' => ['Perencanaan', ['milestones', 'timeline', 'gantt', 'calendar', 'work']],
            'execute' => ['Pelaksanaan', ['field', 'employees', 'assets', 'inventory', 'ftth']],
            'quality' => ['Kualitas & Serah Terima', ['quality']],
            'money' => ['Biaya & Dana', ['funds', 'finance', 'billing', 'profit']],
            'report' => ['Laporan', ['report']],
        ],
        'ikr' => [
            'overview' => ['Ringkasan', ['overview']],
            'contract' => ['Kontrak & PO', ['contract']],
            'orders' => ['Order & Jadwal', ['field', 'calendar', 'timeline', 'work']],
            'install' => ['Instalasi & Material', ['employees', 'assets', 'inventory', 'ftth']],
            'quality' => ['QC & Aktivasi', ['quality']],
            'money' => ['Rekon & Tagihan', ['recon', 'billing', 'fees', 'funds', 'finance', 'profit']],
            'report' => ['Laporan', ['report']],
        ],
        'maintenance' => [
            'overview' => ['Ringkasan', ['overview']],
            'contract' => ['Kontrak & SLA', ['contract', 'customers']],
            'tickets' => ['Tiket & Penanganan', ['field', 'pm', 'sla', 'work', 'calendar', 'timeline']],
            'resources' => ['Tim & Material', ['employees', 'assets', 'inventory', 'ftth']],
            'quality' => ['Verifikasi & BA', ['quality']],
            'money' => ['Rekon & Tagihan', ['recon', 'billing', 'fees', 'funds', 'finance', 'profit']],
            'report' => ['Laporan', ['report']],
        ],
        'dismantle' => [
            'overview' => ['Ringkasan', ['overview']],
            'contract' => ['Kontrak & Izin', ['contract']],
            'survey' => ['Survei & Daftar Bongkar', ['work', 'milestones', 'timeline', 'gantt', 'calendar', 'ftth']],
            'execute' => ['Pembongkaran', ['field', 'employees', 'assets']],
            'recovery' => ['Pengembalian Material', ['inventory']],
            'quality' => ['BA Dismantle', ['quality']],
            'money' => ['Rekon & Tagihan', ['recon', 'billing', 'fees', 'funds', 'finance', 'profit']],
            'report' => ['Laporan', ['report']],
        ],
    ];

    /** @var array<string, array<string, string>> */
    private const TAB_LABELS = [
        'nro' => ['work' => 'Komponen & BOQ'],
        'ikr' => ['field' => 'Order Pelanggan', 'work' => 'Komponen & Target', 'quality' => 'QC, Rekon & BA'],
        'maintenance' => ['field' => 'Tiket', 'work' => 'Komponen & Target', 'quality' => 'Verifikasi & BA'],
        'dismantle' => ['work' => 'Daftar Bongkar', 'field' => 'Pembongkaran', 'inventory' => 'Material & Perangkat', 'quality' => 'BA Dismantle'],
    ];

    /** What a Work Order is called and which kind a new one starts as. */
    private const ORDERS = [
        'nro' => ['Work Order', 'WO', 'install'],
        'ikr' => ['Order pasang baru', 'Order', 'install'],
        'maintenance' => ['Tiket', 'Tiket', 'maintenance'],
        'dismantle' => ['WO bongkar', 'WO', 'dismantle'],
    ];

    /**
     * Ticket priorities with the hours allowed to resolve them.
     *
     * @var array<string, array{0: string, 1: int}>
     */
    public const PRIORITIES = ['critical' => ['Kritis', 4], 'high' => ['Tinggi', 8], 'medium' => ['Sedang', 24], 'low' => ['Rendah', 72]];

    public static function of(?Project $project): string
    {
        $category = $project?->projectType?->category;

        return isset(self::TYPES[$category]) ? $category : self::DEFAULT;
    }

    /** @return array<string, array{0: string, 1: list<string>}> */
    public static function stages(string $workflow): array
    {
        return self::STAGES[$workflow] ?? self::STAGES[self::DEFAULT];
    }

    public static function tabLabel(string $workflow, string $tab, string $default): string
    {
        return self::TAB_LABELS[$workflow][$tab] ?? $default;
    }

    /** "Work Order", "Tiket", ... */
    public static function orderNoun(string $workflow): string
    {
        return (self::ORDERS[$workflow] ?? self::ORDERS[self::DEFAULT])[0];
    }

    /** Short form for buttons: "Buat WO", "Buat Tiket". */
    public static function orderShort(string $workflow): string
    {
        return (self::ORDERS[$workflow] ?? self::ORDERS[self::DEFAULT])[1];
    }

    public static function defaultOrderType(string $workflow): string
    {
        return (self::ORDERS[$workflow] ?? self::ORDERS[self::DEFAULT])[2];
    }

    /** Orders of this workflow name a customer and a service id. */
    public static function hasCustomers(string $workflow): bool
    {
        return in_array($workflow, ['ikr', 'maintenance'], true);
    }

    /** Orders of this workflow are tickets with a priority and an SLA deadline. */
    public static function hasTickets(string $workflow): bool
    {
        return $workflow === 'maintenance';
    }

    /** The field tab opens on its order list rather than on daily progress. */
    public static function ordersFirst(string $workflow): bool
    {
        return in_array($workflow, ['ikr', 'maintenance'], true);
    }
}
