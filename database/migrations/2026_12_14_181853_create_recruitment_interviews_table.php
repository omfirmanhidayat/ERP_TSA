<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('recruitment_interviews', function (Blueprint $table) {
            $table->id();
            $table->string('application_id', 40)->index()->comment('ID Pendaftaran in the recruitment sheet');
            $table->string('full_name');
            $table->string('phone', 30);
            $table->string('wa_number', 20)->index()->comment('Digits starting with 62, as WhatsApp knows the number');
            $table->string('vacancy')->nullable();
            $table->string('stage', 40);
            $table->dateTime('scheduled_at');
            $table->string('location');
            $table->text('notes')->nullable();
            $table->string('invited_by', 60)->nullable();
            $table->text('message');
            $table->string('wa_message_id', 191)->nullable()->index();
            $table->string('status', 20)->default('sending')->index();
            $table->string('error')->nullable();
            $table->text('reply')->nullable();
            $table->timestamp('replied_at')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('recruitment_interviews');
    }
};
