<?php

use Carbon\CarbonImmutable;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // In the original seed, fulfilling the demo PPE request immediately followed this transfer.
        $last = DB::table('asset_transactions as t')
            ->join('asset_transaction_lines as l', 'l.asset_transaction_id', '=', 't.id')
            ->join('assets as a', 'a.id', '=', 'l.asset_id')
            ->where('t.is_demo', true)->where('t.type', 'out')->where('t.reason', 'transfer')
            ->where('t.reference', 'SJ/GDG-BB')->where('a.is_demo', true)->where('a.serial_number', 'ALU42613014')
            ->first(['t.id', 't.created_at', 't.created_by', 't.transacted_on']);
        if (! $last?->created_at) {
            return;
        }

        // Importing actual staff can remove the request and employee foreign keys, leaving this document behind.
        $id = $last->id + 1;
        $lines = DB::table('asset_transaction_lines')->where('asset_transaction_id', $id);
        if ((clone $lines)->count() !== 1 || ! (clone $lines)->where('status_before', 'available')->where('status_after', 'assigned')
            ->whereIn('asset_id', DB::table('assets')->where('is_demo', true)->where('serial_number', 'PRK35501162')->select('id'))->exists()) {
            return;
        }

        DB::table('asset_transactions')->where('id', $id)->where('type', 'assignment')->where('reason', 'assign')
            ->whereNull('asset_request_id')->whereNull('employee_id')->whereNull('reference')
            ->where('created_at', $last->created_at)->where('created_by', $last->created_by)
            ->where('transacted_on', CarbonImmutable::parse($last->transacted_on)->subDays(5)->toDateString())
            ->update(['is_demo' => true]);
    }

    public function down(): void
    {
        // The preceding migration owns and removes the demo flags.
    }
};
