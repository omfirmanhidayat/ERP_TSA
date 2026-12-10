<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('accounting_asset_links', function (Blueprint $table) {
            $table->id();
            $table->foreignId('accounting_line_id')->constrained('accounting_lines')->restrictOnDelete();
            $table->foreignId('asset_transaction_line_id')->unique()
                ->constrained('asset_transaction_lines', indexName: 'accounting_asset_links_source_fk')->restrictOnDelete();
            $table->unsignedBigInteger('amount');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('accounting_asset_links');
    }
};
