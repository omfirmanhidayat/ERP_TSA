<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Project types now pick a workflow (NRO, IKR, Maintenance, Dismantle), and Work Orders carry what IKR orders
 * and maintenance tickets need: customer, service id, priority, report time, SLA deadline, and cause.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('project_types')->where(fn ($types) => $types->whereNull('category')->orWhereIn('category', ['deployment', 'other']))
            ->orderBy('id')->get(['id', 'code', 'name', 'category'])->each(function (object $type) {
                $text = $type->code.' '.$type->name;
                $workflow = match (true) {
                    preg_match('/\b(IKR|PSB)\b|pasang baru|instalasi pelanggan/i', $text) === 1 => 'ikr',
                    preg_match('/\b(MS|MT)\b|maint|troubleshoot|gangguan|pemeliharaan/i', $text) === 1 => 'maintenance',
                    preg_match('/dismantl|bongkar/i', $text) === 1 => 'dismantle',
                    default => 'nro',
                };
                DB::table('project_types')->where('id', $type->id)->update(['category' => $workflow]);
            });

        Schema::table('project_field_orders', function (Blueprint $table) {
            $table->string('customer', 120)->nullable()->after('title');
            $table->string('service_id', 60)->nullable()->after('customer');
            $table->string('priority', 10)->nullable()->after('type');
            $table->dateTime('reported_at')->nullable()->after('scheduled_on');
            $table->dateTime('due_at')->nullable()->after('reported_at');
            $table->dateTime('completed_at')->nullable()->after('completed_on');
            $table->string('cause', 255)->nullable()->after('notes');
            $table->index(['project_id', 'due_at']);
        });
    }

    public function down(): void
    {
        Schema::table('project_field_orders', function (Blueprint $table) {
            $table->dropIndex(['project_id', 'due_at']);
            $table->dropColumn(['customer', 'service_id', 'priority', 'reported_at', 'due_at', 'completed_at', 'cause']);
        });
        DB::table('project_types')->whereIn('category', ['nro', 'ikr'])->update(['category' => 'deployment']);
    }
};
