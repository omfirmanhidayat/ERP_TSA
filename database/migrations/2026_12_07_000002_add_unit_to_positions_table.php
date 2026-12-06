<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Each position belongs to a unit, so choosing a position on the employee form fills in the unit. Existing positions
 * take the unit most of their holders are in.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('positions', function (Blueprint $table) {
            $table->foreignId('organizational_unit_id')->nullable()->after('parent_id')->constrained('organizational_units')->nullOnDelete();
        });

        $counts = DB::table('employees')->whereNotNull('position_id')->whereNotNull('organizational_unit_id')->whereNull('deleted_at')
            ->select('position_id', 'organizational_unit_id', DB::raw('count(*) as holders'))->groupBy('position_id', 'organizational_unit_id')->get();
        foreach ($counts->groupBy('position_id') as $positionId => $rows) {
            DB::table('positions')->where('id', $positionId)->update(['organizational_unit_id' => $rows->sortByDesc('holders')->first()->organizational_unit_id]);
        }
    }

    public function down(): void
    {
        Schema::table('positions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('organizational_unit_id');
        });
    }
};
