<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('accounting_accounts', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->unique();
            $table->string('name', 120);
            $table->string('type', 16);
            $table->boolean('is_cash')->default(false);
            $table->boolean('is_control')->default(false);
        });

        Schema::create('accounting_documents', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 10);
            $table->string('number', 50);
            $table->unique(['kind', 'number']);
            $table->string('party', 150);
            $table->string('reference', 100)->nullable();
            $table->string('description', 255);
            $table->date('date');
            $table->date('due_date')->index();
            $table->foreignId('account_id')->constrained('accounting_accounts')->restrictOnDelete();
            $table->foreignId('unit_id')->nullable()->constrained('organizational_units')->restrictOnDelete();
            $table->unsignedBigInteger('amount');
            $table->unsignedBigInteger('tax')->default(0);
            $table->unsignedBigInteger('paid')->default(0);
            $table->timestamp('posted_at')->nullable();
            $table->timestamps();
        });

        Schema::create('accounting_journals', function (Blueprint $table) {
            $table->id();
            $table->date('date')->index();
            $table->string('description', 255);
            $table->string('source', 20);
            $table->string('cash_flow', 16)->nullable();
            $table->foreignId('document_id')->nullable()->constrained('accounting_documents')->restrictOnDelete();
            $table->foreignId('posted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('accounting_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('journal_id')->constrained('accounting_journals')->restrictOnDelete();
            $table->foreignId('account_id')->constrained('accounting_accounts')->restrictOnDelete();
            $table->foreignId('unit_id')->nullable()->constrained('organizational_units')->restrictOnDelete();
            $table->unsignedBigInteger('debit')->default(0);
            $table->unsignedBigInteger('credit')->default(0);
            $table->date('cleared_on')->nullable();
            $table->string('statement_reference', 100)->nullable();
            $table->foreignId('reconciled_by')->nullable()->constrained('users')->nullOnDelete();
        });

        Schema::create('accounting_budgets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('account_id')->constrained('accounting_accounts')->restrictOnDelete();
            $table->foreignId('unit_id')->nullable()->constrained('organizational_units')->restrictOnDelete();
            $table->date('month')->index();
            $table->unsignedBigInteger('amount');
        });

        foreach ([
            ['1100', 'Kas', 'asset', true, false],
            ['1110', 'Bank', 'asset', true, false],
            ['1200', 'Piutang usaha', 'asset', false, true],
            ['1250', 'Pajak masukan', 'asset', false, true],
            ['1500', 'Aset tetap', 'asset', false, false],
            ['2100', 'Utang usaha', 'liability', false, true],
            ['2150', 'Pajak keluaran', 'liability', false, true],
            ['2200', 'Pinjaman', 'liability', false, false],
            ['3100', 'Modal', 'equity', false, false],
            ['4100', 'Pendapatan penjualan', 'revenue', false, false],
            ['5100', 'Beban pokok penjualan', 'expense', false, false],
            ['6100', 'Beban operasional', 'expense', false, false],
        ] as [$code, $name, $type, $cash, $control]) {
            DB::table('accounting_accounts')->insert(['code' => $code, 'name' => $name, 'type' => $type, 'is_cash' => $cash, 'is_control' => $control]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('accounting_budgets');
        Schema::dropIfExists('accounting_lines');
        Schema::dropIfExists('accounting_journals');
        Schema::dropIfExists('accounting_documents');
        Schema::dropIfExists('accounting_accounts');
    }
};
