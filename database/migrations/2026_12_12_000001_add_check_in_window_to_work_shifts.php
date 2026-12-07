<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * When check-in opens and closes around the shift start. Empty means no limit, so shifts made later keep working until
 * HR sets them; shifts that already exist get one hour before to four hours after the start.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('work_shifts', function (Blueprint $table) {
            $table->unsignedSmallInteger('check_in_opens_minutes')->nullable()->after('late_tolerance_minutes');
            $table->unsignedSmallInteger('check_in_closes_minutes')->nullable()->after('check_in_opens_minutes');
        });
        DB::table('work_shifts')->update(['check_in_opens_minutes' => 60, 'check_in_closes_minutes' => 240]);
    }

    public function down(): void
    {
        Schema::table('work_shifts', function (Blueprint $table) {
            $table->dropColumn(['check_in_opens_minutes', 'check_in_closes_minutes']);
        });
    }
};
