<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Cash advances are capped by what the employee has earned so far this month (or by the basic
 * salary), carry an administration fee taken off at once, and are signed by the employee.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cash_advance_settings', function (Blueprint $table) {
            $table->id();
            $table->string('limit_basis', 20)->default('prorated');
            $table->decimal('limit_percent', 5, 2)->default(100);
            $table->decimal('admin_fee_percent', 5, 2)->default(10);
            $table->decimal('minimum_amount', 14, 2)->default(100000);
            $table->boolean('allow_installments')->default(false);
            $table->unsignedTinyInteger('max_installments')->default(1);
            $table->text('terms');
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::table('cash_advance_requests', function (Blueprint $table) {
            $table->decimal('admin_fee_percent', 5, 2)->default(0)->after('amount');
            $table->decimal('admin_fee', 14, 2)->default(0)->after('admin_fee_percent');
            $table->decimal('disbursed_amount', 14, 2)->default(0)->after('admin_fee');
            $table->string('limit_basis', 20)->nullable()->after('repayment_method');
            $table->decimal('limit_amount', 14, 2)->nullable()->after('limit_basis');
            $table->text('terms_snapshot')->nullable()->after('reason');
            $table->timestamp('terms_accepted_at')->nullable()->after('terms_snapshot');
            $table->string('signature_path')->nullable()->after('terms_accepted_at');
        });
    }

    public function down(): void
    {
        Schema::table('cash_advance_requests', function (Blueprint $table) {
            $table->dropColumn(['admin_fee_percent', 'admin_fee', 'disbursed_amount', 'limit_basis', 'limit_amount', 'terms_snapshot', 'terms_accepted_at', 'signature_path']);
        });
        Schema::dropIfExists('cash_advance_settings');
    }
};
