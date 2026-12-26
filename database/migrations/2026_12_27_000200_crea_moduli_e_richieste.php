<?php

use App\Models\Modulo;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('moduli', function (Blueprint $t) {
            $t->id();
            // I tipi pronti hanno un codice che li collega al registro; quelli creati dalla scuola no.
            $t->string('codice', 20)->nullable()->unique();
            $t->string('nome', 120);
            $t->longText('istruzioni')->nullable();
            $t->json('invia');
            $t->json('gestisce');
            $t->json('campi');
            $t->string('allegati_richiesti', 300)->nullable();
            $t->boolean('allegati_obbligatori')->default(false);
            $t->boolean('unica')->default(false);
            $t->boolean('pratica')->default(true);
            $t->boolean('attivo')->default(true);
            $t->timestamps();
        });
        Schema::create('richieste', function (Blueprint $t) {
            $t->id();
            $t->foreignId('anno_scolastico_id')->constrained('anni_scolastici');
            $t->foreignId('modulo_id')->constrained('moduli');
            $t->foreignId('autore_id')->constrained('users');
            $t->foreignId('alunno_id')->nullable()->constrained('alunni')->cascadeOnDelete();
            $t->foreignId('classe_id')->nullable()->constrained('classi')->nullOnDelete();
            // Copia di titolo e campi: la richiesta resta leggibile anche se poi il modulo cambia.
            $t->string('titolo', 120);
            $t->string('codice', 20)->nullable();
            $t->json('campi');
            $t->longText('risposte');
            $t->date('dal')->nullable();
            $t->date('al')->nullable();
            $t->string('verso', 10)->nullable();
            $t->unsignedTinyInteger('ora')->nullable();
            $t->json('giorni')->nullable();
            $t->string('stato', 12)->default('inviata');
            $t->string('esito', 12)->nullable();
            $t->foreignId('decisa_da')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('decisa_il')->nullable();
            $t->timestamps();
            $t->index(['modulo_id', 'stato']);
            $t->index(['alunno_id', 'esito']);
            $t->index(['classe_id', 'dal']);
        });
        Schema::create('richieste_passaggi', function (Blueprint $t) {
            $t->id();
            $t->foreignId('richiesta_id')->constrained('richieste')->cascadeOnDelete();
            $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->string('stato', 12);
            $t->text('nota')->nullable();
            $t->timestamp('created_at')->nullable();
        });
        Modulo::installa();
    }

    public function down(): void
    {
        foreach (['richieste_passaggi', 'richieste', 'moduli'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
