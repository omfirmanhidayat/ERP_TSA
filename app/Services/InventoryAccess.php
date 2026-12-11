<?php

namespace App\Services;

use App\Models\User;

/**
 * Granular permissions for the Inventory module, shown in Portal Superuser (Role & akses)
 * and enforced by web Gates, mobile API checks, and sidebar menus.
 */
final class InventoryAccess
{
    /** @var array<string, array{0: string, 1: string}> */
    public const MASTER = [
        'inventory.view' => ['Buka modul Inventory', 'Akses modul Inventory, overview persediaan, dan alur proses.'],
        'inventory.master.view' => ['Lihat master data Inventory', 'Daftar barang, kategori & sub-kategori, satuan & konversi, gudang/rak/bin, dan supplier.'],
        'inventory.master.manage' => ['Kelola master data Inventory', 'Tambah dan ubah barang, kategori, UoM, lokasi gudang, dan supplier.'],
    ];

    /** @var array<string, array{0: string, 1: string}> */
    public const TRANSACTIONS = [
        'inventory.transactions.view' => ['Lihat transaksi stok', 'Daftar Barang Masuk (GRN), Barang Keluar, Transfer, Retur, Adjustment, dan Stock Opname.'],
        'inventory.transactions.manage' => ['Catat transaksi stok', 'Input GRN, pengeluaran barang, transfer antar gudang, retur, stock adjustment, dan posting opname.'],
    ];

    /** @var array<string, array{0: string, 1: string}> */
    public const REQUESTS = [
        'inventory.requests.view' => ['Lihat permintaan & PO', 'Daftar Material Request (web/mobile), Purchase Request, dan Purchase Order.'],
        'inventory.requests.create' => ['Ajukan permintaan barang / PR', 'Buat Material Request dari web maupun aplikasi Android dan ajukan Purchase Request.'],
        'inventory.requests.approve' => ['Setujui permintaan & kelola PO', 'Approval bertingkat Material Request / Purchase Request, buat PO, dan pemenuhan barang ke teknisi.'],
    ];

    /** @var array<string, array{0: string, 1: string}> */
    public const REPORTS_SETTINGS = [
        'inventory.reports.view' => ['Lihat monitoring & laporan stok', 'Kartu stok, stok gudang, reorder alert, mutasi, valuasi FIFO/Average, pemakaian project/teknisi, dan aging stock.'],
        'inventory.settings.manage' => ['Pengaturan Inventory & tutup buku', 'Penomoran dokumen otomatis, metode valuasi FIFO/Average, periode tutup buku, alur approval, dan log aktivitas.'],
    ];

    /** @var array<string, array{0: string, 1: string}> */
    public const SCANNER = [
        'inventory.scanner.use' => ['Scan barcode & lapor stok gudang', 'Gunakan scanner HP/web untuk scan SN/barcode unik barang dan kirim laporan stok ke gudang tujuan.'],
        'inventory.scanner.approve' => ['Setujui laporan hasil scan gudang', 'Review dan setujui/tolak laporan barcode/SN dari scanner gudang lain lalu posting stok masuk.'],
    ];

    /** @var array<string, array{0: string, 1: string}> */
    public const FULL = [
        'inventory.manage' => ['Kelola penuh modul Inventory', 'Akses penuh seluruh master data, transaksi stok, persetujuan, laporan, dan pengaturan Inventory.'],
    ];

    /** @var array<string, array{0: string, 1: string}> */
    public const PERMISSIONS = [
        'inventory.view' => self::MASTER['inventory.view'],
        'inventory.master.view' => self::MASTER['inventory.master.view'],
        'inventory.master.manage' => self::MASTER['inventory.master.manage'],
        'inventory.transactions.view' => self::TRANSACTIONS['inventory.transactions.view'],
        'inventory.transactions.manage' => self::TRANSACTIONS['inventory.transactions.manage'],
        'inventory.requests.view' => self::REQUESTS['inventory.requests.view'],
        'inventory.requests.create' => self::REQUESTS['inventory.requests.create'],
        'inventory.requests.approve' => self::REQUESTS['inventory.requests.approve'],
        'inventory.reports.view' => self::REPORTS_SETTINGS['inventory.reports.view'],
        'inventory.settings.manage' => self::REPORTS_SETTINGS['inventory.settings.manage'],
        'inventory.scanner.use' => self::SCANNER['inventory.scanner.use'],
        'inventory.scanner.approve' => self::SCANNER['inventory.scanner.approve'],
        'inventory.manage' => self::FULL['inventory.manage'],
    ];

    /** @var list<string> */
    public const SUB_PERMISSIONS = [
        'inventory.master.view',
        'inventory.master.manage',
        'inventory.transactions.view',
        'inventory.transactions.manage',
        'inventory.requests.view',
        'inventory.requests.create',
        'inventory.requests.approve',
        'inventory.reports.view',
        'inventory.settings.manage',
        'inventory.scanner.use',
        'inventory.scanner.approve',
    ];

    public static function can(User $user, string $permission): bool
    {
        if ($user->hasRole('Super Admin')) {
            return true;
        }

        $permissions = $user->getAllPermissions()->pluck('name')->all();

        return in_array('inventory.view', $permissions, true)
            && (in_array('inventory.manage', $permissions, true) || in_array($permission, $permissions, true));
    }
}
