<?php

use App\Models\InventoryPurchaseOrder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('inventory_movements', function (Blueprint $table) {
            $table->string('receipt_source', 32)->nullable()->after('transaction_type');
            $table->index(['transaction_type', 'receipt_source'], 'inv_mov_type_source_idx');
        });

        DB::table('inventory_movements')
            ->where('transaction_type', 'grn')
            ->where('reference_type', InventoryPurchaseOrder::class)
            ->update(['receipt_source' => 'purchase_po']);
    }

    public function down(): void
    {
        Schema::table('inventory_movements', function (Blueprint $table) {
            $table->dropIndex('inv_mov_type_source_idx');
            $table->dropColumn('receipt_source');
        });
    }
};
