<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class AssetAccess
{
    public const REGISTER = [
        'asset.overview' => ['Lihat Overview aset', 'Ringkasan stok, nilai buku, penyusutan dan transaksi terbaru.'],
        'asset.view' => ['Lihat daftar dan detail aset', 'Inventaris perusahaan, lokasi, pemegang, kondisi, dan nilai aset.'],
        'asset.export' => ['Ekspor daftar aset', 'Unduh inventaris dan nilai aset ke Excel.'],
        'asset.projects.manage' => ['Tautkan aset ke project', 'Tautkan atau lepaskan unit melalui tab Aset di Modul Project.'],
    ];

    public const OWN = [
        'asset.mine.view' => ['Lihat Aset saya', 'Lihat aset yang dipakai sendiri dan riwayat permintaan sendiri.'],
        'asset.mine.request' => ['Ajukan dan batalkan permintaan sendiri', 'Ajukan aset untuk diri sendiri dan batalkan permintaan yang masih menunggu.'],
    ];

    public const REQUESTS = [
        'asset.requests.view_team' => ['Lihat permintaan aset tim', 'Permintaan sendiri dan bawahan sesuai struktur karyawan.'],
        'asset.requests.view' => ['Lihat semua permintaan aset', 'Buka daftar permintaan seluruh karyawan.'],
        'asset.requests.approve' => ['Putuskan permintaan aset', 'Setujui atau tolak jika ditunjuk oleh Alur persetujuan.'],
    ];

    public const TRANSACTIONS = [
        'in' => 'aset masuk', 'out' => 'aset keluar', 'assignment' => 'serah terima', 'adjustment' => 'penyesuaian', 'lost' => 'aset hilang',
    ];

    public const TRANSACTION_READ = [
        'asset.transactions.in.view' => ['Lihat aset masuk', 'Riwayat dan dokumen aset masuk.'],
        'asset.transactions.out.view' => ['Lihat aset keluar', 'Riwayat dan dokumen aset keluar.'],
        'asset.transactions.assignment.view' => ['Lihat serah terima', 'Daftar pemegang, riwayat dan dokumen serah terima.'],
        'asset.transactions.adjustment.view' => ['Lihat penyesuaian aset', 'Riwayat dan dokumen penyesuaian.'],
        'asset.transactions.lost.view' => ['Lihat aset hilang', 'Riwayat dan dokumen kehilangan.'],
    ];

    public const TRANSACTION_WRITE = [
        'asset.transactions.in.record' => ['Catat aset masuk', 'Pembelian, penerimaan mutasi, pengembalian pinjaman dan perbaikan.'],
        'asset.transactions.out.record' => ['Catat aset keluar', 'Mutasi keluar, pinjaman, perbaikan, penjualan dan penghapusan.'],
        'asset.transactions.assignment.record' => ['Catat serah terima', 'Serahkan dan terima kembali unit, termasuk pemenuhan permintaan.'],
        'asset.transactions.adjustment.record' => ['Catat penyesuaian aset', 'Ubah kondisi, nilai atau lokasi, dan catat penemuan kembali.'],
        'asset.transactions.lost.record' => ['Catat aset hilang', 'Catat laporan kehilangan unit.'],
    ];

    public const DEPRECIATION = [
        'asset.depreciation.view' => ['Lihat depresiasi', 'Pratinjau dan riwayat penyusutan.'],
        'asset.depreciation.post' => ['Posting depresiasi', 'Catat penyusutan bulanan.'],
        'asset.depreciation.reverse' => ['Batalkan depresiasi', 'Kembalikan nilai buku dari posting yang dibatalkan.'],
    ];

    public const MASTER = [
        'asset.categories.view' => ['Lihat kategori item', 'Daftar kategori dan pengaturan penyusutannya.'],
        'asset.categories.manage' => ['Kelola kategori item', 'Tambah dan ubah kategori serta metode penyusutan.'],
        'asset.items.view' => ['Lihat item aset', 'Katalog barang dan stok.'],
        'asset.items.manage' => ['Kelola item aset', 'Tambah dan ubah item, stok minimum, dan izin diminta.'],
        'asset.branches.view' => ['Lihat cabang aset', 'Daftar lokasi dan PIC aset.'],
        'asset.branches.manage' => ['Kelola cabang aset', 'Tambah dan ubah gudang, cabang, atau PIC.'],
    ];

    public const PERMISSIONS = self::REGISTER + self::OWN + self::REQUESTS + self::TRANSACTION_READ + self::TRANSACTION_WRITE + self::DEPRECIATION + self::MASTER;

    // The old grants seed equivalent explicit permissions, without granting access through a hidden umbrella.
    public const LEGACY = [
        'asset.view' => [
            'asset.view', 'asset.overview', 'asset.export', 'asset.requests.view', 'asset.depreciation.view',
            'asset.categories.view', 'asset.items.view', 'asset.branches.view',
            'asset.transactions.in.view', 'asset.transactions.out.view', 'asset.transactions.assignment.view',
            'asset.transactions.adjustment.view', 'asset.transactions.lost.view',
        ],
        'asset.manage' => [
            'asset.transactions.in.record', 'asset.transactions.out.record', 'asset.transactions.assignment.record',
            'asset.transactions.adjustment.record', 'asset.transactions.lost.record', 'asset.projects.manage',
        ],
        'asset.settings' => ['asset.categories.manage', 'asset.items.manage', 'asset.branches.manage'],
        'asset.depreciation' => ['asset.depreciation.post', 'asset.depreciation.reverse'],
    ];

    public static function transaction(User $user, string $type, bool $write = false): bool
    {
        if ($type === 'depreciation') {
            return self::depreciation($user);
        }

        return isset(self::TRANSACTIONS[$type]) && ($user->can("asset.transactions.{$type}.record")
            || (! $write && $user->can("asset.transactions.{$type}.view")));
    }

    public static function visibleTransactions(User $user): array
    {
        return array_values(array_filter(array_keys(self::TRANSACTIONS), fn (string $type) => self::transaction($user, $type)));
    }

    public static function own(User $user): bool
    {
        return $user->employee !== null && $user->canAny(array_keys(self::OWN));
    }

    public static function seesRequests(User $user): bool
    {
        return $user->can('asset.requests.view') || ($user->employee !== null && $user->can('asset.requests.view_team'));
    }

    public static function requestRows(User $user): Builder
    {
        $query = DB::table('asset_requests');
        if ($user->can('asset.requests.view')) {
            return $query;
        }
        $employee = $user->employee;

        return $query->whereIn('asset_requests.employee_id', $employee && $user->can('asset.requests.view_team')
            ? [$employee->id, ...$employee->teamIds()] : []);
    }

    public static function depreciation(User $user): bool
    {
        return $user->canAny(array_keys(self::DEPRECIATION));
    }

    public static function master(User $user, string $section): bool
    {
        return $user->canAny(["asset.{$section}.view", "asset.{$section}.manage"]);
    }

    public static function landing(User $user): ?string
    {
        if ($user->can('asset.overview')) {
            return route('asset.index');
        }
        if (self::own($user)) {
            return route('asset.mine');
        }
        if ($user->can('asset.view')) {
            return route('asset.assets.index');
        }
        if (self::seesRequests($user)) {
            return route('asset.requests');
        }
        if ($type = self::visibleTransactions($user)[0] ?? null) {
            return route('asset.transactions.index', $type);
        }
        if (self::depreciation($user)) {
            return route('asset.depreciation');
        }
        foreach (['categories', 'items', 'branches'] as $section) {
            if (self::master($user, $section)) {
                return route('asset.'.$section);
            }
        }

        return null;
    }
}
