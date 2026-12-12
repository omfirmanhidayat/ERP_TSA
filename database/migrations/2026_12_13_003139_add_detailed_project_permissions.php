<?php

use App\Services\AssetAccess;
use App\Services\ProjectAccess;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Project access is split into detailed permissions (settings, contracts, planning, network, QC, opname,
 * minutes, funds, reports) and the module gets its own starting roles.
 *
 * Every role keeps what it could do: a new permission goes to each role holding the permission it was
 * split from. The project roles are only created when missing, so changes made on Role & Akses stay.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('permissions') || ! Schema::hasTable('roles')) {
            return;
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (array_keys(ProjectAccess::permissions()) as $name) {
            Permission::findOrCreate($name, 'web');
        }
        foreach (ProjectAccess::GRANTED_WITH as $name => $holders) {
            Role::query()->where('guard_name', 'web')
                ->where(fn ($roles) => $roles->where('name', 'Super Admin')->orWhereHas('permissions', fn ($query) => $query->whereIn('name', $holders)))
                ->get()->each(fn (Role $role) => $role->givePermissionTo($name));
        }

        $known = Permission::query()->where('guard_name', 'web')->pluck('name')->all();
        foreach (ProjectAccess::ROLES as $name => $permissions) {
            if (Role::query()->where('guard_name', 'web')->where('name', $name)->exists()) {
                continue;
            }
            Role::create(['name' => $name, 'guard_name' => 'web'])
                ->syncPermissions(array_values(array_intersect([...$permissions, ...array_keys(AssetAccess::OWN)], $known)));
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        if (! Schema::hasTable('permissions')) {
            return;
        }
        Role::query()->where('guard_name', 'web')->whereIn('name', array_keys(ProjectAccess::ROLES))->whereDoesntHave('users')->delete();
        Permission::query()->where('guard_name', 'web')->whereIn('name', array_keys(ProjectAccess::GRANTED_WITH))->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
