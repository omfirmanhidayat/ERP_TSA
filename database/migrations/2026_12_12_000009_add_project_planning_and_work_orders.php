<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('project_milestones', function (Blueprint $table) {
            $table->string('kind', 16)->default('milestone');
            $table->date('starts_on')->nullable();
            $table->index(['project_id', 'due_on']);
        });

        Schema::create('project_work_orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->restrictOnDelete();
            $table->string('number', 100);
            $table->string('title', 150);
            $table->string('party', 150)->nullable();
            $table->date('issued_on');
            $table->unsignedBigInteger('amount')->nullable();
            $table->string('file_path');
            $table->string('file_name');
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['project_id', 'number']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('project_work_orders');
        Schema::table('project_milestones', function (Blueprint $table) {
            $table->dropIndex(['project_id', 'due_on']);
            $table->dropColumn(['kind', 'starts_on']);
        });
    }
};
