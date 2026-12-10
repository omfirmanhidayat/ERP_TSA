<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('project_clients', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120)->unique();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('project_types', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30)->unique();
            $table->string('name', 120);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::table('projects', function (Blueprint $table) {
            $table->foreignId('project_client_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('project_type_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('work_site_id')->nullable()->constrained()->nullOnDelete();
        });

        $now = now();
        $keys = ['IKR', 'MS', 'NRO'];
        DB::table('project_types')->insert(array_map(fn (string $code) => [
            'code' => $code, 'name' => $code, 'created_at' => $now, 'updated_at' => $now,
        ], $keys));

        $normalize = fn (string $value) => mb_strtolower(trim($value));
        $sites = DB::table('work_sites')->get(['id', 'code', 'name'])
            ->flatMap(fn (object $site) => [
                ['key' => $normalize($site->code), 'id' => $site->id],
                ['key' => $normalize($site->name), 'id' => $site->id],
            ])->groupBy('key')->map(fn ($matches) => $matches->pluck('id')->unique()->values());

        $clientIds = [];
        DB::table('projects')->select('id', 'client', 'location')->chunkById(200, function ($projects) use ($sites, $now, $normalize, &$clientIds) {
            foreach ($projects as $project) {
                $updates = [];
                $name = trim((string) $project->client);
                if ($name !== '') {
                    $key = $normalize($name);
                    $clientIds[$key] ??= DB::table('project_clients')->where('name', $name)->value('id')
                        ?? DB::table('project_clients')->insertGetId(['name' => $name, 'created_at' => $now, 'updated_at' => $now]);
                    $updates['project_client_id'] = $clientIds[$key];
                }

                $matches = $sites->get($normalize((string) $project->location));
                if ($matches?->count() === 1) {
                    $updates['work_site_id'] = $matches->first();
                }

                if ($updates) {
                    DB::table('projects')->where('id', $project->id)->update($updates);
                }
            }
        });
    }

    public function down(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            $table->dropConstrainedForeignId('project_client_id');
            $table->dropConstrainedForeignId('project_type_id');
            $table->dropConstrainedForeignId('work_site_id');
        });

        Schema::dropIfExists('project_types');
        Schema::dropIfExists('project_clients');
    }
};
