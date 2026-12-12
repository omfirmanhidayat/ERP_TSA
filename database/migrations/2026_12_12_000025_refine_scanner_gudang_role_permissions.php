<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('roles') || ! Schema::hasTable('permissions')) {
            return;
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        if ($scannerRole = Role::where('name', 'Scanner Gudang')->where('guard_name', 'web')->first()) {
            $scannerRole->syncPermissions(['inventory.view', 'inventory.scanner.use']);
        }
    }

    public function down(): void
    {
        // Biarkan hak akses disesuaikan melalui Role & Akses bila di-rollback.
    }
};
