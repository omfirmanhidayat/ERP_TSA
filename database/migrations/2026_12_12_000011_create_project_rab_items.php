<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            $table->unsignedInteger('rab_revision')->default(0);
        });

        Schema::create('project_rab_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('account_id')->nullable()->constrained('accounting_accounts')->restrictOnDelete();
            $table->string('category', 24);
            $table->string('description', 160);
            $table->string('unit', 24);
            $table->unsignedInteger('quantity_milli');
            $table->unsignedBigInteger('unit_price');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('project_rab_items');
        Schema::table('projects', fn (Blueprint $table) => $table->dropColumn('rab_revision'));
    }
};
