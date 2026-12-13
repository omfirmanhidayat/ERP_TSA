<?php

use App\Services\ProjectComponents;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Work components per project type: the pieces of work, grouped by phase, that a project of the type is broken
 * down into. Existing types get their workflow's standard components (and schedule, when theirs is empty), and
 * work items whose name matches a component are linked to it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('project_type_components', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_type_id')->constrained()->cascadeOnDelete();
            $table->string('group', 60);
            $table->string('name', 160);
            $table->string('unit', 24);
            $table->unsignedBigInteger('production_target_milli')->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
            $table->unique(['project_type_id', 'name']);
        });

        Schema::table('project_work_items', function (Blueprint $table) {
            $table->foreignId('project_type_component_id')->nullable()->after('project_area_id')->constrained()->nullOnDelete();
        });

        $components = app(ProjectComponents::class);
        foreach (DB::table('project_types')->orderBy('id')->get(['id', 'category']) as $type) {
            $components->addDefaults($type->id, $type->category);
            $components->addDefaultSchedule($type->id, $type->category);
            $byName = DB::table('project_type_components')->where('project_type_id', $type->id)->pluck('id', 'name')
                ->mapWithKeys(fn (int $id, string $name) => [mb_strtolower($name) => $id]);
            DB::table('project_work_items as w')->join('projects as p', 'p.id', '=', 'w.project_id')->where('p.project_type_id', $type->id)
                ->get(['w.id', 'w.name'])->each(function (object $item) use ($byName) {
                    if ($id = $byName->get(mb_strtolower($item->name))) {
                        DB::table('project_work_items')->where('id', $item->id)->update(['project_type_component_id' => $id]);
                    }
                });
        }
    }

    public function down(): void
    {
        Schema::table('project_work_items', function (Blueprint $table) {
            $table->dropConstrainedForeignId('project_type_component_id');
        });
        Schema::dropIfExists('project_type_components');
    }
};
