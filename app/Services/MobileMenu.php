<?php

namespace App\Services;

use App\Models\Employee;
use App\Models\User;

/**
 * The Menu tab of the Android app: every module page and setting this account may open, with the same permission
 * checks as the web sidebar (components/layouts/app.blade.php). Pages the app draws itself carry a `native` key;
 * the rest open the web page inside the app. Keep both lists in step when a menu item is added.
 */
class MobileMenu
{
    public function __construct(private ModuleRegistry $modules) {}

    /**
     * @return list<array{key: string, name: string, groups: list<array{title: string, items: list<array{label: string, icon: string, path: string, native: ?string}>}>}>
     */
    public function for(User $user): array
    {
        $teamArea = $user->can('viewAny', Employee::class);
        $boardArea = $user->can('hris.attendance.view') || $user->can('hris.team.view');
        $settings = $user->can('hris.settings.manage');
        $assets = $user->can('asset.view');
        $invView = $user->can('inventory.view');

        $modules = [
            'hris' => ['HRIS', [
                'Karyawan' => [
                    [$user->can('hris.employee.view') ? 'Data karyawan' : 'Tim saya', 'users', route('hris.employees.index', absolute: false), $teamArea],
                    ['Kehadiran hari ini', 'clock', route('hris.index', absolute: false), $boardArea, 'team'],
                ],
                'Kehadiran' => [
                    ['Harian', 'list', route('hris.attendance.index', absolute: false), $boardArea],
                    ['Rekap bulanan', 'grid', route('hris.attendance.recap', absolute: false), $boardArea],
                    ['Koreksi', 'edit', route('hris.attendance.corrections', absolute: false), $user->can('hris.attendance.manage') || $user->can('hris.team.view')],
                ],
                'Pengajuan' => [
                    ['Persetujuan', 'inbox', route('hris.approvals.inbox', absolute: false), true, 'approvals'],
                    ['Cuti', 'calendar', route('hris.feature', 'leave', false), EmployeeRequestAccess::canView($user, 'leave')],
                    ['Izin', 'door', route('hris.feature', 'permit', false), EmployeeRequestAccess::canView($user, 'permit')],
                    ['Lembur', 'moon', route('hris.feature', 'overtime', false), EmployeeRequestAccess::canView($user, 'overtime')],
                    ['Kasbon', 'wallet', route('hris.cash-advances.index', absolute: false), EmployeeRequestAccess::canView($user, 'cash_advance')],
                ],
                'Penggajian' => [
                    ['Periode gaji', 'bank', route('hris.payroll.index', absolute: false), $user->can('hris.payroll.view')],
                    ['Komponen gaji', 'sliders', route('hris.payroll-components.index', absolute: false), $settings],
                    ['BPJS & PPh 21', 'scale', route('hris.payroll-rules.index', absolute: false), $settings],
                ],
                'Pengaturan HRIS' => [
                    ['Jabatan & unit', 'tag', route('hris.positions.index', absolute: false), $settings],
                    ['Unit organisasi', 'building', route('hris.feature', 'organization', false), ! $settings && $user->can('hris.master_data.view')],
                    ['Lokasi kerja', 'pin', route('hris.work-sites.index', absolute: false), $user->can('hris.work_sites.manage')],
                    ['Jam kerja & libur', 'clock', route('hris.work-shifts.index', absolute: false), $settings],
                    ['Jenis izin & cuti', 'door', route('hris.request-types.index', absolute: false), $settings],
                    ['Alur persetujuan', 'route', route('hris.approvals.index', absolute: false), $settings],
                ],
            ]],
            'asset' => ['Aset', [
                'Aset' => [
                    ['Overview', 'home', route('asset.index', absolute: false), $user->can('asset.overview'), 'assets'],
                    ['Daftar aset', 'tag', route('asset.assets.index', absolute: false), $assets],
                    ['Permintaan aset', 'inbox', route('asset.requests', absolute: false), AssetAccess::seesRequests($user)],
                ],
                'Transaksi' => [
                    ['Aset masuk', 'arrow-in', route('asset.transactions.index', 'in', false), AssetAccess::transaction($user, 'in')],
                    ['Aset keluar', 'arrow-out', route('asset.transactions.index', 'out', false), AssetAccess::transaction($user, 'out')],
                    ['Serah terima karyawan', 'handover', route('asset.transactions.index', 'assignment', false), AssetAccess::transaction($user, 'assignment')],
                    ['Penyesuaian', 'sliders', route('asset.transactions.index', 'adjustment', false), AssetAccess::transaction($user, 'adjustment')],
                    ['Aset hilang', 'warn', route('asset.transactions.index', 'lost', false), AssetAccess::transaction($user, 'lost')],
                    ['Depresiasi', 'trend-down', route('asset.depreciation', absolute: false), AssetAccess::depreciation($user)],
                ],
                'Pengaturan aset' => [
                    ['Kategori item', 'grid', route('asset.categories', absolute: false), AssetAccess::master($user, 'categories')],
                    ['Item aset', 'box', route('asset.items', absolute: false), AssetAccess::master($user, 'items')],
                    ['Aset cabang', 'building', route('asset.branches', absolute: false), AssetAccess::master($user, 'branches')],
                ],
            ]],
            'inventory' => ['Inventory', [
                'Permintaan & Overview' => [
                    ['Overview', 'home', route('inventory.index', absolute: false), $invView && InventoryAccess::can($user, 'inventory.reports.view')],
                    ['Permintaan Barang', 'box', route('inventory.requests.index', absolute: false), InventoryAccess::can($user, 'inventory.requests.view') || InventoryAccess::can($user, 'inventory.requests.create'), 'material_requests'],
                    ['Purchase Order', 'receipt', route('inventory.purchase-orders.index', absolute: false), InventoryAccess::can($user, 'inventory.requests.approve') || InventoryAccess::can($user, 'inventory.transactions.view')],
                    ['Alur proses', 'flow', route('inventory.guide', absolute: false), InventoryAccess::can($user, 'inventory.transactions.view') || InventoryAccess::can($user, 'inventory.master.manage') || InventoryAccess::can($user, 'inventory.requests.approve')],
                ],
                'Master & Transaksi' => [
                    ['Barang / Item', 'box', route('inventory.master.items', absolute: false), InventoryAccess::can($user, 'inventory.master.view')],
                    ['Gudang, Rak & Bin', 'building', route('inventory.master.warehouses', absolute: false), InventoryAccess::can($user, 'inventory.master.view')],
                    ['Barang Masuk (GRN)', 'arrow-in', route('inventory.transactions.grn', absolute: false), InventoryAccess::can($user, 'inventory.transactions.view')],
                    ['Scanner Barcode Gudang', 'camera', route('inventory.scanner.index', absolute: false), InventoryAccess::can($user, 'inventory.scanner.use') || InventoryAccess::can($user, 'inventory.scanner.approve'), 'barcode_scanner'],
                    ['Barang Keluar', 'arrow-out', route('inventory.transactions.issue', absolute: false), InventoryAccess::can($user, 'inventory.transactions.view')],
                    ['Transfer Gudang', 'route', route('inventory.transactions.transfer', absolute: false), InventoryAccess::can($user, 'inventory.transactions.view')],
                    ['Stock Opname', 'list', route('inventory.transactions.opname', absolute: false), InventoryAccess::can($user, 'inventory.transactions.view')],
                ],
                'Laporan & Pengaturan' => [
                    ['Stok Saat Ini', 'grid', route('inventory.reports.current-stock', absolute: false), InventoryAccess::can($user, 'inventory.reports.view')],
                    ['Kartu Stok', 'list', route('inventory.reports.stock-card', absolute: false), InventoryAccess::can($user, 'inventory.reports.view')],
                    ['Reorder Alert', 'warn', route('inventory.reports.reorder-alerts', absolute: false), InventoryAccess::can($user, 'inventory.reports.view')],
                    ['Nilai Persediaan', 'bank', route('inventory.reports.valuation', absolute: false), InventoryAccess::can($user, 'inventory.reports.view')],
                    ['Pengaturan Inventory', 'sliders', route('inventory.settings.index', absolute: false), InventoryAccess::can($user, 'inventory.settings.manage')],
                ],
            ]],
            'report' => ['Laporan', [
                'Ringkasan' => [
                    ['Overview', 'home', route('report.index', absolute: false), $user->can('report.access')],
                ],
                'Organisasi' => [
                    ['Rank jabatan', 'list', route('report.ranks', absolute: false), $user->can('report.organization.view')],
                    ['Struktur per jabatan', 'flow', route('report.structure.positions', absolute: false), $user->can('report.organization.view')],
                    ['Struktur per karyawan', 'users', route('report.structure.employees', absolute: false), $user->can('report.organization.view')],
                ],
                'HRIS' => [
                    ['Kehadiran', 'clock', route('report.attendance', absolute: false), $user->can('report.attendance.view')],
                    ['Foto karyawan & absensi', 'camera', route('report.photos', absolute: false), $user->can('report.attendance.view')],
                    ['Cuti', 'calendar', route('report.requests', 'leave', false), $user->can('report.requests.view')],
                    ['Izin', 'door', route('report.requests', 'permit', false), $user->can('report.requests.view')],
                    ['Lembur', 'moon', route('report.requests', 'overtime', false), $user->can('report.requests.view')],
                    ['Kasbon & payroll', 'wallet', route('report.cash-payroll', absolute: false), $user->can('report.payroll.view')],
                ],
            ]],
            'system' => ['Sistem', [
                'Pengaturan sistem' => [
                    ['Role & akses', 'key', route('access.index', absolute: false), $user->can('access.manage')],
                    ['Log aktivitas', 'activity', route('superuser.activity', absolute: false), $user->can('superuser')],
                ],
            ]],
        ];

        $result = [];
        foreach ($modules as $key => [$name, $groups]) {
            if (! $this->modules->isActive($key)) {
                continue;
            }
            $kept = [];
            foreach ($groups as $title => $items) {
                $visible = array_values(array_filter($items, fn (array $item): bool => $item[3]));
                if ($visible) {
                    $kept[] = ['title' => $title, 'items' => array_map(fn (array $item): array => [
                        'label' => $item[0], 'icon' => $item[1], 'path' => $item[2], 'native' => $item[4] ?? null,
                    ], $visible)];
                }
            }
            if ($this->hasWebPage($kept)) {
                $result[] = ['key' => $key, 'name' => $name, 'groups' => $kept];
            }
        }

        return $result;
    }

    /**
     * A module shows only when it has more than what every employee already has in the app (Persetujuan).
     *
     * @param  list<array{title: string, items: list<array{native: ?string}>}>  $groups
     */
    private function hasWebPage(array $groups): bool
    {
        foreach ($groups as $group) {
            foreach ($group['items'] as $item) {
                if (! in_array($item['native'], ['approvals', 'material_requests', 'barcode_scanner'], true)) {
                    return true;
                }
            }
        }

        return false;
    }
}
