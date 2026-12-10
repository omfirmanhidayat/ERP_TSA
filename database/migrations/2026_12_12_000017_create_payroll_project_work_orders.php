<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payroll_project_wo_schemes', function (Blueprint $table) {
            $table->foreignId('project_id')->primary()->constrained()->restrictOnDelete();
            $table->json('rules');
            $table->unsignedInteger('version')->default(1);
            $table->timestamps();
        });

        Schema::create('payroll_project_wo_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payroll_period_id')->constrained()->cascadeOnDelete();
            $table->foreignId('project_id')->constrained()->restrictOnDelete();
            $table->foreignId('employee_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('wo_count');
            $table->json('rules');
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['payroll_period_id', 'project_id', 'employee_id'], 'payroll_project_wo_period_project_employee_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payroll_project_wo_entries');
        Schema::dropIfExists('payroll_project_wo_schemes');
    }
};
