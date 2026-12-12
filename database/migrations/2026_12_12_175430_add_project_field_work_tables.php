<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('project_areas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->string('code', 30);
            $table->string('name', 120);
            $table->string('notes', 255)->nullable();
            $table->timestamps();
            $table->unique(['project_id', 'code']);
        });

        Schema::create('project_work_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('project_area_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('name', 160);
            $table->string('unit', 24);
            $table->unsignedBigInteger('target_milli');
            $table->unsignedBigInteger('production_target_milli')->nullable();
            $table->string('production_period', 8)->default('day');
            $table->timestamps();
        });

        Schema::create('project_field_orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->string('number', 40);
            $table->string('type', 16);
            $table->string('title', 160);
            $table->foreignId('project_area_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('project_team_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('employee_id')->nullable()->constrained()->nullOnDelete();
            $table->string('location', 255)->nullable();
            $table->date('scheduled_on');
            $table->string('status', 16)->default('open');
            $table->date('completed_on')->nullable();
            $table->string('notes', 500)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['project_id', 'number']);
            $table->index(['project_id', 'status']);
            $table->index('completed_on');
        });

        Schema::create('project_daily_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->date('report_date');
            $table->foreignId('project_work_item_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('project_team_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('project_field_order_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedBigInteger('volume_milli')->default(0);
            $table->string('notes', 500)->nullable();
            $table->string('photo_path')->nullable();
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->foreignId('reported_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['project_id', 'report_date']);
        });

        Schema::create('project_issues', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('project_area_id')->nullable()->constrained()->nullOnDelete();
            $table->string('title', 160);
            $table->string('description', 1000)->nullable();
            $table->string('severity', 8)->default('medium');
            $table->string('status', 12)->default('open');
            $table->date('reported_on');
            $table->date('resolved_on')->nullable();
            $table->string('resolution', 500)->nullable();
            $table->foreignId('reported_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['project_id', 'status']);
        });

        Schema::table('project_rab_items', function (Blueprint $table) {
            $table->foreignId('inventory_item_id')->nullable()->after('account_id')->constrained('inventory_items')->nullOnDelete();
        });

        if (Schema::hasTable('permissions') && Schema::hasTable('roles')) {
            app(PermissionRegistrar::class)->forgetCachedPermissions();
            $permission = Permission::findOrCreate('project.field.manage', 'web');
            Role::query()->where('guard_name', 'web')->whereHas('permissions', fn ($query) => $query->where('name', 'project.manage'))
                ->get()->each(fn (Role $role) => $role->givePermissionTo($permission));
            app(PermissionRegistrar::class)->forgetCachedPermissions();
        }
    }

    public function down(): void
    {
        Schema::table('project_rab_items', fn (Blueprint $table) => $table->dropConstrainedForeignId('inventory_item_id'));
        Schema::dropIfExists('project_issues');
        Schema::dropIfExists('project_daily_reports');
        Schema::dropIfExists('project_field_orders');
        Schema::dropIfExists('project_work_items');
        Schema::dropIfExists('project_areas');
    }
};
