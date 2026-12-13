<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Operations for IKR, Maintenance, and Dismantle contracts: how the contract is billed, its rate card with SLA and
 * penalties, and the work order lifecycle from inbox to closing with evidence, materials, and retrieved devices.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            $table->string('billing_model', 16)->nullable()->after('contract_value');
            $table->unsignedTinyInteger('cutoff_day')->nullable()->after('billing_model');
            $table->unsignedBigInteger('flat_rate')->nullable()->after('cutoff_day');
            $table->unsignedSmallInteger('payment_days')->nullable()->after('flat_rate');
            $table->decimal('sla_target_percent', 5, 2)->nullable()->after('payment_days');
            $table->unsignedTinyInteger('reject_deduction')->nullable()->after('sla_target_percent');
        });

        Schema::table('project_teams', function (Blueprint $table) {
            $table->foreignId('project_area_id')->nullable()->after('project_id')->constrained()->nullOnDelete();
        });

        Schema::create('project_rates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->string('code', 30);
            $table->string('name', 120);
            $table->string('kind', 16);
            $table->unsignedBigInteger('price')->default(0);
            $table->unsignedBigInteger('failed_price')->nullable();
            $table->unsignedSmallInteger('response_hours')->nullable();
            $table->unsignedSmallInteger('resolution_hours')->nullable();
            $table->unsignedBigInteger('penalty_amount')->nullable();
            $table->unsignedBigInteger('device_penalty')->nullable();
            $table->json('required_photos')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['project_id', 'code']);
        });

        Schema::table('project_field_orders', function (Blueprint $table) {
            $table->foreignId('project_rate_id')->nullable()->after('type')->constrained()->nullOnDelete();
            $table->string('scope', 10)->nullable()->after('project_rate_id');
            $table->string('external_ref', 60)->nullable()->after('number');
            $table->foreignId('network_point_id')->nullable()->after('project_area_id')->constrained('project_network_points')->nullOnDelete();
            $table->foreignId('project_qc_template_id')->nullable()->after('network_point_id')->constrained()->nullOnDelete();
            $table->dateTime('validated_at')->nullable();
            $table->dateTime('dispatched_at')->nullable();
            $table->dateTime('responded_at')->nullable();
            $table->dateTime('submitted_at')->nullable();
            $table->string('hold_reason', 255)->nullable();
            $table->unsignedTinyInteger('reschedule_count')->default(0);
            $table->unsignedTinyInteger('reject_count')->default(0);
            $table->unsignedTinyInteger('reopen_count')->default(0);
            $table->string('odp_port', 10)->nullable();
            $table->string('ont_serial', 60)->nullable();
            $table->string('old_serial', 60)->nullable();
            $table->decimal('attenuation', 5, 2)->nullable();
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->json('checklist')->nullable();
            $table->string('qc_note', 500)->nullable();
            $table->index(['project_id', 'external_ref']);
            $table->index(['project_id', 'service_id']);
        });

        Schema::create('project_order_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_field_order_id')->constrained()->cascadeOnDelete();
            $table->string('action', 20);
            $table->string('status', 16)->nullable();
            $table->string('note', 500)->nullable();
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->string('photo_path')->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('created_at')->nullable();
            $table->index(['project_field_order_id', 'action']);
        });

        Schema::create('project_order_photos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_field_order_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 20);
            $table->string('path');
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->nullable();
        });

        Schema::create('project_order_materials', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_field_order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('inventory_item_id')->nullable()->constrained('inventory_items')->nullOnDelete();
            $table->string('name', 160);
            $table->string('unit', 24);
            $table->unsignedBigInteger('quantity_milli');
            $table->timestamp('created_at')->nullable();
        });

        Schema::create('project_device_handovers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->string('number', 60);
            $table->date('handed_on');
            $table->string('receiver', 120)->nullable();
            $table->string('notes', 500)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['project_id', 'number']);
        });

        Schema::create('project_order_devices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('project_field_order_id')->constrained()->cascadeOnDelete();
            $table->string('serial', 60);
            $table->string('device', 60)->default('ONT');
            $table->string('status', 12)->default('pending');
            $table->string('condition', 120)->nullable();
            $table->date('warehouse_on')->nullable();
            $table->date('sent_on')->nullable();
            $table->foreignId('project_device_handover_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
            $table->index(['project_id', 'status']);
        });

        Schema::create('project_salvages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('project_field_order_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('project_area_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name', 160);
            $table->string('unit', 24);
            $table->unsignedBigInteger('quantity_milli');
            $table->string('condition', 10);
            $table->string('destination', 10);
            $table->date('recovered_on');
            $table->string('notes', 255)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('project_stock_minimums', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('project_area_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('inventory_item_id')->constrained('inventory_items')->cascadeOnDelete();
            $table->unsignedBigInteger('minimum_milli');
            $table->timestamps();
            $table->unique(['project_id', 'project_area_id', 'inventory_item_id'], 'project_stock_minimum_unique');
        });

        DB::table('project_field_orders')->whereNotNull('due_at')->whereNull('responded_at')->whereNotNull('completed_at')
            ->update(['responded_at' => DB::raw('reported_at')]);
    }

    public function down(): void
    {
        Schema::dropIfExists('project_stock_minimums');
        Schema::dropIfExists('project_salvages');
        Schema::dropIfExists('project_order_devices');
        Schema::dropIfExists('project_device_handovers');
        Schema::dropIfExists('project_order_materials');
        Schema::dropIfExists('project_order_photos');
        Schema::dropIfExists('project_order_events');
        Schema::table('project_field_orders', function (Blueprint $table) {
            $table->dropIndex(['project_id', 'external_ref']);
            $table->dropIndex(['project_id', 'service_id']);
            $table->dropConstrainedForeignId('project_rate_id');
            $table->dropConstrainedForeignId('network_point_id');
            $table->dropConstrainedForeignId('project_qc_template_id');
            $table->dropColumn(['scope', 'external_ref', 'validated_at', 'dispatched_at', 'responded_at', 'submitted_at', 'hold_reason', 'reschedule_count',
                'reject_count', 'reopen_count', 'odp_port', 'ont_serial', 'old_serial', 'attenuation', 'latitude', 'longitude', 'checklist', 'qc_note']);
        });
        Schema::dropIfExists('project_rates');
        Schema::table('project_teams', fn (Blueprint $table) => $table->dropConstrainedForeignId('project_area_id'));
        Schema::table('projects', fn (Blueprint $table) => $table->dropColumn(['billing_model', 'cutoff_day', 'flat_rate', 'payment_days', 'sla_target_percent', 'reject_deduction']));
    }
};
