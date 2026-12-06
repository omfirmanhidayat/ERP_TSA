<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('organizational_units', function (Blueprint $table) {
            $table->id();
            $table->foreignId('parent_id')->nullable()->constrained('organizational_units')->nullOnDelete();
            $table->string('code', 30)->unique();
            $table->string('name');
            $table->string('unit_type', 40)->default('department');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('work_sites', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30)->unique();
            $table->string('name');
            $table->string('address')->nullable();
            $table->decimal('latitude', 10, 7);
            $table->decimal('longitude', 10, 7);
            $table->unsignedInteger('geofence_radius_meters')->default(150);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('employees', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->unique()->constrained()->nullOnDelete();
            $table->foreignId('organizational_unit_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('manager_id')->nullable()->constrained('employees')->nullOnDelete();
            $table->string('employee_number', 40)->unique();
            $table->string('full_name');
            $table->string('preferred_name')->nullable();
            $table->string('email')->nullable()->index();
            $table->string('phone', 30)->nullable();
            $table->string('identity_number', 40)->nullable()->unique();
            $table->date('birth_date')->nullable();
            $table->string('gender', 20)->nullable();
            $table->string('marital_tax_status', 10)->nullable();
            $table->string('tax_number', 40)->nullable();
            $table->string('bpjs_health_number', 40)->nullable();
            $table->string('bpjs_employment_number', 40)->nullable();
            $table->string('employment_type', 40)->default('permanent');
            $table->date('join_date');
            $table->date('end_date')->nullable();
            $table->string('job_title')->nullable();
            $table->string('employment_status', 30)->default('active');
            $table->string('bank_name')->nullable();
            $table->string('bank_account_number', 60)->nullable();
            $table->string('bank_account_name')->nullable();
            $table->text('address')->nullable();
            $table->string('photo_path')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('employee_work_sites', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->foreignId('work_site_id')->constrained()->cascadeOnDelete();
            $table->date('effective_from');
            $table->date('effective_until')->nullable();
            $table->timestamps();
            $table->unique(['employee_id', 'work_site_id', 'effective_from'], 'employee_work_site_effective_unique');
        });

        Schema::create('attendance_records', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->foreignId('work_site_id')->nullable()->constrained()->nullOnDelete();
            $table->date('work_date');
            $table->dateTime('check_in_at')->nullable();
            $table->decimal('check_in_latitude', 10, 7)->nullable();
            $table->decimal('check_in_longitude', 10, 7)->nullable();
            $table->unsignedInteger('check_in_accuracy_meters')->nullable();
            $table->string('check_in_photo_path')->nullable();
            $table->dateTime('check_out_at')->nullable();
            $table->decimal('check_out_latitude', 10, 7)->nullable();
            $table->decimal('check_out_longitude', 10, 7)->nullable();
            $table->unsignedInteger('check_out_accuracy_meters')->nullable();
            $table->string('check_out_photo_path')->nullable();
            $table->string('status', 30)->default('present');
            $table->string('source', 20)->default('mobile');
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->unique(['employee_id', 'work_date']);
            $table->index(['work_date', 'status']);
        });

        Schema::create('overtime_records', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->date('work_date');
            $table->decimal('hours', 5, 2);
            $table->string('day_type', 20)->default('weekday');
            $table->text('reason');
            $table->string('status', 20)->default('pending');
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('approved_at')->nullable();
            $table->timestamps();
            $table->index(['employee_id', 'work_date', 'status']);
        });

        Schema::create('leave_types', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30)->unique();
            $table->string('name');
            $table->decimal('annual_quota_days', 5, 2)->nullable();
            $table->boolean('requires_attachment')->default(false);
            $table->boolean('is_paid')->default(true);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('leave_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->foreignId('leave_type_id')->constrained()->restrictOnDelete();
            $table->date('start_date');
            $table->date('end_date');
            $table->decimal('requested_days', 5, 2);
            $table->text('reason');
            $table->string('attachment_path')->nullable();
            $table->string('status', 30)->default('pending');
            $table->foreignId('submitted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['employee_id', 'status']);
        });

        Schema::create('permit_types', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30)->unique();
            $table->string('name');
            $table->boolean('requires_attachment')->default(false);
            $table->boolean('is_paid')->default(true);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('permit_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->foreignId('permit_type_id')->constrained()->restrictOnDelete();
            $table->dateTime('starts_at');
            $table->dateTime('ends_at')->nullable();
            $table->text('reason');
            $table->string('attachment_path')->nullable();
            $table->string('status', 30)->default('pending');
            $table->foreignId('submitted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['employee_id', 'status']);
        });

        Schema::create('cash_advance_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->string('request_number', 40)->unique();
            $table->decimal('amount', 14, 2);
            $table->unsignedSmallInteger('repayment_installments')->default(1);
            $table->string('repayment_method', 30)->default('payroll_deduction');
            $table->text('reason');
            $table->string('status', 30)->default('pending');
            $table->date('disbursed_at')->nullable();
            $table->foreignId('submitted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['employee_id', 'status']);
        });

        Schema::create('cash_advance_repayments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cash_advance_request_id')->constrained()->cascadeOnDelete();
            $table->foreignId('payroll_period_id')->nullable();
            $table->decimal('amount', 14, 2);
            $table->date('deducted_at')->nullable();
            $table->string('status', 20)->default('planned');
            $table->timestamps();
        });

        Schema::create('approval_workflows', function (Blueprint $table) {
            $table->id();
            $table->string('request_type', 40)->unique();
            $table->string('name');
            $table->string('approval_mode', 20)->default('direct');
            $table->foreignId('direct_approver_id')->nullable()->constrained('users')->nullOnDelete();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('approval_workflow_steps', function (Blueprint $table) {
            $table->id();
            $table->foreignId('approval_workflow_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('step_order');
            $table->foreignId('approver_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('approver_role')->nullable();
            $table->string('label', 80)->nullable();
            $table->timestamps();
            $table->unique(['approval_workflow_id', 'step_order']);
        });

        Schema::create('approval_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('approval_workflow_id')->nullable()->constrained()->nullOnDelete();
            $table->string('request_type', 40);
            $table->unsignedBigInteger('request_id');
            $table->foreignId('submitted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedTinyInteger('current_step')->default(1);
            $table->string('status', 20)->default('pending');
            $table->dateTime('completed_at')->nullable();
            $table->timestamps();
            $table->unique(['request_type', 'request_id']);
            $table->index(['status', 'current_step']);
        });

        Schema::create('approval_actions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('approval_request_id')->constrained()->cascadeOnDelete();
            $table->foreignId('approver_id')->constrained('users')->cascadeOnDelete();
            $table->unsignedTinyInteger('step_order');
            $table->string('action', 20);
            $table->text('comments')->nullable();
            $table->dateTime('acted_at');
            $table->timestamps();
            $table->unique(['approval_request_id', 'step_order']);
        });

        Schema::create('payroll_components', function (Blueprint $table) {
            $table->id();
            $table->string('code', 40)->unique();
            $table->string('name');
            $table->string('component_type', 20);
            $table->string('calculation_type', 20)->default('fixed');
            $table->decimal('default_amount', 14, 2)->nullable();
            $table->decimal('default_rate', 8, 4)->nullable();
            $table->boolean('taxable')->default(false);
            $table->boolean('bpjs_basis')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('employee_payroll_components', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->foreignId('payroll_component_id')->constrained()->restrictOnDelete();
            $table->decimal('amount', 14, 2)->nullable();
            $table->decimal('rate', 8, 4)->nullable();
            $table->date('effective_from');
            $table->date('effective_until')->nullable();
            $table->timestamps();
            $table->index(['employee_id', 'effective_from']);
        });

        Schema::create('payroll_periods', function (Blueprint $table) {
            $table->id();
            $table->string('period_code', 20)->unique();
            $table->date('starts_on');
            $table->date('ends_on');
            $table->date('payment_date')->nullable();
            $table->string('status', 20)->default('draft');
            $table->foreignId('processed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('processed_at')->nullable();
            $table->timestamps();
        });

        Schema::table('cash_advance_repayments', function (Blueprint $table) {
            $table->foreign('payroll_period_id')->references('id')->on('payroll_periods')->nullOnDelete();
        });

        Schema::create('payroll_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payroll_period_id')->constrained()->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained()->restrictOnDelete();
            $table->decimal('gross_amount', 14, 2)->default(0);
            $table->decimal('employee_deductions', 14, 2)->default(0);
            $table->decimal('employer_contributions', 14, 2)->default(0);
            $table->decimal('income_tax', 14, 2)->default(0);
            $table->decimal('net_amount', 14, 2)->default(0);
            $table->json('calculation_snapshot')->nullable();
            $table->string('status', 20)->default('draft');
            $table->timestamps();
            $table->unique(['payroll_period_id', 'employee_id']);
        });

        Schema::create('payroll_item_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payroll_item_id')->constrained()->cascadeOnDelete();
            $table->foreignId('payroll_component_id')->nullable()->constrained()->nullOnDelete();
            $table->string('code', 40);
            $table->string('label');
            $table->string('component_type', 20);
            $table->decimal('amount', 14, 2);
            $table->json('calculation_detail')->nullable();
            $table->timestamps();
        });

        Schema::create('payroll_rules', function (Blueprint $table) {
            $table->id();
            $table->string('code', 50)->unique();
            $table->string('name');
            $table->string('rule_type', 30);
            $table->json('parameters');
            $table->date('effective_from');
            $table->date('effective_until')->nullable();
            $table->string('source_reference')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->index(['rule_type', 'effective_from', 'is_active']);
        });

        Schema::create('employee_api_tokens', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name', 80);
            $table->string('token_hash', 64)->unique();
            $table->dateTime('last_used_at')->nullable();
            $table->dateTime('expires_at')->nullable();
            $table->timestamps();
            $table->index('expires_at');
        });
    }

    public function down(): void
    {
        foreach ([
            'employee_api_tokens', 'payroll_rules', 'payroll_item_lines', 'payroll_items',
            'cash_advance_repayments', 'payroll_periods',
            'employee_payroll_components', 'payroll_components', 'approval_actions',
            'approval_requests', 'approval_workflow_steps', 'approval_workflows',
            'cash_advance_requests', 'permit_requests', 'permit_types',
            'leave_requests', 'leave_types', 'overtime_records', 'attendance_records', 'employee_work_sites',
            'employees', 'work_sites', 'organizational_units',
        ] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
