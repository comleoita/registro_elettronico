<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('avvisi', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $t->string('evento', 30);
            $t->string('titolo', 200);
            $t->string('testo', 500)->nullable();
            $t->string('url', 500)->nullable();
            $t->uuid('lotto')->index();
            // In attesa del riepilogo giornaliero per email e Telegram.
            $t->boolean('riepilogo')->default(false)->index();
            $t->timestamp('letto_il')->nullable();
            $t->timestamp('created_at')->nullable()->index();
            $t->index(['user_id', 'letto_il']);
        });

        Schema::create('preferenze_notifiche', function (Blueprint $t) {
            $t->foreignId('user_id')->primary()->constrained('users')->cascadeOnDelete();
            $t->json('email')->nullable();
            $t->json('telegram')->nullable();
            $t->string('telegram_chat', 40)->nullable()->index();
            $t->timestamps();
        });

        // Avvisi dell'agenda in attesa: senza chiave esterna perché servono anche dopo la cancellazione dell'evento.
        Schema::create('avvisi_agenda', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('evento_id')->unique();
            $t->foreignId('classe_id')->constrained('classi')->cascadeOnDelete();
            $t->string('tipo', 20);
            $t->string('azione', 20)->default('nuovo');
            $t->string('descrizione', 250);
            $t->date('data');
            $t->boolean('inviato')->default(false);
            $t->timestamp('invia_dal')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('avvisi_agenda');
        Schema::dropIfExists('preferenze_notifiche');
        Schema::dropIfExists('avvisi');
    }
};
