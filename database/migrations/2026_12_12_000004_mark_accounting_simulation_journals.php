<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('accounting_journals', function (Blueprint $table) {
            $table->boolean('is_simulation')->default(false);
            $table->index(['is_simulation', 'date']);
        });
    }

    public function down(): void
    {
        if (DB::table('accounting_journals')->where('is_simulation', true)->exists()) {
            throw new RuntimeException('Hapus jurnal simulasi dari Accounting sebelum mengembalikan migrasi.');
        }
        Schema::table('accounting_journals', function (Blueprint $table) {
            $table->dropIndex(['is_simulation', 'date']);
            $table->dropColumn('is_simulation');
        });
    }
};
