<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('project_clients', function (Blueprint $table) {
            $table->string('code', 30)->nullable()->after('id');
        });

        $used = [];
        DB::table('project_clients')->orderBy('id')->get(['id', 'name', 'code'])->each(function (object $client) use (&$used) {
            $raw = trim((string) ($client->code ?? ''));
            $base = $raw !== ''
                ? Str::upper(preg_replace('/[^A-Za-z0-9_-]+/', '-', $raw) ?: '')
                : Str::upper(Str::slug((string) $client->name, '-'));
            $base = trim($base, '-');
            if ($base === '') {
                $base = sprintf('CLT-%03d', $client->id);
            }
            $base = mb_substr($base, 0, 24);
            $candidate = $base;
            $suffix = 2;
            while (isset($used[$candidate])) {
                $candidate = mb_substr($base, 0, 24).'-'.$suffix;
                $suffix++;
            }
            $used[$candidate] = true;

            DB::table('project_clients')->where('id', $client->id)->update(['code' => $candidate]);
        });

        Schema::table('project_clients', function (Blueprint $table) {
            $table->string('code', 30)->nullable(false)->change();
            $table->unique('code');
        });

        Schema::table('projects', function (Blueprint $table) {
            $table->string('location', 500)->nullable()->change();
        });

        Schema::create('project_work_site', function (Blueprint $table) {
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('work_site_id')->constrained()->cascadeOnDelete();
            $table->primary(['project_id', 'work_site_id']);
        });

        $rows = DB::table('projects')->whereNotNull('work_site_id')->get(['id', 'work_site_id'])
            ->map(fn (object $project) => [
                'project_id' => $project->id,
                'work_site_id' => $project->work_site_id,
            ])->all();
        if ($rows !== []) {
            DB::table('project_work_site')->insertOrIgnore($rows);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('project_work_site');

        Schema::table('projects', function (Blueprint $table) {
            $table->string('location', 150)->nullable()->change();
        });

        Schema::table('project_clients', function (Blueprint $table) {
            $table->dropUnique(['code']);
            $table->dropColumn('code');
        });
    }
};
