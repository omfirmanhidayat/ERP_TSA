<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('project_bonus_schemes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payroll_period_id')->constrained()->cascadeOnDelete();
            $table->foreignId('project_id')->constrained()->restrictOnDelete();
            $table->string('unit', 30);
            $table->json('tiers');
            $table->timestamps();
            $table->unique(['payroll_period_id', 'project_id']);
        });

        Schema::create('project_bonus_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_bonus_scheme_id')->constrained()->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained()->restrictOnDelete();
            $table->string('reference', 100);
            $table->date('verified_on');
            $table->unsignedInteger('quantity');
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['project_bonus_scheme_id', 'employee_id', 'reference'], 'project_bonus_entry_reference_unique');
        });

        Schema::create('payroll_work_order_bonuses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payroll_period_id')->constrained()->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained()->restrictOnDelete();
            $table->string('reference', 100);
            $table->unsignedBigInteger('amount');
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['payroll_period_id', 'employee_id', 'reference'], 'payroll_wo_period_employee_reference_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payroll_work_order_bonuses');
        Schema::dropIfExists('project_bonus_entries');
        Schema::dropIfExists('project_bonus_schemes');
    }
};
