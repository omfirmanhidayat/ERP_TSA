<?php

use App\Services\AssetAccess;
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
        Schema::table('inventory_items', function (Blueprint $table) {
            $table->string('barcode', 80)->nullable()->unique()->after('code');
            $table->boolean('uses_barcode_scanner')->default(false)->after('is_active');
        });

        Schema::create('inventory_scan_reports', function (Blueprint $table) {
            $table->id();
            $table->string('document_number', 40)->unique();
            $table->foreignId('warehouse_id')->constrained('inventory_warehouses')->cascadeOnDelete();
            $table->foreignId('target_warehouse_id')->nullable()->constrained('inventory_warehouses')->nullOnDelete();
            $table->foreignId('scanner_user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('approver_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status', 20)->default('pending');
            $table->date('scan_date');
            $table->decimal('total_quantity', 14, 4)->default(0);
            $table->decimal('total_value', 16, 2)->default(0);
            $table->text('notes')->nullable();
            $table->text('rejection_reason')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('rejected_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'scan_date']);
            $table->index(['warehouse_id', 'status']);
        });

        Schema::create('inventory_scan_report_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('scan_report_id')->constrained('inventory_scan_reports')->cascadeOnDelete();
            $table->foreignId('item_id')->constrained('inventory_items')->cascadeOnDelete();
            $table->string('serial_number', 120);
            $table->decimal('unit_value', 16, 2)->default(0);
            $table->string('notes', 255)->nullable();
            $table->timestamps();

            $table->index(['scan_report_id', 'item_id']);
        });

        Schema::create('inventory_serial_numbers', function (Blueprint $table) {
            $table->id();
            $table->string('serial_number', 120)->unique();
            $table->foreignId('item_id')->constrained('inventory_items')->cascadeOnDelete();
            $table->foreignId('warehouse_id')->nullable()->constrained('inventory_warehouses')->nullOnDelete();
            $table->foreignId('scan_report_id')->nullable()->constrained('inventory_scan_reports')->nullOnDelete();
            $table->foreignId('grn_movement_id')->nullable()->constrained('inventory_movements')->nullOnDelete();
            $table->foreignId('issue_movement_id')->nullable()->constrained('inventory_movements')->nullOnDelete();
            $table->decimal('unit_value', 16, 2)->default(0);
            $table->string('status', 20)->default('pending');
            $table->foreignId('scanned_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('scanned_at')->nullable();
            $table->timestamps();

            $table->index(['item_id', 'status']);
            $table->index(['warehouse_id', 'status']);
        });

        if (Schema::hasTable('inventory_settings')) {
            $now = now();
            DB::table('inventory_settings')->updateOrInsert(
                ['key' => 'prefix_scn'],
                ['value' => 'SCN', 'updated_at' => $now, 'created_at' => $now]
            );
        }

        if (Schema::hasTable('permissions') && Schema::hasTable('roles')) {
            app(PermissionRegistrar::class)->forgetCachedPermissions();

            $usePerm = Permission::findOrCreate('inventory.scanner.use', 'web');
            $approvePerm = Permission::findOrCreate('inventory.scanner.approve', 'web');

            foreach (['Super Admin', 'Warehouse'] as $roleName) {
                if ($role = Role::where('name', $roleName)->where('guard_name', 'web')->first()) {
                    $role->givePermissionTo([$usePerm, $approvePerm]);
                }
            }
            foreach (['Finance', 'CEO', 'CFO', 'CTO'] as $roleName) {
                if ($role = Role::where('name', $roleName)->where('guard_name', 'web')->first()) {
                    $role->givePermissionTo($approvePerm);
                }
            }

            $scannerRole = Role::findOrCreate('Scanner Gudang', 'web');
            if ($scannerRole->wasRecentlyCreated) {
                $scannerRole->syncPermissions(array_values(array_unique([
                    'inventory.view',
                    'inventory.master.view',
                    'inventory.scanner.use',
                    'inventory.requests.view',
                    'inventory.requests.create',
                    ...array_keys(AssetAccess::OWN),
                ])));
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('inventory_serial_numbers');
        Schema::dropIfExists('inventory_scan_report_items');
        Schema::dropIfExists('inventory_scan_reports');

        Schema::table('inventory_items', function (Blueprint $table) {
            $table->dropUnique(['barcode']);
            $table->dropColumn(['barcode', 'uses_barcode_scanner']);
        });
    }
};
