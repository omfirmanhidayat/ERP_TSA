<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Deleting an employee now deletes their login. Their past decisions stay in the approval history, shown as an old
 * account, instead of disappearing with the login.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('approval_actions', function (Blueprint $table) {
            $table->dropForeign(['approver_id']);
            $table->foreign('approver_id')->references('id')->on('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('approval_actions', function (Blueprint $table) {
            $table->dropForeign(['approver_id']);
            $table->foreign('approver_id')->references('id')->on('users')->cascadeOnDelete();
        });
    }
};
