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
        Schema::create('whatsapp_messages', function (Blueprint $table) {
            $table->id();
            $table->string('contact', 100)->index()->comment('The conversation: the 62… number, or the @lid id while the number is unknown');
            $table->string('chat_id', 100)->index()->comment('WhatsApp chat id as the gateway reported it');
            $table->string('wa_number', 20)->nullable()->index();
            $table->string('direction', 3)->comment('in or out');
            $table->text('body')->nullable();
            $table->string('type', 20)->default('text');
            $table->string('media_label')->nullable()->comment('What a media message carried, e.g. "Dokumen: cv.pdf"');
            $table->string('contact_name')->nullable()->comment('The sender\'s WhatsApp name on incoming messages');
            $table->string('source', 12)->comment('Outgoing: dashboard, invitation, auto or phone. Incoming: whatsapp');
            $table->string('sent_by', 60)->nullable();
            $table->string('wa_message_id', 191)->nullable()->unique();
            $table->string('status', 12)->nullable()->comment('Outgoing: pending, sent, delivered, read or failed');
            $table->string('error')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('read_at')->nullable()->comment('When HR opened an incoming message');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('whatsapp_messages');
    }
};
