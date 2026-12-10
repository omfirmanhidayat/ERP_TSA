<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payroll_work_order_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payroll_period_id')->constrained()->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('wo_count');
            $table->unsignedBigInteger('vendor_rate')->nullable();
            $table->boolean('use_tier_base');
            $table->string('bonus_mode', 12);
            $table->unsignedBigInteger('flat_fee')->nullable();
            $table->json('tiers');
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['payroll_period_id', 'employee_id'], 'payroll_wo_entries_period_employee_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payroll_work_order_entries');
    }
};
