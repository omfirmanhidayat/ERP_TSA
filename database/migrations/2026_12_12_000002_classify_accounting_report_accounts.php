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
        Schema::table('accounting_accounts', function (Blueprint $table) {
            $table->string('report_group', 24)->nullable();
        });

        foreach (AccountingReportAccounts::CATALOG as $code => [$group, $name]) {
            [$type] = AccountingReportAccounts::GROUPS[$group];
            $cash = $group === 'cash';
            DB::table('accounting_accounts')->insertOrIgnore([
                'code' => (string) $code, 'type' => $type, 'name' => $name,
                'is_cash' => $cash, 'report_group' => $group,
            ]);
            DB::table('accounting_accounts')->where('code', (string) $code)->where('type', $type)
                ->where('is_cash', $cash)->whereNull('report_group')->update(['report_group' => $group]);
        }
    }

    public function down(): void
    {
        // Accounts may have been used in posted journals since this migration.
        Schema::table('accounting_accounts', fn (Blueprint $table) => $table->dropColumn('report_group'));
    }
};
