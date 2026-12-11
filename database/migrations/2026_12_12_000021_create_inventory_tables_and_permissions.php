<?php

use App\Services\InventoryAccess;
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
        Schema::create('inventory_categories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('parent_id')->nullable()->constrained('inventory_categories')->nullOnDelete();
            $table->string('code', 32)->unique();
            $table->string('name', 120);
            $table->string('description', 255)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('inventory_uoms', function (Blueprint $table) {
            $table->id();
            $table->string('code', 24)->unique();
            $table->string('name', 80);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('inventory_warehouses', function (Blueprint $table) {
            $table->id();
            $table->string('code', 32)->unique();
            $table->string('name', 120);
            $table->string('address', 255)->nullable();
            $table->foreignId('pic_employee_id')->nullable()->constrained('employees')->nullOnDelete();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('inventory_locations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('warehouse_id')->constrained('inventory_warehouses')->cascadeOnDelete();
            $table->string('code', 40);
            $table->string('rack', 60)->nullable();
            $table->string('bin', 60)->nullable();
            $table->string('name', 120);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['warehouse_id', 'code']);
        });

        Schema::create('inventory_suppliers', function (Blueprint $table) {
            $table->id();
            $table->string('code', 32)->unique();
            $table->string('name', 140);
            $table->string('contact_name', 120)->nullable();
            $table->string('phone', 40)->nullable();
            $table->string('email', 120)->nullable();
            $table->string('address', 255)->nullable();
            $table->string('npwp', 40)->nullable();
            $table->string('payment_terms', 80)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('inventory_items', function (Blueprint $table) {
            $table->id();
            $table->string('code', 40)->unique();
            $table->string('name', 160);
            $table->foreignId('category_id')->nullable()->constrained('inventory_categories')->nullOnDelete();
            $table->foreignId('sub_category_id')->nullable()->constrained('inventory_categories')->nullOnDelete();
            $table->foreignId('base_uom_id')->constrained('inventory_uoms');
            $table->foreignId('default_supplier_id')->nullable()->constrained('inventory_suppliers')->nullOnDelete();
            $table->decimal('min_stock', 14, 3)->default(0);
            $table->decimal('standard_price', 16, 2)->default(0);
            $table->decimal('avg_cost', 16, 2)->default(0);
            $table->string('description', 500)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('inventory_uom_conversions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('item_id')->nullable()->constrained('inventory_items')->cascadeOnDelete();
            $table->foreignId('from_uom_id')->constrained('inventory_uoms')->cascadeOnDelete();
            $table->foreignId('to_uom_id')->constrained('inventory_uoms')->cascadeOnDelete();
            $table->decimal('factor', 16, 6);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('inventory_stocks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('item_id')->constrained('inventory_items')->cascadeOnDelete();
            $table->foreignId('warehouse_id')->constrained('inventory_warehouses')->cascadeOnDelete();
            $table->foreignId('location_id')->nullable()->constrained('inventory_locations')->nullOnDelete();
            $table->decimal('quantity', 14, 3)->default(0);
            $table->decimal('avg_cost', 16, 2)->default(0);
            $table->timestamp('last_in_at')->nullable();
            $table->timestamp('last_out_at')->nullable();
            $table->timestamps();

            $table->index(['item_id', 'warehouse_id']);
        });

        Schema::create('inventory_movements', function (Blueprint $table) {
            $table->id();
            $table->string('document_number', 50);
            $table->string('transaction_type', 32);
            $table->date('movement_date');
            $table->foreignId('item_id')->constrained('inventory_items');
            $table->foreignId('warehouse_id')->constrained('inventory_warehouses');
            $table->foreignId('location_id')->nullable()->constrained('inventory_locations')->nullOnDelete();
            $table->foreignId('uom_id')->nullable()->constrained('inventory_uoms')->nullOnDelete();
            $table->decimal('input_qty', 14, 3)->default(0);
            $table->decimal('conversion_factor', 16, 6)->default(1);
            $table->string('direction', 8);
            $table->decimal('base_qty', 14, 3);
            $table->decimal('signed_qty', 14, 3);
            $table->decimal('balance_after', 14, 3)->default(0);
            $table->decimal('unit_cost', 16, 2)->default(0);
            $table->decimal('total_cost', 18, 2)->default(0);
            $table->foreignId('project_id')->nullable()->constrained('projects')->nullOnDelete();
            $table->foreignId('employee_id')->nullable()->constrained('employees')->nullOnDelete();
            $table->foreignId('project_client_id')->nullable()->constrained('project_clients')->nullOnDelete();
            $table->foreignId('supplier_id')->nullable()->constrained('inventory_suppliers')->nullOnDelete();
            $table->string('reference_type', 64)->nullable();
            $table->unsignedBigInteger('reference_id')->nullable();
            $table->string('notes', 500)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['item_id', 'movement_date']);
            $table->index(['warehouse_id', 'item_id']);
            $table->index('document_number');
        });

        Schema::create('inventory_stock_layers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('item_id')->constrained('inventory_items')->cascadeOnDelete();
            $table->foreignId('warehouse_id')->constrained('inventory_warehouses')->cascadeOnDelete();
            $table->foreignId('location_id')->nullable()->constrained('inventory_locations')->nullOnDelete();
            $table->foreignId('movement_id')->nullable()->constrained('inventory_movements')->nullOnDelete();
            $table->date('received_date');
            $table->decimal('initial_qty', 14, 3);
            $table->decimal('remaining_qty', 14, 3);
            $table->decimal('unit_cost', 16, 2)->default(0);
            $table->timestamps();

            $table->index(['item_id', 'warehouse_id', 'remaining_qty', 'received_date'], 'inv_layers_fifo_idx');
        });

        Schema::create('inventory_opnames', function (Blueprint $table) {
            $table->id();
            $table->string('document_number', 50)->unique();
            $table->date('opname_date');
            $table->foreignId('warehouse_id')->constrained('inventory_warehouses');
            $table->string('status', 20)->default('draft');
            $table->string('notes', 500)->nullable();
            $table->foreignId('created_by')->constrained('users');
            $table->foreignId('posted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('posted_at')->nullable();
            $table->timestamps();
        });

        Schema::create('inventory_opname_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('opname_id')->constrained('inventory_opnames')->cascadeOnDelete();
            $table->foreignId('item_id')->constrained('inventory_items');
            $table->foreignId('location_id')->nullable()->constrained('inventory_locations')->nullOnDelete();
            $table->decimal('system_qty', 14, 3)->default(0);
            $table->decimal('physical_qty', 14, 3)->default(0);
            $table->decimal('difference_qty', 14, 3)->default(0);
            $table->decimal('unit_cost', 16, 2)->default(0);
            $table->string('notes', 255)->nullable();
            $table->timestamps();
        });

        Schema::create('inventory_requests', function (Blueprint $table) {
            $table->id();
            $table->string('type', 8);
            $table->string('document_number', 50)->unique();
            $table->date('request_date');
            $table->date('needed_date')->nullable();
            $table->foreignId('warehouse_id')->nullable()->constrained('inventory_warehouses')->nullOnDelete();
            $table->foreignId('project_id')->nullable()->constrained('projects')->nullOnDelete();
            $table->foreignId('employee_id')->nullable()->constrained('employees')->nullOnDelete();
            $table->string('source', 20)->default('web');
            $table->string('status', 24)->default('pending');
            $table->unsignedTinyInteger('current_level')->default(1);
            $table->unsignedTinyInteger('max_level')->default(2);
            $table->string('notes', 500)->nullable();
            $table->foreignId('requested_by')->constrained('users');
            $table->timestamps();
        });

        Schema::create('inventory_request_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('request_id')->constrained('inventory_requests')->cascadeOnDelete();
            $table->foreignId('item_id')->constrained('inventory_items');
            $table->foreignId('uom_id')->constrained('inventory_uoms');
            $table->decimal('quantity', 14, 3);
            $table->decimal('base_quantity', 14, 3);
            $table->decimal('fulfilled_quantity', 14, 3)->default(0);
            $table->decimal('estimated_price', 16, 2)->default(0);
            $table->string('notes', 255)->nullable();
            $table->timestamps();
        });

        Schema::create('inventory_approvals', function (Blueprint $table) {
            $table->id();
            $table->string('approvable_type', 120);
            $table->unsignedBigInteger('approvable_id');
            $table->unsignedTinyInteger('level');
            $table->string('role_name', 64);
            $table->string('status', 24)->default('pending');
            $table->foreignId('approver_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->string('notes', 255)->nullable();
            $table->timestamps();

            $table->index(['approvable_type', 'approvable_id', 'level'], 'inv_approvals_lookup_idx');
        });

        Schema::create('inventory_purchase_orders', function (Blueprint $table) {
            $table->id();
            $table->string('document_number', 50)->unique();
            $table->date('order_date');
            $table->date('expected_date')->nullable();
            $table->foreignId('supplier_id')->constrained('inventory_suppliers');
            $table->foreignId('warehouse_id')->constrained('inventory_warehouses');
            $table->foreignId('request_id')->nullable()->constrained('inventory_requests')->nullOnDelete();
            $table->foreignId('project_id')->nullable()->constrained('projects')->nullOnDelete();
            $table->string('status', 24)->default('draft');
            $table->decimal('total_amount', 18, 2)->default(0);
            $table->string('notes', 500)->nullable();
            $table->foreignId('created_by')->constrained('users');
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();
        });

        Schema::create('inventory_purchase_order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('purchase_order_id')->constrained('inventory_purchase_orders')->cascadeOnDelete();
            $table->foreignId('item_id')->constrained('inventory_items');
            $table->foreignId('uom_id')->constrained('inventory_uoms');
            $table->decimal('quantity', 14, 3);
            $table->decimal('base_quantity', 14, 3);
            $table->decimal('received_base_quantity', 14, 3)->default(0);
            $table->decimal('unit_price', 16, 2)->default(0);
            $table->decimal('subtotal', 18, 2)->default(0);
            $table->string('notes', 255)->nullable();
            $table->timestamps();
        });

        Schema::create('inventory_settings', function (Blueprint $table) {
            $table->id();
            $table->string('key', 64)->unique();
            $table->text('value')->nullable();
            $table->timestamps();
        });

        Schema::create('inventory_sequences', function (Blueprint $table) {
            $table->id();
            $table->string('doc_type', 16);
            $table->string('period_key', 16);
            $table->unsignedInteger('last_number')->default(0);
            $table->timestamps();

            $table->unique(['doc_type', 'period_key']);
        });

        $now = now();
        foreach ([
            ['PCS', 'Pcs / Buah'],
            ['UNIT', 'Unit'],
            ['BOX', 'Box / Dus'],
            ['ROLL', 'Roll / Gulung'],
            ['MTR', 'Meter'],
            ['PACK', 'Pack'],
            ['SET', 'Set'],
        ] as [$code, $name]) {
            DB::table('inventory_uoms')->updateOrInsert(
                ['code' => $code],
                ['name' => $name, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now]
            );
        }

        foreach ([
            'valuation_method' => 'average',
            'number_reset' => 'monthly',
            'prefix_grn' => 'GRN',
            'prefix_out' => 'OUT',
            'prefix_trf' => 'TRF',
            'prefix_ret' => 'RET',
            'prefix_adj' => 'ADJ',
            'prefix_opn' => 'OPN',
            'prefix_mr' => 'MR',
            'prefix_pr' => 'PR',
            'prefix_po' => 'PO',
            'mr_approval_l1_role' => 'Atasan',
            'mr_approval_l2_role' => 'Warehouse',
            'pr_approval_l1_role' => 'Atasan',
            'pr_approval_l2_role' => 'Finance',
        ] as $key => $value) {
            DB::table('inventory_settings')->updateOrInsert(
                ['key' => $key],
                ['value' => $value, 'created_at' => $now, 'updated_at' => $now]
            );
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $all = array_keys(InventoryAccess::PERMISSIONS);
        foreach ($all as $permission) {
            Permission::findOrCreate($permission, 'web');
        }

        $roleGrants = [
            'Super Admin' => $all,
            'Warehouse' => ['inventory.view', 'inventory.master.view', 'inventory.master.manage', 'inventory.transactions.view', 'inventory.transactions.manage', 'inventory.requests.view', 'inventory.requests.create', 'inventory.requests.approve', 'inventory.reports.view', 'inventory.settings.manage'],
            'Finance' => ['inventory.view', 'inventory.master.view', 'inventory.transactions.view', 'inventory.requests.view', 'inventory.requests.approve', 'inventory.reports.view'],
            'CEO' => ['inventory.view', 'inventory.master.view', 'inventory.transactions.view', 'inventory.requests.view', 'inventory.requests.approve', 'inventory.reports.view'],
            'CFO' => ['inventory.view', 'inventory.master.view', 'inventory.transactions.view', 'inventory.requests.view', 'inventory.requests.approve', 'inventory.reports.view'],
            'CTO' => ['inventory.view', 'inventory.master.view', 'inventory.transactions.view', 'inventory.requests.view', 'inventory.requests.approve', 'inventory.reports.view'],
            'Atasan' => ['inventory.view', 'inventory.master.view', 'inventory.requests.view', 'inventory.requests.create', 'inventory.requests.approve', 'inventory.reports.view'],
            'HR Admin' => ['inventory.view', 'inventory.requests.view', 'inventory.requests.create'],
            'Karyawan' => ['inventory.view', 'inventory.requests.view', 'inventory.requests.create'],
        ];

        foreach ($roleGrants as $roleName => $perms) {
            if ($role = Role::where('name', $roleName)->first()) {
                $role->givePermissionTo($perms);
            }
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (array_keys(InventoryAccess::PERMISSIONS) as $permission) {
            if ($perm = Permission::where('name', $permission)->where('guard_name', 'web')->first()) {
                $perm->delete();
            }
        }

        foreach ([
            'inventory_sequences',
            'inventory_settings',
            'inventory_purchase_order_items',
            'inventory_purchase_orders',
            'inventory_approvals',
            'inventory_request_items',
            'inventory_requests',
            'inventory_opname_items',
            'inventory_opnames',
            'inventory_stock_layers',
            'inventory_movements',
            'inventory_stocks',
            'inventory_uom_conversions',
            'inventory_items',
            'inventory_suppliers',
            'inventory_locations',
            'inventory_warehouses',
            'inventory_uoms',
            'inventory_categories',
        ] as $table) {
            Schema::dropIfExists($table);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
