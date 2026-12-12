<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Money figures in Project, Inventory, and Aset become a permission of their own.
 *
 * Roles that already work with money keep seeing it: the Super Admin, Accounting users, executives with
 * approval override, and those who manage the module. Every other role now sees "Rp •••" until it is
 * ticked on the Role & Akses page.
 */
return new class extends Migration
{
    /** @var array<string, list<string>> */
    private const GRANTED_WITH = [
        'project.amounts.view' => ['accounting.view', 'approval.override', 'project.manage'],
        'inventory.amounts.view' => ['accounting.view', 'approval.override', 'inventory.manage', 'inventory.transactions.manage'],
        'asset.amounts.view' => ['accounting.view', 'approval.override', 'asset.depreciation.view', 'asset.transactions.in.record'],
    ];

    public function up(): void
    {
        if (! Schema::hasTable('permissions') || ! Schema::hasTable('roles')) {
            return;
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        foreach (self::GRANTED_WITH as $name => $holders) {
            $permission = Permission::findOrCreate($name, 'web');
            Role::query()->where('guard_name', 'web')
                ->where(fn ($roles) => $roles->where('name', 'Super Admin')->orWhereHas('permissions', fn ($query) => $query->whereIn('name', $holders)))
                ->get()->each(fn (Role $role) => $role->givePermissionTo($permission));
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        if (! Schema::hasTable('permissions')) {
            return;
        }
        Permission::query()->where('guard_name', 'web')->whereIn('name', array_keys(self::GRANTED_WITH))->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
