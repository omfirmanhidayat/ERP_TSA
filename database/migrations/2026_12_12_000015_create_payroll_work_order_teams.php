<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payroll_work_order_teams', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payroll_period_id')->constrained()->cascadeOnDelete();
            $table->string('name', 100);
            $table->unsignedInteger('wo_count');
            $table->unsignedBigInteger('vendor_rate');
            $table->json('tiers');
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['payroll_period_id', 'name']);
        });

        Schema::create('payroll_work_order_team_members', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payroll_work_order_team_id')->constrained(indexName: 'payroll_wo_members_team_fk')->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained()->restrictOnDelete();
            $table->unique(['payroll_work_order_team_id', 'employee_id'], 'payroll_wo_team_employee_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payroll_work_order_team_members');
        Schema::dropIfExists('payroll_work_order_teams');
    }
};
