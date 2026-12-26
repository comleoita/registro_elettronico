<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Classi articolate: gruppi con indirizzo proprio. Ovunque gruppo_id vuoto significa "tutta la classe". */
return new class extends Migration
{
    private const TABELLE = ['iscrizioni', 'cattedre', 'lezioni', 'eventi_agenda', 'materiali'];

    public function up(): void
    {
        Schema::create('gruppi_classe', function (Blueprint $t) {
            $t->id();
            $t->foreignId('classe_id')->constrained('classi')->cascadeOnDelete();
            $t->string('nome', 40);
            $t->foreignId('indirizzo_id')->nullable()->constrained('indirizzi')->nullOnDelete();
            $t->string('indirizzo', 120)->nullable();
            $t->unsignedTinyInteger('ore_settimanali')->nullable();
            $t->timestamps();
            $t->unique(['classe_id', 'nome']);
        });
        foreach (self::TABELLE as $tabella) {
            Schema::table($tabella, fn (Blueprint $t) => $t->foreignId('gruppo_id')->nullable()->constrained('gruppi_classe')->nullOnDelete());
        }
        // Lo stesso docente può avere la stessa materia in due gruppi della classe.
        Schema::table('cattedre', fn (Blueprint $t) => $t->unique(['docente_id', 'classe_id', 'materia_id', 'gruppo_id'], 'cattedre_per_gruppo_unica'));
        Schema::table('cattedre', fn (Blueprint $t) => $t->dropUnique(['docente_id', 'classe_id', 'materia_id']));
    }

    public function down(): void
    {
        Schema::table('cattedre', fn (Blueprint $t) => $t->unique(['docente_id', 'classe_id', 'materia_id']));
        Schema::table('cattedre', fn (Blueprint $t) => $t->dropUnique('cattedre_per_gruppo_unica'));
        foreach (self::TABELLE as $tabella) {
            Schema::table($tabella, fn (Blueprint $t) => $t->dropConstrainedForeignId('gruppo_id'));
        }
        Schema::dropIfExists('gruppi_classe');
    }
};
