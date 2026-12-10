<?php

use Database\Seeders\AssetDemoSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['assets', 'asset_requests', 'asset_transactions'] as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->boolean('is_demo')->default(false)->index());
        }

        $serials = AssetDemoSeeder::legacySerials();
        DB::table('assets as a')->join('asset_items as i', 'i.id', '=', 'a.asset_item_id')
            ->whereIn('a.serial_number', array_keys($serials))->get(['a.id', 'a.serial_number', 'i.code'])
            ->each(function (object $asset) use ($serials) {
                if (($serials[$asset->serial_number] ?? null) === $asset->code) {
                    DB::table('assets')->where('id', $asset->id)->update(['is_demo' => true]);
                }
            });

        DB::table('assets')->whereIn('asset_item_id', DB::table('asset_items')->where('code', 'PRDEMO-KIT')->select('id'))
            ->whereIn('purchase_reference', DB::table('projects')->where('is_demo', true)->select('code'))->update(['is_demo' => true]);

        foreach (AssetDemoSeeder::legacyRequestFingerprints() as [$employee, $item, $reason, $suffix]) {
            DB::table('asset_requests')->where('request_number', 'like', 'PMA-______-'.$suffix)->where('reason', $reason)
                ->whereIn('employee_id', DB::table('employees')->where('employee_number', $employee)->select('id'))
                ->whereIn('asset_item_id', DB::table('asset_items')->where('code', $item)->select('id'))->update(['is_demo' => true]);
        }

        // The original fixture ended its movement history with this transfer of the last OPM purchase.
        $lastPurchase = array_slice(array_keys($serials), -2, 1)[0];
        $lines = DB::table('asset_transaction_lines as l')->join('assets as a', 'a.id', '=', 'l.asset_id');
        $last = (clone $lines)->join('asset_transactions as t', 't.id', '=', 'l.asset_transaction_id')
            ->where('a.serial_number', $lastPurchase)->where('a.is_demo', true)
            ->where('t.type', 'out')->where('t.reason', 'transfer')->where('t.reference', 'SJ/GDG-BB')->min('t.id');
        $first = (clone $lines)->where('a.serial_number', array_key_first($serials))->where('a.is_demo', true)->min('l.asset_transaction_id');
        $fixture = DB::table('asset_transactions')
            ->whereIn('id', (clone $lines)->where('a.is_demo', true)->select('l.asset_transaction_id'))
            ->whereNotIn('id', (clone $lines)->where('a.is_demo', false)->select('l.asset_transaction_id'));
        if ($first && $last && $first <= $last) {
            (clone $fixture)->whereBetween('id', [$first, $last])->update(['is_demo' => true]);
        }
        (clone $fixture)->whereIn('asset_request_id', DB::table('asset_requests')->where('is_demo', true)->select('id'))
            ->where('type', 'assignment')->where('reason', 'assign')->update(['is_demo' => true]);
        (clone $fixture)->where('type', 'in')->where('reason', 'purchase')->where('counterparty', 'Vendor Peralatan Simulasi')
            ->whereIn('reference', DB::table('projects')->where('is_demo', true)->select('code'))->update(['is_demo' => true]);
    }

    public function down(): void
    {
        foreach (['assets', 'asset_requests', 'asset_transactions'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->dropIndex(['is_demo']);
                $table->dropColumn('is_demo');
            });
        }
    }
};
