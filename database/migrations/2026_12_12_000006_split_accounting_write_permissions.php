<?php

use App\Services\AccountingAccess;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    public function up(): void
    {
        DB::transaction(function () {
            $permissions = array_map(fn (string $name) => Permission::findOrCreate($name, 'web'), array_keys(AccountingAccess::PERMISSIONS));
            Role::where('name', 'Super Admin')->where('guard_name', 'web')->first()?->givePermissionTo($permissions);
            $finance = Role::where('name', 'Finance')->where('guard_name', 'web')->first();
            if ($finance?->permissions()->where('name', 'accounting.manage')->exists()) {
                $finance->givePermissionTo($permissions);
                $finance->revokePermissionTo('accounting.manage');
            }
        });
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        DB::transaction(function () {
            $permissions = array_keys(AccountingAccess::PERMISSIONS);
            $finance = Role::where('name', 'Finance')->where('guard_name', 'web')->first();
            if ($finance?->permissions()->whereIn('name', $permissions)->count() === count($permissions)) {
                $finance->givePermissionTo(Permission::findOrCreate('accounting.manage', 'web'));
            }
            Permission::query()->where('guard_name', 'web')->whereIn('name', $permissions)->delete();
        });
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
