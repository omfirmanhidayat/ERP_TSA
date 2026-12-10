<?php

namespace App\Services;

use App\Models\User;

class AccountingAccess
{
    /** @var array<string, array{0: string, 1: string}> */
    public const OVERVIEW = [
        'accounting.view' => ['Akses Modul Accounting', 'Membuka Overview Accounting dan menjadi syarat dasar semua izin Accounting di bawahnya'],
        'accounting.reports.view' => ['Lihat Financial Reports', 'Membuka Neraca, Laba Rugi, dan Arus Kas'],
        'accounting.tax.view' => ['Lihat Tax', 'Membuka rekap pajak masukan dan keluaran dokumen'],
    ];

    /** @var array<string, array{0: string, 1: string}> */
    public const LEDGER = [
        'accounting.ledger.view' => ['Lihat Buku Besar', 'Membuka General Ledger, Neraca Saldo, dan Daftar Akun'],
        'accounting.ledger.manage' => ['Kelola Buku Besar', 'Tambah akun, ubah kelompok laporan akun, dan posting jurnal umum'],
    ];

    /** @var array<string, array{0: string, 1: string}> */
    public const DOCUMENTS = [
        'accounting.payables.view' => ['Lihat Accounts Payable', 'Melihat daftar tagihan supplier dan dokumen cetak'],
        'accounting.receivables.view' => ['Lihat Accounts Receivable', 'Melihat daftar piutang pelanggan dan dokumen cetak'],
        'accounting.invoicing.view' => ['Lihat Invoicing', 'Melihat daftar invoice pelanggan dan dokumen cetak'],
        'accounting.documents.manage' => ['Kelola AP, AR, dan Invoicing', 'Buat dan posting dokumen, catat pelunasan supplier serta penerimaan pelanggan'],
    ];

    /** @var array<string, array{0: string, 1: string}> */
    public const CASH = [
        'accounting.cash.view' => ['Lihat Cash & Bank', 'Melihat mutasi dan saldo rekening kas serta bank'],
        'accounting.cash.manage' => ['Kelola Kas & Bank', 'Posting transaksi kas, mutasi antarbank, dan rekonsiliasi'],
        'accounting.petty_cash.view' => ['Lihat Petty Cash', 'Melihat mutasi, pengisian ulang, dan saldo kas kecil'],
        'accounting.petty_cash.manage' => ['Kelola Petty Cash', 'Mencatat pengisian kas kecil, pengeluaran operasional kecil, dan pengembalian ke kas/bank'],
    ];

    /** @var array<string, array{0: string, 1: string}> */
    public const ADJUSTMENTS = [
        'accounting.adjustments.view' => ['Lihat Pencatatan & Aset Tetap', 'Melihat Pendapatan & HPP, Persediaan, Aset Tetap, Asset Disposal, Akrual, serta Pinjaman & Ekuitas'],
        'accounting.adjustments.manage' => ['Posting penyesuaian Accounting', 'Pendapatan, HPP, persediaan, akrual, pinjaman, dan ekuitas. Posting dari register aset juga memerlukan izin Lihat aset.'],
    ];

    /** @var array<string, array{0: string, 1: string}> */
    public const BUDGET = [
        'accounting.budget.view' => ['Lihat Budgeting', 'Melihat tabel Budget vs Actual per akun, divisi, dan project'],
        'accounting.budget.manage' => ['Kelola anggaran Accounting', 'Atur anggaran bulanan per akun dan divisi'],
    ];

    /** @var array<string, array{0: string, 1: string}> */
    public const FULL = [
        'accounting.manage' => ['Kelola seluruh Accounting', 'Izin penuh yang mencakup semua lihat dan pencatatan. Gunakan izin per kelompok untuk membatasi hak role keuangan.'],
    ];

    /** @var list<string> */
    public const WRITE_PERMISSIONS = [
        'accounting.ledger.manage',
        'accounting.documents.manage',
        'accounting.cash.manage',
        'accounting.petty_cash.manage',
        'accounting.adjustments.manage',
        'accounting.budget.manage',
    ];

    /** @var list<string> */
    public const VIEW_PERMISSIONS = [
        'accounting.reports.view',
        'accounting.tax.view',
        'accounting.ledger.view',
        'accounting.payables.view',
        'accounting.receivables.view',
        'accounting.invoicing.view',
        'accounting.cash.view',
        'accounting.petty_cash.view',
        'accounting.adjustments.view',
        'accounting.budget.view',
    ];

    /** @var array<string, array{0: string, 1: string}> */
    public const PERMISSIONS = self::LEDGER + self::DOCUMENTS + self::CASH + self::ADJUSTMENTS + self::BUDGET
        + ['accounting.reports.view' => self::OVERVIEW['accounting.reports.view'], 'accounting.tax.view' => self::OVERVIEW['accounting.tax.view']];

    /** @var array<string, list<string>> */
    public const LEGACY = [
        'accounting.view' => self::VIEW_PERMISSIONS,
        'accounting.cash.manage' => ['accounting.petty_cash.manage'],
    ];

    public static function canView(User $user, string $section): bool
    {
        if (! $user->can('accounting.view')) {
            return false;
        }
        if ($user->can('accounting.manage')) {
            return $section !== 'asset-disposal' || $user->can('asset.view');
        }

        return match ($section) {
            'ledger' => $user->canAny(['accounting.ledger.view', 'accounting.ledger.manage']),
            'payables' => $user->canAny(['accounting.payables.view', 'accounting.documents.manage']),
            'receivables' => $user->canAny(['accounting.receivables.view', 'accounting.documents.manage']),
            'invoicing' => $user->canAny(['accounting.invoicing.view', 'accounting.documents.manage']),
            'cash-bank' => $user->canAny(['accounting.cash.view', 'accounting.cash.manage']),
            'petty-cash' => $user->canAny(['accounting.petty_cash.view', 'accounting.petty_cash.manage']),
            'tax' => $user->canAny(['accounting.tax.view', 'accounting.documents.manage']),
            'budgeting' => $user->canAny(['accounting.budget.view', 'accounting.budget.manage']),
            'income-cost', 'inventory', 'fixed-assets', 'accruals', 'debt-equity' => $user->canAny(['accounting.adjustments.view', 'accounting.adjustments.manage']),
            'asset-disposal' => $user->can('asset.view') && $user->canAny(['accounting.adjustments.view', 'accounting.adjustments.manage']),
            'reports' => $user->can('accounting.reports.view'),
            default => false,
        };
    }

    public static function canViewDocument(User $user, string $kind): bool
    {
        if ($kind === 'bill') {
            return self::canView($user, 'payables');
        }
        if ($kind === 'invoice') {
            return self::canView($user, 'receivables') || self::canView($user, 'invoicing');
        }

        return false;
    }
}
