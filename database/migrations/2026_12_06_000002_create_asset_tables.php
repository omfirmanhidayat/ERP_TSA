<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Fixed assets: what kinds there are, where each unit is, who holds it, and every movement.
 *
 * An item is a kind of thing (a laptop model, a fusion splicer). An asset is one tagged unit of
 * an item. Every change to a unit goes through a transaction, so its history can be read back.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('asset_categories', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->unique();
            $table->string('name');
            $table->string('description')->nullable();
            $table->string('depreciation_method', 20)->default('straight_line');
            $table->unsignedSmallInteger('useful_life_months')->default(48);
            $table->decimal('residual_percent', 5, 2)->default(0);
            $table->string('fiscal_group', 20)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('asset_branches', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->unique();
            $table->string('name');
            $table->string('city')->nullable();
            $table->string('address')->nullable();
            $table->foreignId('pic_employee_id')->nullable()->constrained('employees')->nullOnDelete();
            $table->string('phone', 30)->nullable();
            $table->boolean('is_warehouse')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('asset_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('asset_category_id')->constrained()->restrictOnDelete();
            $table->string('code', 30)->unique();
            $table->string('name');
            $table->string('brand')->nullable();
            $table->string('model')->nullable();
            $table->string('unit', 20)->default('unit');
            $table->text('specification')->nullable();
            $table->unsignedInteger('min_stock')->default(0);
            $table->decimal('default_cost', 15, 2)->nullable();
            $table->boolean('is_requestable')->default(true);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('assets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('asset_item_id')->constrained()->restrictOnDelete();
            $table->foreignId('asset_branch_id')->constrained()->restrictOnDelete();
            $table->string('asset_tag', 40)->unique();
            $table->string('serial_number', 80)->nullable();
            $table->string('status', 20)->default('available');
            $table->string('condition', 20)->default('good');
            $table->date('acquired_on');
            $table->decimal('acquisition_cost', 15, 2)->default(0);
            $table->decimal('residual_value', 15, 2)->default(0);
            $table->string('depreciation_method', 20)->default('straight_line');
            $table->unsignedSmallInteger('useful_life_months')->default(48);
            $table->decimal('accumulated_depreciation', 15, 2)->default(0);
            $table->date('depreciated_until')->nullable();
            $table->foreignId('assigned_employee_id')->nullable()->constrained('employees')->nullOnDelete();
            $table->date('assigned_at')->nullable();
            $table->foreignId('destination_branch_id')->nullable()->constrained('asset_branches')->nullOnDelete();
            $table->string('supplier')->nullable();
            $table->string('purchase_reference', 80)->nullable();
            $table->date('warranty_until')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->index(['asset_branch_id', 'status']);
            $table->index('status');
        });

        Schema::create('asset_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->string('request_number', 40)->unique();
            $table->foreignId('asset_item_id')->constrained()->restrictOnDelete();
            $table->string('item_name')->nullable();
            $table->unsignedSmallInteger('quantity')->default(1);
            $table->date('needed_by')->nullable();
            $table->text('reason');
            $table->string('status', 30)->default('pending');
            $table->foreignId('submitted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('fulfilled_at')->nullable();
            $table->foreignId('fulfilled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['employee_id', 'status']);
        });

        Schema::create('asset_transactions', function (Blueprint $table) {
            $table->id();
            $table->string('number', 30)->unique();
            $table->string('type', 20);
            $table->string('reason', 30)->nullable();
            $table->date('transacted_on');
            $table->foreignId('asset_branch_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('destination_branch_id')->nullable()->constrained('asset_branches')->nullOnDelete();
            $table->foreignId('employee_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('asset_request_id')->nullable()->constrained()->nullOnDelete();
            $table->string('counterparty')->nullable();
            $table->string('reference', 80)->nullable();
            $table->decimal('total_value', 15, 2)->default(0);
            $table->string('period_code', 7)->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['type', 'transacted_on']);
        });

        Schema::create('asset_transaction_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('asset_transaction_id')->constrained()->cascadeOnDelete();
            $table->foreignId('asset_id')->constrained()->cascadeOnDelete();
            $table->string('status_before', 20)->nullable();
            $table->string('status_after', 20)->nullable();
            $table->foreignId('branch_before_id')->nullable()->constrained('asset_branches')->nullOnDelete();
            $table->foreignId('branch_after_id')->nullable()->constrained('asset_branches')->nullOnDelete();
            $table->string('condition_before', 20)->nullable();
            $table->string('condition_after', 20)->nullable();
            $table->foreignId('employee_before_id')->nullable()->constrained('employees')->nullOnDelete();
            $table->foreignId('employee_after_id')->nullable()->constrained('employees')->nullOnDelete();
            $table->decimal('value_before', 15, 2)->nullable();
            $table->decimal('value_after', 15, 2)->nullable();
            $table->decimal('amount', 15, 2)->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['asset_transaction_lines', 'asset_transactions', 'asset_requests', 'assets', 'asset_items', 'asset_branches', 'asset_categories'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
