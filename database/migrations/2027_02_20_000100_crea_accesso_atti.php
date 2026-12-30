<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Richieste di accesso ai documenti: non si cancellano, si annullano con il motivo.
        Schema::create('accessi_atti', function (Blueprint $t) {
            $t->id();
            $t->unsignedSmallInteger('anno');
            $t->unsignedInteger('numero');
            $t->string('tipo', 20);
            $t->string('richiedente', 200);
            $t->text('recapito')->nullable();
            $t->text('email')->nullable();
            $t->foreignId('alunno_id')->nullable()->constrained('alunni')->nullOnDelete();
            $t->string('oggetto', 500);
            $t->text('motivazione')->nullable();
            $t->date('arrivata_il');
            $t->string('mezzo', 20);
            $t->date('integrazione_chiesta_il')->nullable();
            $t->date('integrazione_ricevuta_il')->nullable();
            $t->text('integrazione_nota')->nullable();
            $t->date('proroga_al')->nullable();
            $t->string('proroga_motivo', 500)->nullable();
            $t->string('esito', 20)->nullable();
            $t->text('esito_motivazione')->nullable();
            $t->date('esito_il')->nullable();
            $t->date('differita_al')->nullable();
            $t->foreignId('deciso_da')->nullable()->constrained('users')->nullOnDelete();
            $t->date('consegnata_il')->nullable();
            $t->string('modo_consegna', 20)->nullable();
            $t->date('riesame_il')->nullable();
            $t->string('riesame_a', 20)->nullable();
            $t->date('garante_chiesto_il')->nullable();
            $t->date('garante_risposto_il')->nullable();
            $t->date('riesame_deciso_il')->nullable();
            $t->string('riesame_esito', 20)->nullable();
            // Il registro pubblicabile usa solo questo testo, scritto da chi pubblica.
            $t->string('oggetto_pubblico', 300)->nullable();
            $t->date('annullata_il')->nullable();
            $t->string('annullata_motivo', 500)->nullable();
            // Ultimo avviso di scadenza già mandato, per non ripeterlo.
            $t->string('avvisata', 40)->nullable();
            $t->foreignId('autore_id')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->unique(['anno', 'numero']);
            $t->index('arrivata_il');
        });

        Schema::create('accessi_atti_controinteressati', function (Blueprint $t) {
            $t->id();
            $t->foreignId('accesso_id')->constrained('accessi_atti')->cascadeOnDelete();
            $t->string('nome', 200);
            $t->text('recapito')->nullable();
            $t->date('avvisato_il')->nullable();
            $t->date('ricevuto_il')->nullable();
            $t->date('opposizione_il')->nullable();
            $t->text('opposizione')->nullable();
            // Comunicazione dell'accoglimento nonostante l'opposizione.
            $t->date('esito_comunicato_il')->nullable();
            $t->timestamps();
        });

        Schema::create('accessi_atti_eventi', function (Blueprint $t) {
            $t->id();
            $t->foreignId('accesso_id')->constrained('accessi_atti')->cascadeOnDelete();
            $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->string('operatore', 200);
            $t->string('cosa', 100);
            $t->text('nota')->nullable();
            $t->dateTime('creato_il');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('accessi_atti_eventi');
        Schema::dropIfExists('accessi_atti_controinteressati');
        Schema::dropIfExists('accessi_atti');
    }
};
