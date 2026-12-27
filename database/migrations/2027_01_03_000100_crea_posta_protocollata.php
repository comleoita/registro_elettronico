<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Testo delle email spedite dal protocollo: il documento registrato è la copia in PDF.
        Schema::create('protocollo_messaggi', function (Blueprint $t) {
            $t->id();
            $t->foreignId('registrazione_id')->unique()->constrained('protocollo_registrazioni');
            $t->string('casella', 5);
            $t->longText('testo'); // cifrato
            $t->string('risposta_a', 500)->nullable(); // identificativo del messaggio a cui si risponde
            $t->timestamps();
        });

        // Una riga per destinatario: ognuno riceve il suo messaggio e ha il suo esito.
        Schema::create('protocollo_invii', function (Blueprint $t) {
            $t->id();
            $t->foreignId('messaggio_id')->constrained('protocollo_messaggi');
            $t->string('indirizzo', 190);
            $t->string('identificativo', 190)->unique();
            $t->string('stato', 15)->default('coda')->index();
            $t->string('errore', 500)->nullable();
            $t->dateTime('inviato_il')->nullable();
            $t->dateTime('esito_il')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('protocollo_invii');
        Schema::dropIfExists('protocollo_messaggi');
    }
};
