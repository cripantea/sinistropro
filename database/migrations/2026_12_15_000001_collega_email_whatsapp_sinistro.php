<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Email e WhatsApp collegati al sinistro giusto.
 * - email_messaggi_esclusi: email tolte a mano da un sinistro (non ricompaiono anche se citano il numero).
 * - whatsapp_messages.pratica_id: a quale sinistro appartiene il messaggio (numero usato da più sinistri).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('email_messaggi_esclusi', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('pratica_id')->constrained('pratiche')->cascadeOnDelete();
            $table->foreignId('email_message_id')->constrained('email_messages')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['pratica_id', 'email_message_id']);
        });

        Schema::table('whatsapp_messages', function (Blueprint $table) {
            $table->foreignId('pratica_id')->nullable()->after('whatsapp_conversation_id')->constrained('pratiche')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('whatsapp_messages', fn (Blueprint $table) => $table->dropConstrainedForeignId('pratica_id'));
        Schema::dropIfExists('email_messaggi_esclusi');
    }
};
