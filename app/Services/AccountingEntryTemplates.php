<?php

namespace App\Services;

class AccountingEntryTemplates
{
    public const MENUS = [
        'income-cost' => ['Pendapatan & HPP', 'Catat penjualan tunai, diskon, jasa proyek, dan biaya langsung.', ['invoicing' => 'Buat invoice pelanggan', 'payables' => 'Catat tagihan supplier']],
        'inventory' => ['Persediaan', 'Catat penerimaan material ke persediaan dan pemakaian material ke HPP.', ['payables' => 'Pembelian tempo']],
        'fixed-assets' => ['Aset Tetap & Penyusutan', 'Catat perolehan dan penyusutan aset menurut nilai historisnya.', ['payables' => 'Perolehan tempo']],
        'accruals' => ['Akrual, Prabayar & PPh', 'Catat kewajiban, beban dibayar di muka, uang muka pembelian, dan PPh terutang.', ['tax' => 'Rekap pajak invoice dan tagihan']],
        'debt-equity' => ['Pinjaman & Ekuitas', 'Catat pinjaman, pelunasan pokok, setoran modal, dan pengembalian modal.', ['cash-bank' => 'Rekonsiliasi bank']],
    ];

    /** Each entry defines [label, debit groups, credit groups, cash flow, description]. */
    public const PRESETS = [
        'income-cost' => [
            'cash-sale' => ['Pendapatan tunai', ['cash'], ['sales'], 'operating', 'Untuk penjualan tunai langsung. Gunakan Invoicing bila perlu invoice, piutang, atau PPN.'],
            'direct-cost' => ['Bayar biaya langsung', ['cost-of-sales'], ['cash'], 'operating', 'Catat biaya langsung yang dibayar segera tanpa tagihan terbuka.'],
            'rebate' => ['Diskon atau pengembalian tunai', ['sales'], ['cash'], 'operating', 'Debit akun diskon penjualan atau akun pendapatan yang dikoreksi.'],
            'operating-expense' => ['Bayar beban operasional', ['operating'], ['cash'], 'operating', 'Catat pengeluaran rutin yang sudah dibayar.'],
            'other-income' => ['Pendapatan nonoperasional tunai', ['cash'], ['other-income'], 'operating', 'Contoh penerimaan bunga bank.'],
            'other-expense' => ['Beban nonoperasional tunai', ['other-expense'], ['cash'], 'operating', 'Catat pengeluaran di luar kegiatan utama.'],
        ],
        'inventory' => [
            'purchase' => ['Pembelian tunai', ['inventory'], ['cash'], 'operating', 'Persediaan bertambah saat material diterima.'],
            'issue' => ['Pemakaian material', ['cost-of-sales'], ['inventory'], null, 'Nilai material yang dipakai dibebankan ke proyek sesuai nilai biaya.'],
            'return' => ['Pengembalian material dari proyek', ['inventory'], ['cost-of-sales'], null, 'Kembalikan material yang belum terpakai ke persediaan.'],
        ],
        'fixed-assets' => [
            'acquisition' => ['Perolehan aset tunai', ['fixed-cost'], ['cash'], 'investing', 'Debit aset berdasarkan nilai perolehan.'],
            'depreciation' => ['Penyusutan periode', ['operating', 'cost-of-sales'], ['depreciation'], null, 'Pilih beban dan akumulasi penyusutan untuk jenis aset yang sama. Isi hasil perhitungan penyusutan periode ini.'],
        ],
        'accruals' => [
            'prepay' => ['Pembayaran di muka / uang muka', ['current-assets', 'receivables'], ['cash'], 'operating', 'Contoh sewa, software, uang muka pembelian, atau deposit jangka pendek.'],
            'amortize' => ['Pembebanan biaya dibayar di muka', ['operating', 'cost-of-sales'], ['current-assets'], null, 'Pindahkan bagian yang sudah menjadi beban dari akun prabayar.'],
            'accrue' => ['Akru beban / retensi / PPh', ['operating', 'cost-of-sales'], ['current-debt'], null, 'Contoh gaji terutang, retensi mandor, atau beban PPh yang menjadi kewajiban perusahaan. Transaksi potong PPh dengan beberapa akun dapat dicatat lewat General Ledger.'],
            'pay-accrual' => ['Bayar akrual / setor PPh', ['current-debt'], ['cash'], 'operating', 'Debit kewajiban yang dibayar atau disetor. Gunakan AP untuk tagihan supplier.'],
            'loan-staff' => ['Dana untuk karyawan', ['current-assets'], ['cash'], 'operating', 'Catat dana yang diberikan ke karyawan. Untuk pengembalian, gunakan penerimaan di Cash & Bank.'],
            'long-deposit' => ['Bayar deposit jangka panjang', ['other-assets'], ['cash'], 'investing', 'Catat deposit atau aset tidak lancar lain yang dibayar tunai.'],
        ],
        'debt-equity' => [
            'borrow' => ['Terima pinjaman', ['cash'], ['current-debt', 'long-debt'], 'financing', 'Pilih akun pinjaman berdasarkan jangka waktu.'],
            'repay' => ['Bayar pokok pinjaman', ['current-debt', 'long-debt'], ['cash'], 'financing', 'Masukkan pokok saja. Catat bunga pada akun beban yang sesuai.'],
            'capital' => ['Setoran modal tunai', ['cash'], ['capital'], 'financing', 'Catat modal saham atau tambahan modal disetor.'],
            'distribution' => ['Distribusi modal / ekuitas', ['capital'], ['cash'], 'financing', 'Catat distribusi sesuai akun ekuitas yang dipakai perusahaan.'],
        ],
    ];

    public static function choices(iterable $accounts, array $groups): array
    {
        return collect($accounts)->filter(fn (object $account) => ! $account->is_control
            && in_array(AccountingReportAccounts::group($account), $groups, true))->all();
    }
}
