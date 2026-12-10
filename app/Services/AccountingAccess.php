<?php

namespace App\Services;

class AccountingAccess
{
    public const PERMISSIONS = [
        'accounting.ledger.manage' => ['Kelola Buku Besar', 'Tambah akun, ubah kelompok laporan akun, dan posting jurnal umum'],
        'accounting.documents.manage' => ['Kelola AP, AR, dan Invoicing', 'Buat dan posting dokumen, catat pelunasan supplier serta penerimaan pelanggan'],
        'accounting.cash.manage' => ['Kelola Kas & Bank', 'Posting transaksi kas, mutasi antarbank, dan rekonsiliasi'],
        'accounting.adjustments.manage' => ['Posting penyesuaian Accounting', 'Pendapatan, HPP, persediaan, akrual, pinjaman, dan ekuitas. Posting dari register aset juga memerlukan izin Lihat aset.'],
        'accounting.budget.manage' => ['Kelola anggaran Accounting', 'Atur anggaran bulanan per akun dan divisi'],
    ];
}
