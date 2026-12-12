<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Applicants marked Diterima in the recruitment web app (Google Sheets) wait here until HR completes them as employees.
     */
    public function up(): void
    {
        Schema::create('recruitment_candidates', function (Blueprint $table) {
            $table->id();
            $table->string('application_id', 40)->unique()->comment('ID Pendaftaran in the recruitment sheet');
            $table->string('full_name');
            $table->string('identity_number', 40)->nullable();
            $table->string('birth_place')->nullable();
            $table->date('birth_date')->nullable();
            $table->string('gender', 20)->nullable();
            $table->string('phone', 30)->nullable();
            $table->string('email')->nullable();
            $table->text('address')->nullable();
            $table->string('vacancy')->nullable();
            $table->string('placement')->nullable();
            $table->string('ready_to_join')->nullable();
            $table->json('details')->nullable()->comment('Other answers from the application form, shown to HR');
            $table->string('status', 20)->default('new')->index();
            $table->foreignId('employee_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('received_at');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('recruitment_candidates');
    }
};
