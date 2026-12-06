<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Three ways to approve: by the employee's own manager, in one to three layers, or automatically.
 * An actor is "manager", "manager_2", "role:<name>" or "user:<id>".
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('approval_workflows', function (Blueprint $table) {
            $table->renameColumn('direct_approver_id', 'fallback_approver_id');
        });
        Schema::table('approval_workflows', function (Blueprint $table) {
            $table->decimal('auto_limit', 15, 2)->nullable();
            $table->unsignedTinyInteger('auto_notice_days')->nullable();
        });
        Schema::table('approval_workflow_steps', fn (Blueprint $table) => $table->string('actor', 80)->nullable());
        Schema::table('approval_actions', fn (Blueprint $table) => $table->unsignedBigInteger('approver_id')->nullable()->change());
        Schema::create('approval_request_steps', function (Blueprint $table) {
            $table->id();
            $table->foreignId('approval_request_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('step_order');
            $table->string('actor', 80);
            $table->timestamps();
            $table->unique(['approval_request_id', 'step_order']);
        });
        Schema::table('permit_types', function (Blueprint $table) {
            $table->unsignedSmallInteger('max_paid_days')->nullable()->after('is_paid');
            $table->string('paid_period', 10)->default('request')->after('max_paid_days');
        });

        $this->keepCurrentFlows();

        Schema::table('approval_workflow_steps', function (Blueprint $table) {
            $table->dropConstrainedForeignId('approver_id');
            $table->dropColumn(['approver_role', 'label']);
        });
    }

    /** One named person used to be "direct". That is now a single layer, so nobody's approvals move. */
    private function keepCurrentFlows(): void
    {
        foreach (DB::table('approval_workflow_steps')->get() as $step) {
            DB::table('approval_workflow_steps')->where('id', $step->id)->update(['actor' => $step->approver_id ? "user:{$step->approver_id}" : "role:{$step->approver_role}"]);
        }
        foreach (DB::table('approval_workflows')->where('approval_mode', 'direct')->whereNotNull('fallback_approver_id')->get() as $workflow) {
            DB::table('approval_workflow_steps')->insert([
                'approval_workflow_id' => $workflow->id, 'step_order' => 1, 'actor' => "user:{$workflow->fallback_approver_id}",
                'created_at' => $workflow->created_at, 'updated_at' => $workflow->updated_at,
            ]);
            DB::table('approval_workflows')->where('id', $workflow->id)->update(['approval_mode' => 'sequential']);
        }
        $steps = DB::table('approval_workflow_steps')->orderBy('step_order')->get()->groupBy('approval_workflow_id');
        foreach (DB::table('approval_requests')->whereNotNull('approval_workflow_id')->get() as $request) {
            foreach ($steps[$request->approval_workflow_id] ?? [] as $step) {
                DB::table('approval_request_steps')->insert([
                    'approval_request_id' => $request->id, 'step_order' => $step->step_order, 'actor' => $step->actor,
                    'created_at' => $request->created_at, 'updated_at' => $request->updated_at,
                ]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('permit_types', fn (Blueprint $table) => $table->dropColumn(['max_paid_days', 'paid_period']));
        Schema::dropIfExists('approval_request_steps');
        Schema::table('approval_workflow_steps', function (Blueprint $table) {
            $table->foreignId('approver_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('approver_role')->nullable();
            $table->string('label', 80)->nullable();
            $table->dropColumn('actor');
        });
        Schema::table('approval_workflows', fn (Blueprint $table) => $table->dropColumn(['auto_limit', 'auto_notice_days']));
        Schema::table('approval_workflows', fn (Blueprint $table) => $table->renameColumn('fallback_approver_id', 'direct_approver_id'));
    }
};
