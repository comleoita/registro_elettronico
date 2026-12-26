<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('lezioni', function (Blueprint $t) {
            $t->id();
            $t->foreignId('classe_id')->constrained('classi')->cascadeOnDelete();
            $t->foreignId('docente_id')->constrained('docenti')->restrictOnDelete();
            $t->foreignId('materia_id')->nullable()->constrained('materie')->restrictOnDelete();
            $t->date('data');
            $t->unsignedTinyInteger('ora');
            $t->string('tipo', 20)->default('ordinaria');
            $t->text('argomento')->nullable();
            $t->boolean('educazione_civica')->default(false);
            $t->boolean('orientamento')->default(false);
            $t->timestamps();
            $t->unique(['classe_id', 'data', 'ora', 'docente_id']);
            $t->index(['docente_id', 'data']);
        });
        Schema::create('eventi_presenza', function (Blueprint $t) {
            $t->id();
            $t->foreignId('alunno_id')->constrained('alunni')->cascadeOnDelete();
            $t->foreignId('classe_id')->constrained('classi')->cascadeOnDelete();
            $t->date('data');
            $t->string('tipo', 12);
            $t->unsignedTinyInteger('ora')->nullable();
            $t->string('orario', 5)->nullable();
            $t->boolean('deroga')->default(false);
            $t->string('motivazione')->nullable();
            $t->foreignId('giustificata_da')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('giustificata_il')->nullable();
            $t->foreignId('registrata_da')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->unique(['alunno_id', 'data', 'tipo']);
            $t->index(['classe_id', 'data']);
        });
        Schema::create('voti', function (Blueprint $t) {
            $t->id();
            $t->foreignId('alunno_id')->constrained('alunni')->cascadeOnDelete();
            $t->foreignId('classe_id')->constrained('classi')->cascadeOnDelete();
            $t->foreignId('materia_id')->constrained('materie')->restrictOnDelete();
            $t->foreignId('docente_id')->constrained('docenti')->restrictOnDelete();
            $t->date('data');
            $t->string('tipo', 12);
            $t->decimal('valore', 4, 2)->nullable();
            $t->string('codice', 4)->nullable();
            $t->unsignedTinyInteger('peso')->default(100);
            $t->string('descrizione')->nullable();
            $t->text('commento')->nullable();
            $t->timestamps();
            $t->index(['classe_id', 'materia_id', 'data']);
        });
        Schema::create('note', function (Blueprint $t) {
            $t->id();
            $t->foreignId('classe_id')->constrained('classi')->cascadeOnDelete();
            $t->foreignId('alunno_id')->nullable()->constrained('alunni')->cascadeOnDelete();
            $t->foreignId('autore_id')->constrained('users')->restrictOnDelete();
            $t->date('data');
            $t->string('tipo', 20);
            $t->text('testo');
            $t->string('provvedimento')->nullable();
            $t->timestamp('annullata_il')->nullable();
            $t->timestamps();
        });
        Schema::create('eventi_agenda', function (Blueprint $t) {
            $t->id();
            $t->foreignId('classe_id')->constrained('classi')->cascadeOnDelete();
            $t->foreignId('autore_id')->constrained('users')->restrictOnDelete();
            $t->foreignId('materia_id')->nullable()->constrained('materie')->restrictOnDelete();
            $t->string('tipo', 20);
            $t->date('data');
            $t->unsignedTinyInteger('ora')->nullable();
            $t->string('titolo', 160);
            $t->text('descrizione')->nullable();
            $t->timestamps();
            $t->index(['classe_id', 'data']);
        });
        Schema::create('allegati', function (Blueprint $t) {
            $t->id();
            $t->morphs('allegabile');
            $t->string('nome');
            $t->string('percorso');
            $t->string('mime', 120)->nullable();
            $t->unsignedInteger('dimensione')->default(0);
            $t->timestamps();
        });

        Schema::create('circolari', function (Blueprint $t) {
            $t->id();
            $t->foreignId('anno_scolastico_id')->constrained('anni_scolastici')->cascadeOnDelete();
            $t->string('tipo', 20);
            $t->unsignedInteger('numero')->nullable();
            $t->string('titolo', 200);
            $t->string('categoria', 60)->nullable();
            $t->longText('testo');
            $t->foreignId('autore_id')->constrained('users')->restrictOnDelete();
            $t->timestamp('pubblicata_il')->nullable();
            $t->date('visibile_fino')->nullable();
            $t->boolean('richiede_conferma')->default(false);
            $t->boolean('richiede_adesione')->default(false);
            $t->timestamps();
            $t->unique(['anno_scolastico_id', 'tipo', 'numero']);
        });
        Schema::create('circolare_regole', function (Blueprint $t) {
            $t->id();
            $t->foreignId('circolare_id')->constrained('circolari')->cascadeOnDelete();
            $t->string('gruppo', 40);
            $t->unsignedBigInteger('riferimento_id')->nullable();
        });
        Schema::create('circolare_utente', function (Blueprint $t) {
            $t->foreignId('circolare_id')->constrained('circolari')->cascadeOnDelete();
            $t->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $t->timestamp('letta_il')->nullable();
            $t->timestamp('confermata_il')->nullable();
            $t->boolean('adesione')->nullable();
            $t->primary(['circolare_id', 'user_id']);
        });

        Schema::create('disponibilita_colloqui', function (Blueprint $t) {
            $t->id();
            $t->foreignId('docente_id')->constrained('docenti')->cascadeOnDelete();
            $t->date('data');
            $t->string('inizio', 5);
            $t->string('fine', 5);
            $t->unsignedTinyInteger('posti')->default(4);
            $t->string('modalita', 12)->default('presenza');
            $t->string('luogo')->nullable();
            $t->string('note')->nullable();
            $t->boolean('attiva')->default(true);
            $t->timestamps();
        });
        Schema::create('prenotazioni_colloqui', function (Blueprint $t) {
            $t->id();
            $t->foreignId('disponibilita_id')->constrained('disponibilita_colloqui')->cascadeOnDelete();
            $t->foreignId('genitore_id')->constrained('genitori')->cascadeOnDelete();
            $t->foreignId('alunno_id')->constrained('alunni')->cascadeOnDelete();
            $t->string('messaggio')->nullable();
            $t->string('esito')->nullable();
            $t->timestamps();
            $t->unique(['disponibilita_id', 'alunno_id']);
        });

        Schema::create('scrutini', function (Blueprint $t) {
            $t->id();
            $t->foreignId('classe_id')->constrained('classi')->cascadeOnDelete();
            $t->foreignId('periodo_id')->constrained('periodi')->cascadeOnDelete();
            $t->string('stato', 12)->default('aperto');
            $t->unsignedSmallInteger('numero_verbale')->nullable();
            $t->date('data')->nullable();
            $t->string('ora_inizio', 5)->nullable();
            $t->string('ora_fine', 5)->nullable();
            $t->string('luogo', 80)->nullable();
            $t->string('presidente', 160)->nullable();
            $t->foreignId('segretario_id')->nullable()->constrained('docenti')->nullOnDelete();
            $t->longText('verbale')->nullable();
            $t->timestamp('chiuso_il')->nullable();
            $t->timestamp('pubblicato_il')->nullable();
            $t->date('data_integrativo')->nullable();
            $t->timestamp('integrativo_chiuso_il')->nullable();
            $t->timestamps();
            $t->unique(['classe_id', 'periodo_id']);
        });
        Schema::create('scrutinio_voti', function (Blueprint $t) {
            $t->id();
            $t->foreignId('scrutinio_id')->constrained('scrutini')->cascadeOnDelete();
            $t->foreignId('alunno_id')->constrained('alunni')->cascadeOnDelete();
            $t->foreignId('materia_id')->constrained('materie')->restrictOnDelete();
            $t->unsignedTinyInteger('proposto')->nullable();
            $t->unsignedTinyInteger('definitivo')->nullable();
            $t->boolean('non_classificato')->default(false);
            $t->unsignedSmallInteger('ore_assenza')->nullable();
            $t->string('recupero', 30)->nullable();
            $t->text('carenze')->nullable();
            $t->unsignedTinyInteger('voto_recupero')->nullable();
            $t->timestamps();
            $t->unique(['scrutinio_id', 'alunno_id', 'materia_id']);
        });
        Schema::create('scrutinio_esiti', function (Blueprint $t) {
            $t->id();
            $t->foreignId('scrutinio_id')->constrained('scrutini')->cascadeOnDelete();
            $t->foreignId('alunno_id')->constrained('alunni')->cascadeOnDelete();
            $t->unsignedTinyInteger('comportamento')->nullable();
            $t->text('giudizio_comportamento')->nullable();
            $t->text('giudizio')->nullable();
            $t->string('esito', 40)->nullable();
            $t->string('esito_integrativo', 40)->nullable();
            $t->string('votazione', 12)->nullable();
            $t->unsignedTinyInteger('credito')->nullable();
            $t->string('motivazione_credito')->nullable();
            $t->boolean('deroga_frequenza')->default(false);
            $t->boolean('elaborato_superato')->nullable();
            $t->timestamps();
            $t->unique(['scrutinio_id', 'alunno_id']);
        });
        Schema::create('scrutinio_presenze', function (Blueprint $t) {
            $t->id();
            $t->foreignId('scrutinio_id')->constrained('scrutini')->cascadeOnDelete();
            $t->foreignId('docente_id')->constrained('docenti')->cascadeOnDelete();
            $t->boolean('presente')->default(true);
            $t->foreignId('sostituito_da_id')->nullable()->constrained('docenti')->nullOnDelete();
            $t->unique(['scrutinio_id', 'docente_id']);
        });

        Schema::create('formazione_lavoro', function (Blueprint $t) {
            $t->id();
            $t->foreignId('alunno_id')->constrained('alunni')->cascadeOnDelete();
            $t->string('titolo', 160);
            $t->string('ente', 160)->nullable();
            $t->date('dal');
            $t->date('al');
            $t->unsignedSmallInteger('ore');
            $t->foreignId('autore_id')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });
        Schema::create('documenti_alunno', function (Blueprint $t) {
            $t->id();
            $t->foreignId('alunno_id')->constrained('alunni')->cascadeOnDelete();
            $t->string('tipo', 20);
            $t->string('titolo', 160);
            $t->boolean('visibile_famiglia')->default(false);
            $t->foreignId('autore_id')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });
        Schema::create('materiali', function (Blueprint $t) {
            $t->id();
            $t->foreignId('classe_id')->constrained('classi')->cascadeOnDelete();
            $t->foreignId('materia_id')->constrained('materie')->restrictOnDelete();
            $t->foreignId('docente_id')->constrained('docenti')->cascadeOnDelete();
            $t->string('titolo', 160);
            $t->text('descrizione')->nullable();
            $t->string('link')->nullable();
            $t->timestamps();
        });
        Schema::create('log_attivita', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->string('azione', 20);
            $t->string('oggetto', 60)->nullable();
            $t->unsignedBigInteger('oggetto_id')->nullable();
            $t->json('dati')->nullable();
            $t->string('ip', 45)->nullable();
            $t->timestamp('creato_il')->index();
            $t->index(['oggetto', 'oggetto_id']);
        });
    }

    public function down(): void
    {
        foreach (['log_attivita', 'materiali', 'documenti_alunno', 'formazione_lavoro', 'scrutinio_presenze', 'scrutinio_esiti', 'scrutinio_voti', 'scrutini', 'prenotazioni_colloqui', 'disponibilita_colloqui', 'circolare_utente', 'circolare_regole', 'circolari', 'allegati', 'eventi_agenda', 'note', 'voti', 'eventi_presenza', 'lezioni'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
