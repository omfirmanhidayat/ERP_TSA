<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\PermissionRegistrar;

/**
 * Lokasi kerja becomes its own permission on the Role & akses page. Every role that could open it through
 * Pengaturan HRIS keeps it, so nobody loses the menu on the day this runs.
 */
return new class extends Migration
{
    private const NAME = 'hris.work_sites.manage';

    public function up(): void
    {
        if (! Schema::hasTable('permissions')) {
            return;
        }
        $permissionId = DB::table('permissions')->where('name', self::NAME)->where('guard_name', 'web')->value('id')
            ?? DB::table('permissions')->insertGetId(['name' => self::NAME, 'guard_name' => 'web', 'created_at' => now(), 'updated_at' => now()]);
        $settingsId = DB::table('permissions')->where('name', 'hris.settings.manage')->where('guard_name', 'web')->value('id');
        if ($settingsId) {
            $roles = DB::table('role_has_permissions')->where('permission_id', $settingsId)->pluck('role_id');
            foreach ($roles as $roleId) {
                DB::table('role_has_permissions')->insertOrIgnore(['permission_id' => $permissionId, 'role_id' => $roleId]);
            }
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        if (! Schema::hasTable('permissions')) {
            return;
        }
        $permissionId = DB::table('permissions')->where('name', self::NAME)->value('id');
        if ($permissionId) {
            DB::table('role_has_permissions')->where('permission_id', $permissionId)->delete();
            DB::table('model_has_permissions')->where('permission_id', $permissionId)->delete();
            DB::table('permissions')->where('id', $permissionId)->delete();
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
