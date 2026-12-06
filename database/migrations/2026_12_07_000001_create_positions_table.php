<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Positions (jabatan) with their rank and usual superior. An employee now picks a position;
 * job_title keeps the position's name so exports, payslips and the app read it as before.
 */
return new class extends Migration
{
    /** code, name, rank (1 is the top), position it reports to */
    private const DEFAULTS = [
        ['CEO', 'CEO', 1, null],
        ['CFO', 'CFO', 2, 'CEO'],
        ['CTO', 'CTO', 2, 'CEO'],
        ['COO', 'COO', 2, 'CEO'],
        ['PM-FTTH', 'Project Manager FTTH', 3, 'COO'],
        ['PM-NRO', 'Project Manager NRO', 3, 'COO'],
        ['PM-XL', 'Project Manager XL', 3, 'COO'],
        ['ADM-NRO', 'Admin NRO', 5, 'PM-NRO'],
        ['ADM-FTTH', 'Admin FTTH', 5, 'PM-FTTH'],
        ['ADM-XL', 'Admin XL', 5, 'PM-XL'],
        ['HRGA', 'HR & GA', 5, 'CFO'],
        ['ADM-WH', 'Admin Warehouse', 5, 'COO'],
        ['TEK-FTTH', 'Teknisi FTTH', 6, 'PM-FTTH'],
        ['TEK-XL', 'Teknisi XL', 6, 'PM-XL'],
        ['OB', 'Office Boy', 7, 'HRGA'],
    ];

    public function up(): void
    {
        Schema::create('positions', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30)->unique();
            $table->string('name')->unique();
            $table->unsignedTinyInteger('rank');
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->foreignId('parent_id')->nullable()->constrained('positions')->nullOnDelete();
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->index(['rank', 'sort_order']);
        });

        Schema::table('employees', function (Blueprint $table) {
            $table->foreignId('position_id')->nullable()->after('manager_id')->constrained()->nullOnDelete();
        });

        $this->addDefaults();
        $this->linkEmployees();
    }

    public function down(): void
    {
        Schema::table('employees', fn (Blueprint $table) => $table->dropConstrainedForeignId('position_id'));
        Schema::dropIfExists('positions');
    }

    private function addDefaults(): void
    {
        $ids = [];
        foreach (self::DEFAULTS as $order => [$code, $name, $rank, $parent]) {
            $ids[$code] = DB::table('positions')->insertGetId([
                'code' => $code, 'name' => $name, 'rank' => $rank, 'sort_order' => $order + 1,
                'parent_id' => $parent ? $ids[$parent] : null, 'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    /** Employees whose job title is already exactly one of the positions get that position. */
    private function linkEmployees(): void
    {
        foreach (DB::table('positions')->get(['id', 'name']) as $position) {
            DB::table('employees')->whereNull('position_id')->whereRaw('LOWER(TRIM(job_title)) = ?', [mb_strtolower($position->name)])
                ->update(['position_id' => $position->id, 'job_title' => $position->name]);
        }
    }
};
