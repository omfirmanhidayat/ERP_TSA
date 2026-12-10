<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['accounting_documents', 'accounting_budgets'] as $table) {
            Schema::table($table, fn (Blueprint $blueprint) => $blueprint->boolean('is_simulation')->default(false)->index());
        }
    }

    public function down(): void
    {
        $tables = ['accounting_documents', 'accounting_budgets'];
        foreach ($tables as $table) {
            if (DB::table($table)->where('is_simulation', true)->exists()) {
                throw new RuntimeException('Hapus data simulasi Accounting sebelum mengembalikan migrasi.');
            }
        }
        foreach ($tables as $table) {
            Schema::table($table, function (Blueprint $blueprint) {
                $blueprint->dropIndex(['is_simulation']);
                $blueprint->dropColumn('is_simulation');
            });
        }
    }
};
