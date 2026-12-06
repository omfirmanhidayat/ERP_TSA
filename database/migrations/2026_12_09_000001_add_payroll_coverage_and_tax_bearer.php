<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * BPJS and PPh 21 can be limited to employees who passed probation, and PPh 21 can be borne by the company
 * in full or in half. The company's share of the tax is kept apart from what is deducted from the employee.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('employees', function (Blueprint $table) {
            $table->date('probation_ends_on')->nullable()->after('join_date');
        });
        Schema::table('payroll_items', function (Blueprint $table) {
            $table->decimal('employer_income_tax', 14, 2)->default(0)->after('income_tax');
        });
    }

    public function down(): void
    {
        Schema::table('employees', function (Blueprint $table) {
            $table->dropColumn('probation_ends_on');
        });
        Schema::table('payroll_items', function (Blueprint $table) {
            $table->dropColumn('employer_income_tax');
        });
    }
};
