<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('projects', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30)->unique();
            $table->string('name', 150);
            $table->string('client', 120)->nullable();
            $table->string('location', 150)->nullable();
            $table->text('description')->nullable();
            $table->string('status', 20)->index();
            $table->date('starts_on');
            $table->date('ends_on')->nullable();
            $table->unsignedBigInteger('budget')->default(0);
            $table->boolean('is_demo')->default(false);
            $table->timestamps();
        });

        Schema::create('project_employee', function (Blueprint $table) {
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->primary(['project_id', 'employee_id']);
        });

        Schema::create('project_milestones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->string('name', 120);
            $table->date('due_on');
            $table->date('completed_on')->nullable();
            $table->timestamps();
        });

        foreach (['assets', 'asset_transactions', 'asset_transaction_lines', 'accounting_documents', 'accounting_journals', 'accounting_budgets'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->foreignId('project_id')->nullable()->constrained()->restrictOnDelete();
                $table->index('project_id');
            });
        }
    }

    public function down(): void
    {
        foreach (['assets', 'asset_transactions', 'asset_transaction_lines', 'accounting_documents', 'accounting_journals', 'accounting_budgets'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->dropForeign(['project_id']);
                $table->dropIndex(['project_id']);
                $table->dropColumn('project_id');
            });
        }
        Schema::dropIfExists('project_milestones');
        Schema::dropIfExists('project_employee');
        Schema::dropIfExists('projects');
    }
};
