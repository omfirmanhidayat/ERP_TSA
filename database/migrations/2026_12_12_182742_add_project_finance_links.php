<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('project_subcontracts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->string('number', 60);
            $table->string('vendor', 150);
            $table->string('scope', 255);
            $table->date('signed_on');
            $table->unsignedBigInteger('value');
            $table->decimal('retention_percent', 5, 2)->default(0);
            $table->string('status', 10)->default('active');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['project_id', 'number']);
        });

        Schema::create('project_fund_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->string('number', 20);
            $table->string('category', 16);
            $table->string('purpose', 255);
            $table->unsignedBigInteger('amount');
            $table->date('requested_on');
            $table->date('needed_on')->nullable();
            $table->string('status', 10)->default('submitted');
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->string('decision_note', 255)->nullable();
            $table->foreignId('journal_id')->nullable()->constrained('accounting_journals')->nullOnDelete();
            $table->date('disbursed_on')->nullable();
            $table->timestamps();
            $table->unique(['project_id', 'number']);
            $table->index(['project_id', 'status']);
        });

        Schema::table('accounting_documents', function (Blueprint $table) {
            $table->foreignId('project_payment_term_id')->nullable()->after('project_id')->constrained('project_payment_terms')->nullOnDelete();
            $table->foreignId('project_subcontract_id')->nullable()->after('project_payment_term_id')->constrained('project_subcontracts')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('accounting_documents', function (Blueprint $table) {
            $table->dropConstrainedForeignId('project_subcontract_id');
            $table->dropConstrainedForeignId('project_payment_term_id');
        });
        Schema::dropIfExists('project_fund_requests');
        Schema::dropIfExists('project_subcontracts');
    }
};
