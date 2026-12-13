<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Monthly closing for IKR, Maintenance, and Dismantle contracts: active customer snapshots from the ISP for flat
 * contracts, reconciliation of orders against the ISP's own data, and the invoices made from each reconciliation.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('project_customer_snapshots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->date('period');
            $table->unsignedInteger('active_count');
            $table->string('file_name')->nullable();
            $table->string('notes', 255)->nullable();
            $table->foreignId('imported_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['project_id', 'period']);
        });

        Schema::create('project_customer_rows', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_customer_snapshot_id')->constrained()->cascadeOnDelete();
            $table->string('service_id', 60);
            $table->string('customer', 120)->nullable();
            $table->string('area', 120)->nullable();
            $table->string('package', 60)->nullable();
            $table->unique(['project_customer_snapshot_id', 'service_id'], 'project_customer_row_unique');
        });

        Schema::create('project_recons', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->string('number', 40);
            $table->date('period_start');
            $table->date('period_end');
            $table->string('status', 10)->default('draft');
            $table->string('isp_file_name')->nullable();
            $table->unsignedInteger('active_count')->nullable();
            $table->decimal('sla_percent', 5, 2)->nullable();
            $table->date('agreed_on')->nullable();
            $table->string('client_signer', 120)->nullable();
            $table->string('notes', 500)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['project_id', 'number']);
        });

        Schema::create('project_recon_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_recon_id')->constrained()->cascadeOnDelete();
            $table->foreignId('project_field_order_id')->nullable()->constrained()->nullOnDelete();
            $table->string('reference', 60)->nullable();
            $table->string('isp_status', 20)->nullable();
            $table->string('result', 12);
            $table->unsignedBigInteger('amount')->default(0);
            $table->unsignedBigInteger('penalty')->default(0);
            $table->string('note', 255)->nullable();
            $table->index(['project_recon_id', 'result']);
        });

        Schema::create('project_invoices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('project_recon_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('project_payment_term_id')->nullable()->constrained()->nullOnDelete();
            $table->string('number', 60);
            $table->string('billing_model', 16);
            $table->date('period_start')->nullable();
            $table->date('period_end')->nullable();
            $table->date('issued_on');
            $table->date('due_on')->nullable();
            $table->unsignedInteger('quantity')->default(0);
            $table->unsignedBigInteger('gross');
            $table->unsignedBigInteger('penalty')->default(0);
            $table->unsignedBigInteger('net');
            $table->json('lines')->nullable();
            $table->json('documents')->nullable();
            $table->string('tax_invoice_number', 40)->nullable();
            $table->string('status', 10)->default('draft');
            $table->date('sent_on')->nullable();
            $table->date('paid_on')->nullable();
            $table->string('notes', 500)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['project_id', 'number']);
        });

        Schema::table('accounting_documents', function (Blueprint $table) {
            $table->foreignId('project_invoice_id')->nullable()->after('project_payment_term_id')->constrained('project_invoices')->nullOnDelete();
        });

        Schema::create('project_invoice_followups', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_invoice_id')->constrained()->cascadeOnDelete();
            $table->date('followed_on');
            $table->string('note', 500);
            $table->date('next_on')->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('created_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('project_invoice_followups');
        Schema::table('accounting_documents', fn (Blueprint $table) => $table->dropConstrainedForeignId('project_invoice_id'));
        Schema::dropIfExists('project_invoices');
        Schema::dropIfExists('project_recon_lines');
        Schema::dropIfExists('project_recons');
        Schema::dropIfExists('project_customer_rows');
        Schema::dropIfExists('project_customer_snapshots');
    }
};
