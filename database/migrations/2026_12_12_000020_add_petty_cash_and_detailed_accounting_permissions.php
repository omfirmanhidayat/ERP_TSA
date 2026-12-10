<?php

use App\Models\User;
use App\Services\AccountingAccess;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('accounting_accounts', function (Blueprint $table) {
            $table->boolean('is_petty_cash')->default(false)->after('is_cash');
        });

        $existingPettyCash = DB::table('accounting_accounts')->where('code', '1105')->first();
        if ($existingPettyCash) {
            DB::table('accounting_accounts')->where('id', $existingPettyCash->id)->update([
                'is_cash' => true,
                'is_petty_cash' => true,
            ]);
        } else {
            DB::table('accounting_accounts')->insert([
                'code' => '1105',
                'name' => 'Kas Kecil (Petty Cash)',
                'type' => 'asset',
                'is_cash' => true,
                'is_petty_cash' => true,
                'is_control' => false,
                'report_group' => 'cash',
            ]);
        }

        $registrar = app(PermissionRegistrar::class);
        $registrar->forgetCachedPermissions();

        $all = array_unique([
            'accounting.view',
            'accounting.manage',
            ...array_keys(AccountingAccess::PERMISSIONS),
        ]);
        foreach ($all as $name) {
            Permission::findOrCreate($name, 'web');
        }
        $registrar->forgetCachedPermissions();

        Role::where('guard_name', 'web')->with('permissions')->each(function (Role $role) use ($all): void {
            if ($role->name === 'Super Admin') {
                $role->givePermissionTo($all);

                return;
            }
            $current = $role->permissions->pluck('name');
            $grants = collect();
            if ($current->contains('accounting.view')) {
                $grants = $grants->merge(AccountingAccess::LEGACY['accounting.view']);
            }
            if ($current->contains('accounting.cash.manage') || $current->contains('accounting.manage')) {
                $grants->push('accounting.petty_cash.manage');
            }
            if ($grants->isNotEmpty()) {
                $role->givePermissionTo($grants->unique()->all());
            }
        });

        User::with('permissions')->each(function (User $user): void {
            $current = $user->permissions->pluck('name');
            $grants = collect();
            if ($current->contains('accounting.view')) {
                $grants = $grants->merge(AccountingAccess::LEGACY['accounting.view']);
            }
            if ($current->contains('accounting.cash.manage') || $current->contains('accounting.manage')) {
                $grants->push('accounting.petty_cash.manage');
            }
            if ($grants->isNotEmpty()) {
                $user->givePermissionTo($grants->unique()->all());
            }
        });

        $registrar->forgetCachedPermissions();
    }

    public function down(): void
    {
        $newOnly = array_values(array_unique([
            ...AccountingAccess::VIEW_PERMISSIONS,
            'accounting.petty_cash.manage',
        ]));
        Permission::where('guard_name', 'web')->whereIn('name', $newOnly)->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        Schema::table('accounting_accounts', function (Blueprint $table) {
            $table->dropColumn('is_petty_cash');
        });
    }
};
