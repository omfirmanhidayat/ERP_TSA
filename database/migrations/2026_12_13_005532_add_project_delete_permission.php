<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Deleting a project becomes its own permission, given to the Super Admin, the Project Manager role, and every
 * role that can create and change projects.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('permissions') || ! Schema::hasTable('roles')) {
            return;
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $permission = Permission::findOrCreate('project.delete', 'web');
        Role::query()->where('guard_name', 'web')
            ->where(fn ($roles) => $roles->whereIn('name', ['Super Admin', 'Project Manager'])->orWhereHas('permissions', fn ($query) => $query->where('name', 'project.manage')))
            ->get()->each(fn (Role $role) => $role->givePermissionTo($permission));
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        if (Schema::hasTable('permissions')) {
            Permission::query()->where('guard_name', 'web')->where('name', 'project.delete')->delete();
            app(PermissionRegistrar::class)->forgetCachedPermissions();
        }
    }
};
