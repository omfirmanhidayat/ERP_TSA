<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            $table->unsignedBigInteger('contract_value')->nullable()->after('budget');
            $table->foreignId('pic_employee_id')->nullable()->after('work_site_id')->constrained('employees')->nullOnDelete();
        });

        Schema::table('project_types', function (Blueprint $table) {
            $table->string('category', 20)->nullable()->after('name');
        });

        Schema::create('project_type_milestones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_type_id')->constrained()->cascadeOnDelete();
            $table->string('name', 120);
            $table->string('kind', 16)->default('milestone');
            $table->unsignedSmallInteger('start_day')->default(0);
            $table->unsignedSmallInteger('duration_days')->default(1);
            $table->timestamps();
        });

        Schema::create('project_contracts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 12);
            $table->string('number', 100);
            $table->date('signed_on');
            $table->unsignedBigInteger('value')->nullable();
            $table->date('ends_on')->nullable();
            $table->string('description', 500)->nullable();
            $table->string('file_path')->nullable();
            $table->string('file_name')->nullable();
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['project_id', 'number']);
        });

        Schema::create('project_payment_terms', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->string('name', 120);
            $table->decimal('percent', 5, 2);
            $table->decimal('retention_percent', 5, 2)->default(0);
            $table->string('requirement', 255)->nullable();
            $table->date('planned_on')->nullable();
            $table->timestamps();
        });

        Schema::create('project_teams', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->string('name', 100);
            $table->foreignId('leader_employee_id')->nullable()->constrained('employees')->nullOnDelete();
            $table->timestamps();
            $table->unique(['project_id', 'name']);
        });

        Schema::create('project_team_members', function (Blueprint $table) {
            $table->foreignId('project_team_id')->constrained()->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->primary(['project_team_id', 'employee_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('project_team_members');
        Schema::dropIfExists('project_teams');
        Schema::dropIfExists('project_payment_terms');
        Schema::dropIfExists('project_contracts');
        Schema::dropIfExists('project_type_milestones');
        Schema::table('project_types', fn (Blueprint $table) => $table->dropColumn('category'));
        Schema::table('projects', function (Blueprint $table) {
            $table->dropConstrainedForeignId('pic_employee_id');
            $table->dropColumn('contract_value');
        });
    }
};
