<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('project_types', function (Blueprint $table) {
            $table->boolean('is_ftth')->default(false)->after('category');
        });

        Schema::table('project_areas', function (Blueprint $table) {
            $table->unsignedInteger('homepass_target')->nullable()->after('name');
            $table->unsignedInteger('homepassed')->default(0)->after('homepass_target');
            $table->date('rfs_on')->nullable()->after('homepassed');
        });

        Schema::create('project_network_points', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('project_area_id')->nullable()->constrained()->nullOnDelete();
            $table->string('type', 10);
            $table->string('code', 40);
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->unsignedSmallInteger('capacity')->nullable();
            $table->unsignedSmallInteger('used_ports')->default(0);
            $table->string('status', 10)->default('planned');
            $table->string('notes', 255)->nullable();
            $table->timestamps();
            $table->unique(['project_id', 'code']);
            $table->index(['project_id', 'type']);
        });

        Schema::table('inventory_movements', function (Blueprint $table) {
            $table->foreignId('project_area_id')->nullable()->after('project_id')->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('inventory_movements', function (Blueprint $table) {
            $table->dropConstrainedForeignId('project_area_id');
        });
        Schema::dropIfExists('project_network_points');
        Schema::table('project_areas', function (Blueprint $table) {
            $table->dropColumn(['homepass_target', 'homepassed', 'rfs_on']);
        });
        Schema::table('project_types', function (Blueprint $table) {
            $table->dropColumn('is_ftth');
        });
    }
};
