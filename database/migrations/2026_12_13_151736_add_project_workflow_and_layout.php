<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A project picks its own workflow (no longer only through its type) and the stages, tabs, and sections it
     * hides; an SPK row can also be a PO.
     */
    public function up(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            $table->string('workflow', 16)->nullable()->after('project_type_id');
            $table->json('hidden_parts')->nullable()->after('workflow');
        });
        Schema::table('project_work_orders', function (Blueprint $table) {
            $table->string('kind', 4)->default('spk')->after('project_id');
        });

        $categories = DB::table('project_types')->whereIn('category', ['nro', 'ikr', 'maintenance', 'dismantle'])->pluck('category', 'id');
        foreach ($categories as $typeId => $category) {
            DB::table('projects')->where('project_type_id', $typeId)->whereNull('workflow')->update(['workflow' => $category]);
        }
    }

    public function down(): void
    {
        Schema::table('project_work_orders', function (Blueprint $table) {
            $table->dropColumn('kind');
        });
        Schema::table('projects', function (Blueprint $table) {
            $table->dropColumn(['workflow', 'hidden_parts']);
        });
    }
};
