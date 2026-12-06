<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Clearing and deleting a chat for one person, as on WhatsApp. Messages at or below cleared_message_id are hidden from
 * that participant; once every participant has cleared them they are deleted for good. A hidden chat leaves the list
 * until a new message arrives.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('chat_participants', function (Blueprint $table) {
            $table->unsignedBigInteger('cleared_message_id')->default(0)->after('last_delivered_message_id');
            $table->boolean('hidden')->default(false)->after('cleared_message_id');
        });
    }

    public function down(): void
    {
        Schema::table('chat_participants', function (Blueprint $table) {
            $table->dropColumn(['cleared_message_id', 'hidden']);
        });
    }
};
