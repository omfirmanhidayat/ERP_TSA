<?php

use App\Services\EmployeeRequestAccess;
use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    public function up(): void
    {
        $permissions = collect(EmployeeRequestAccess::TEAM_PERMISSIONS)->map(fn (string $name) => Permission::findOrCreate($name, 'web'));
        foreach (Role::where('guard_name', 'web')->whereIn('name', ['Atasan', 'Super Admin'])->get() as $role) {
            $role->givePermissionTo($role->name === 'Atasan' ? $permissions->take(3) : $permissions);
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Permission::where('guard_name', 'web')->whereIn('name', EmployeeRequestAccess::TEAM_PERMISSIONS)->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
