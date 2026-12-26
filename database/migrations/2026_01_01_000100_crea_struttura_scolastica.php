<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('impostazioni', function (Blueprint $t) {
            $t->string('chiave', 60)->primary();
            $t->text('valore')->nullable();
        });
        Schema::create('anni_scolastici', function (Blueprint $t) {
            $t->id();
            $t->string('nome', 9)->unique();
            $t->date('inizio');
            $t->date('fine');
            $t->boolean('corrente')->default(false);
            $t->timestamps();
        });
        Schema::create('periodi', function (Blueprint $t) {
            $t->id();
            $t->foreignId('anno_scolastico_id')->constrained('anni_scolastici')->cascadeOnDelete();
            $t->string('nome', 60);
            $t->date('inizio');
            $t->date('fine');
            $t->boolean('finale')->default(false);
            $t->timestamps();
        });
        Schema::create('chiusure', function (Blueprint $t) {
            $t->id();
            $t->date('dal');
            $t->date('al');
            $t->string('descrizione', 120);
            $t->timestamps();
        });
        Schema::create('ore_lezione', function (Blueprint $t) {
            $t->id();
            $t->unsignedTinyInteger('numero')->unique();
            $t->string('inizio', 5);
            $t->string('fine', 5);
        });
        Schema::create('classi_concorso', function (Blueprint $t) {
            $t->id();
            $t->string('codice', 8)->unique();
            $t->string('denominazione');
            $t->string('tabella', 12);
            $t->string('accorpa', 60)->nullable();
            $t->boolean('attiva')->default(true);
        });
        Schema::create('materie', function (Blueprint $t) {
            $t->id();
            $t->string('nome', 120)->unique();
            $t->string('sigla', 12);
            $t->string('tipo', 20)->default('ordinaria');
            $t->boolean('fa_media')->default(true);
            $t->unsignedSmallInteger('ordine')->default(100);
            $t->timestamps();
        });
        Schema::create('classe_concorso_materia', function (Blueprint $t) {
            $t->foreignId('classe_concorso_id')->constrained('classi_concorso')->cascadeOnDelete();
            $t->foreignId('materia_id')->constrained('materie')->cascadeOnDelete();
            $t->primary(['classe_concorso_id', 'materia_id']);
        });

        Schema::create('docenti', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->nullable()->unique()->constrained('users')->nullOnDelete();
            $t->string('cognome', 80);
            $t->string('nome', 80);
            $t->string('codice_fiscale', 16)->nullable()->unique();
            $t->date('data_nascita')->nullable();
            $t->string('email')->nullable();
            $t->string('telefono', 30)->nullable();
            $t->foreignId('classe_concorso_id')->nullable()->constrained('classi_concorso')->nullOnDelete();
            $t->boolean('tempo_determinato')->default(false);
            $t->boolean('attivo')->default(true);
            $t->text('note')->nullable();
            $t->timestamps();
            $t->index(['cognome', 'nome']);
        });
        Schema::create('contratti', function (Blueprint $t) {
            $t->id();
            $t->foreignId('docente_id')->constrained('docenti')->cascadeOnDelete();
            $t->string('tipo', 30);
            $t->foreignId('classe_concorso_id')->nullable()->constrained('classi_concorso')->nullOnDelete();
            $t->foreignId('docente_sostituito_id')->nullable()->constrained('docenti')->nullOnDelete();
            $t->string('graduatoria', 40)->nullable();
            $t->date('dal');
            $t->date('al');
            $t->unsignedTinyInteger('ore_settimanali');
            $t->string('protocollo', 60)->nullable();
            $t->text('note')->nullable();
            $t->timestamps();
            $t->index(['dal', 'al']);
        });

        Schema::create('classi', function (Blueprint $t) {
            $t->id();
            $t->foreignId('anno_scolastico_id')->constrained('anni_scolastici')->cascadeOnDelete();
            $t->unsignedTinyInteger('anno');
            $t->string('sezione', 6);
            $t->string('ordine', 20);
            $t->string('indirizzo', 120)->nullable();
            $t->string('sede', 80)->nullable();
            $t->unsignedTinyInteger('ore_settimanali')->default(30);
            $t->foreignId('coordinatore_id')->nullable()->constrained('docenti')->nullOnDelete();
            $t->foreignId('segretario_id')->nullable()->constrained('docenti')->nullOnDelete();
            $t->timestamps();
            $t->unique(['anno_scolastico_id', 'ordine', 'anno', 'sezione']);
        });
        Schema::create('alunni', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->nullable()->unique()->constrained('users')->nullOnDelete();
            $t->string('matricola', 30)->nullable()->unique();
            $t->string('cognome', 80);
            $t->string('nome', 80);
            $t->string('codice_fiscale', 16)->nullable()->unique();
            $t->string('sesso', 1)->nullable();
            $t->date('data_nascita')->nullable();
            $t->string('luogo_nascita', 80)->nullable();
            $t->string('provincia_nascita', 2)->nullable();
            $t->string('cittadinanza', 60)->nullable();
            $t->string('indirizzo', 160)->nullable();
            $t->string('cap', 5)->nullable();
            $t->string('comune', 80)->nullable();
            $t->string('provincia', 2)->nullable();
            $t->string('email')->nullable();
            $t->string('telefono', 30)->nullable();
            $t->boolean('irc')->default(true);
            $t->boolean('uscita_autonoma')->default(false);
            $t->string('bes', 20)->nullable();
            $t->text('note_riservate')->nullable();
            $t->timestamps();
            $t->index(['cognome', 'nome']);
        });
        Schema::create('iscrizioni', function (Blueprint $t) {
            $t->id();
            $t->foreignId('alunno_id')->constrained('alunni')->cascadeOnDelete();
            $t->foreignId('classe_id')->constrained('classi')->cascadeOnDelete();
            $t->date('dal');
            $t->date('al')->nullable();
            $t->string('motivo_uscita', 120)->nullable();
            $t->timestamps();
            $t->unique(['alunno_id', 'classe_id']);
        });
        Schema::create('genitori', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->nullable()->unique()->constrained('users')->nullOnDelete();
            $t->string('cognome', 80);
            $t->string('nome', 80);
            $t->string('codice_fiscale', 16)->nullable()->unique();
            $t->string('email')->nullable();
            $t->string('telefono', 30)->nullable();
            $t->timestamps();
            $t->index(['cognome', 'nome']);
        });
        Schema::create('alunno_genitore', function (Blueprint $t) {
            $t->foreignId('alunno_id')->constrained('alunni')->cascadeOnDelete();
            $t->foreignId('genitore_id')->constrained('genitori')->cascadeOnDelete();
            $t->string('parentela', 20)->default('genitore');
            $t->primary(['alunno_id', 'genitore_id']);
        });

        Schema::create('cattedre', function (Blueprint $t) {
            $t->id();
            $t->foreignId('docente_id')->constrained('docenti')->cascadeOnDelete();
            $t->foreignId('classe_id')->constrained('classi')->cascadeOnDelete();
            $t->foreignId('materia_id')->constrained('materie')->restrictOnDelete();
            $t->foreignId('classe_concorso_id')->nullable()->constrained('classi_concorso')->nullOnDelete();
            $t->string('tipo', 20)->default('titolare');
            $t->unsignedTinyInteger('ore_settimanali')->default(1);
            $t->date('dal')->nullable();
            $t->date('al')->nullable();
            $t->timestamps();
            $t->unique(['docente_id', 'classe_id', 'materia_id']);
        });
        Schema::create('assenze_docenti', function (Blueprint $t) {
            $t->id();
            $t->foreignId('docente_id')->constrained('docenti')->cascadeOnDelete();
            $t->date('dal');
            $t->date('al');
            $t->string('motivo', 40);
            $t->string('note')->nullable();
            $t->timestamps();
            $t->index(['dal', 'al']);
        });
        // Supplenza "lunga": il supplente eredita la cattedra del titolare nel periodo.
        Schema::create('sostituzioni', function (Blueprint $t) {
            $t->id();
            $t->foreignId('cattedra_id')->constrained('cattedre')->cascadeOnDelete();
            $t->foreignId('supplente_id')->constrained('docenti')->cascadeOnDelete();
            $t->date('dal');
            $t->date('al');
            $t->timestamps();
        });
        // Supplenza "oraria": copertura di una singola ora, anche in una classe non propria.
        Schema::create('supplenze_orarie', function (Blueprint $t) {
            $t->id();
            $t->date('data');
            $t->unsignedTinyInteger('ora');
            $t->foreignId('classe_id')->constrained('classi')->cascadeOnDelete();
            $t->foreignId('docente_assente_id')->nullable()->constrained('docenti')->nullOnDelete();
            $t->foreignId('supplente_id')->constrained('docenti')->cascadeOnDelete();
            $t->string('tipo', 30)->default('disposizione');
            $t->string('note')->nullable();
            $t->timestamps();
            $t->unique(['data', 'ora', 'supplente_id']);
        });
        Schema::create('orario', function (Blueprint $t) {
            $t->id();
            $t->foreignId('cattedra_id')->constrained('cattedre')->cascadeOnDelete();
            $t->unsignedTinyInteger('giorno');
            $t->unsignedTinyInteger('ora');
            $t->string('aula', 40)->nullable();
            $t->unique(['cattedra_id', 'giorno', 'ora']);
        });
    }

    public function down(): void
    {
        foreach (['orario', 'supplenze_orarie', 'sostituzioni', 'assenze_docenti', 'cattedre', 'alunno_genitore', 'genitori', 'iscrizioni', 'alunni', 'classi', 'contratti', 'docenti', 'classe_concorso_materia', 'materie', 'classi_concorso', 'ore_lezione', 'chiusure', 'periodi', 'anni_scolastici', 'impostazioni'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
