<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Pas foto, KTP and CV sent along by the recruitment web app, kept on the server so HR sees them without Google Drive.
     */
    public function up(): void
    {
        Schema::table('recruitment_candidates', function (Blueprint $table) {
            $table->json('documents')->nullable()->after('details')->comment('Stored applicant files by kind: path, name, mime, size');
        });
    }

    public function down(): void
    {
        Schema::table('recruitment_candidates', function (Blueprint $table) {
            $table->dropColumn('documents');
        });
    }
};
