<?php

use App\Services\AccountingReportAccounts;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('accounting_asset_disposals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('asset_transaction_id')->unique()->constrained('asset_transactions')->restrictOnDelete();
            $table->foreignId('journal_id')->nullable()->unique()->constrained('accounting_journals')->restrictOnDelete();
        });

        foreach ([1230, 7120, 8110] as $code) {
            [$group, $name] = AccountingReportAccounts::CATALOG[$code];
            DB::table('accounting_accounts')->insertOrIgnore([
                'code' => (string) $code, 'name' => $name,
                'type' => AccountingReportAccounts::GROUPS[$group][0], 'report_group' => $group,
            ]);
        }
    }

    public function down(): void
    {
        if (DB::table('accounting_asset_disposals')->exists()) {
            throw new RuntimeException('Jurnal pelepasan masih terhubung ke Modul Aset.');
        }
        Schema::dropIfExists('accounting_asset_disposals');
    }
};
