<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payroll_periods', function (Blueprint $table) {
            $table->foreignId('approved_by')->nullable()->after('processed_at')->constrained('users')->nullOnDelete();
            $table->dateTime('approved_at')->nullable()->after('approved_by');
            $table->foreignId('paid_by')->nullable()->after('approved_at')->constrained('users')->nullOnDelete();
            $table->dateTime('paid_at')->nullable()->after('paid_by');
        });

        Schema::table('payroll_items', function (Blueprint $table) {
            $table->decimal('taxable_gross', 14, 2)->default(0)->after('gross_amount');
            $table->decimal('pension_contribution', 14, 2)->default(0)->after('taxable_gross');
        });

        Schema::create('tax_opening_balances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('year');
            $table->unsignedTinyInteger('through_month');
            $table->decimal('taxable_gross', 14, 2);
            $table->decimal('pension_contribution', 14, 2)->default(0);
            $table->decimal('tax_withheld', 14, 2)->default(0);
            $table->timestamps();
            $table->unique(['employee_id', 'year']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tax_opening_balances');
        Schema::table('payroll_items', fn (Blueprint $table) => $table->dropColumn(['taxable_gross', 'pension_contribution']));
        Schema::table('payroll_periods', function (Blueprint $table) {
            $table->dropConstrainedForeignId('approved_by');
            $table->dropConstrainedForeignId('paid_by');
            $table->dropColumn(['approved_at', 'paid_at']);
        });
    }
};
