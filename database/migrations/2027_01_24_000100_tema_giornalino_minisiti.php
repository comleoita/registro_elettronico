<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Tema dei minisiti, barra della scuola facoltativa e dati degli articoli di un giornalino. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('minisiti', function (Blueprint $t) {
            $t->string('tema', 20)->default('standard');
            $t->boolean('barra_scuola')->default(true);
            $t->json('rubriche')->nullable();
        });
        Schema::table('minisito_contenuti', function (Blueprint $t) {
            $t->unsignedInteger('rubrica_id')->nullable();
            // Il nome che leggono i visitatori: non è l'utente che scrive, che può essere minorenne.
            $t->string('firma', 120)->nullable();
            $t->boolean('in_evidenza')->default(false);
            $t->unsignedBigInteger('allegato_id')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('minisito_contenuti', fn (Blueprint $t) => $t->dropColumn(['rubrica_id', 'firma', 'in_evidenza', 'allegato_id']));
        Schema::table('minisiti', fn (Blueprint $t) => $t->dropColumn(['tema', 'barra_scuola', 'rubriche']));
    }
};
