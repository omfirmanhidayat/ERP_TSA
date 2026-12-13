<?php

use App\Services\AssetAccess;
use App\Services\ProjectAccess;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Permissions for the operations of IKR, Maintenance, and Dismantle contracts (dispatch, WO Saya, QC evidence,
 * material, rates, active customers, reconciliation, billing, technician fees) and the Teknisi Project role.
 *
 * Each new permission goes to the roles holding the permission it grew out of, and the project roles get the
 * new permissions their starting set now lists. Roles are created only when missing.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('permissions') || ! Schema::hasTable('roles')) {
            return;
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (ProjectAccess::OPERATIONS as $name) {
            Permission::findOrCreate($name, 'web');
        }
        foreach (ProjectAccess::OPERATIONS as $name) {
            $holders = ProjectAccess::GRANTED_WITH[$name];
            Role::query()->where('guard_name', 'web')
                ->where(fn ($roles) => $roles->where('name', 'Super Admin')->orWhereHas('permissions', fn ($query) => $query->whereIn('name', $holders)))
                ->get()->each(fn (Role $role) => $role->givePermissionTo($name));
        }

        $known = Permission::query()->where('guard_name', 'web')->pluck('name')->all();
        foreach (ProjectAccess::ROLES as $name => $permissions) {
            $role = Role::query()->where('guard_name', 'web')->where('name', $name)->first();
            if ($role) {
                $role->givePermissionTo(array_values(array_intersect($permissions, ProjectAccess::OPERATIONS)));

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
        Role::query()->where('guard_name', 'web')->where('name', 'Teknisi Project')->whereDoesntHave('users')->delete();
        Permission::query()->where('guard_name', 'web')->whereIn('name', ProjectAccess::OPERATIONS)->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
