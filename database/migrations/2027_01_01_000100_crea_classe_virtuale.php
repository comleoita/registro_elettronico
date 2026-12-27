<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const TABELLE = ['corsi', 'corso_classi', 'corso_persone', 'corso_annunci', 'corso_commenti', 'corso_argomenti', 'corso_gruppi', 'corso_gruppo_alunno', 'corso_griglie', 'corso_elementi', 'corso_elemento_destinatari', 'corso_consegne', 'corso_domande', 'corso_tentativi'];

    public function up(): void
    {
        // Un corso per ogni classe, materia e gruppo con una cattedra (lo dice "chiave"), più quelli liberi creati dai docenti.
        Schema::create('corsi', function (Blueprint $t) {
            $t->id();
            $t->foreignId('anno_scolastico_id')->constrained('anni_scolastici')->cascadeOnDelete();
            $t->string('tipo', 12)->default('cattedra');
            $t->string('chiave', 60)->nullable()->unique();
            $t->foreignId('classe_id')->nullable()->constrained('classi')->cascadeOnDelete();
            $t->foreignId('materia_id')->nullable()->constrained('materie')->nullOnDelete();
            $t->foreignId('gruppo_id')->nullable()->constrained('gruppi_classe')->cascadeOnDelete();
            $t->foreignId('attivita_id')->nullable()->constrained('attivita_extra')->nullOnDelete();
            $t->string('titolo', 120)->nullable();
            $t->string('descrizione')->nullable();
            $t->unsignedSmallInteger('colore')->nullable();
            $t->boolean('commenti')->default(true);
            $t->foreignId('autore_id')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('archiviato_il')->nullable();
            $t->timestamps();
        });
        Schema::create('corso_classi', function (Blueprint $t) {
            $t->foreignId('corso_id')->constrained('corsi')->cascadeOnDelete();
            $t->foreignId('classe_id')->constrained('classi')->cascadeOnDelete();
            $t->primary(['corso_id', 'classe_id']);
        });
        // Docenti (user_id) e singoli studenti (alunno_id) dei corsi liberi.
        Schema::create('corso_persone', function (Blueprint $t) {
            $t->id();
            $t->foreignId('corso_id')->constrained('corsi')->cascadeOnDelete();
            $t->foreignId('user_id')->nullable()->constrained('users')->cascadeOnDelete();
            $t->foreignId('alunno_id')->nullable()->constrained('alunni')->cascadeOnDelete();
            $t->string('ruolo', 12);
            $t->unique(['corso_id', 'user_id']);
            $t->unique(['corso_id', 'alunno_id']);
        });
        Schema::create('corso_annunci', function (Blueprint $t) {
            $t->id();
            $t->foreignId('corso_id')->constrained('corsi')->cascadeOnDelete();
            $t->foreignId('autore_id')->nullable()->constrained('users')->nullOnDelete();
            $t->longText('testo');
            $t->boolean('commenti')->default(true);
            $t->boolean('in_alto')->default(false);
            $t->timestamps();
        });
        // Commenti agli annunci (li legge tutto il corso) e messaggi privati sulle consegne.
        Schema::create('corso_commenti', function (Blueprint $t) {
            $t->id();
            $t->morphs('commentabile');
            $t->foreignId('autore_id')->nullable()->constrained('users')->nullOnDelete();
            $t->text('testo');
            $t->timestamp('nascosto_il')->nullable();
            $t->timestamps();
        });
        Schema::create('corso_argomenti', function (Blueprint $t) {
            $t->id();
            $t->foreignId('corso_id')->constrained('corsi')->cascadeOnDelete();
            $t->string('titolo', 120);
            $t->unsignedInteger('ordine')->default(0);
            $t->timestamps();
        });
        Schema::create('corso_gruppi', function (Blueprint $t) {
            $t->id();
            $t->foreignId('corso_id')->constrained('corsi')->cascadeOnDelete();
            $t->string('nome', 60);
            $t->timestamps();
        });
        Schema::create('corso_gruppo_alunno', function (Blueprint $t) {
            $t->foreignId('gruppo_id')->constrained('corso_gruppi')->cascadeOnDelete();
            $t->foreignId('alunno_id')->constrained('alunni')->cascadeOnDelete();
            $t->primary(['gruppo_id', 'alunno_id']);
        });
        Schema::create('corso_griglie', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $t->string('nome', 120);
            $t->json('dati');
            $t->timestamps();
        });
        Schema::create('corso_elementi', function (Blueprint $t) {
            $t->id();
            $t->foreignId('corso_id')->constrained('corsi')->cascadeOnDelete();
            $t->foreignId('argomento_id')->nullable()->constrained('corso_argomenti')->nullOnDelete();
            $t->foreignId('autore_id')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('materiale_id')->nullable()->constrained('materiali')->nullOnDelete();
            $t->string('tipo', 12);
            $t->string('titolo', 160);
            $t->longText('testo')->nullable();
            $t->string('link', 500)->nullable();
            $t->unsignedInteger('ordine')->default(0);
            // Vuoto: bozza. Nel futuro: pubblicazione programmata.
            $t->dateTime('pubblicato_il')->nullable();
            $t->dateTime('annunciato_il')->nullable();
            $t->boolean('per_tutti')->default(true);
            $t->dateTime('scadenza')->nullable();
            $t->boolean('ritardi')->default(true);
            $t->boolean('da_consegnare')->default(true);
            $t->string('agenda', 12)->nullable();
            $t->json('griglia')->nullable();
            $t->json('quiz')->nullable();
            $t->timestamps();
            $t->index(['corso_id', 'tipo']);
            $t->index(['pubblicato_il', 'annunciato_il']);
        });
        Schema::create('corso_elemento_destinatari', function (Blueprint $t) {
            $t->id();
            $t->foreignId('elemento_id')->constrained('corso_elementi')->cascadeOnDelete();
            $t->foreignId('alunno_id')->nullable()->constrained('alunni')->cascadeOnDelete();
            $t->foreignId('gruppo_id')->nullable()->constrained('corso_gruppi')->cascadeOnDelete();
        });
        Schema::create('corso_consegne', function (Blueprint $t) {
            $t->id();
            $t->foreignId('elemento_id')->constrained('corso_elementi')->cascadeOnDelete();
            $t->foreignId('alunno_id')->constrained('alunni')->cascadeOnDelete();
            $t->string('stato', 12)->default('bozza');
            $t->longText('testo')->nullable();
            $t->unsignedSmallInteger('invii')->default(0);
            $t->dateTime('consegnata_il')->nullable();
            $t->boolean('in_ritardo')->default(false);
            // Il docente ha restituito il lavoro chiedendo di correggerlo e consegnarlo di nuovo.
            $t->boolean('rifare')->default(false);
            $t->unsignedSmallInteger('tentativi_extra')->default(0);
            $t->dateTime('restituita_il')->nullable();
            $t->string('voto', 5)->nullable();
            $t->text('giudizio')->nullable();
            $t->json('livelli')->nullable();
            $t->foreignId('voto_id')->nullable()->constrained('voti')->nullOnDelete();
            $t->timestamps();
            $t->unique(['elemento_id', 'alunno_id']);
            $t->index(['alunno_id', 'stato']);
        });
        // Senza elemento è una domanda dell'archivio del docente; nel quiz ne entra una copia.
        Schema::create('corso_domande', function (Blueprint $t) {
            $t->id();
            $t->foreignId('elemento_id')->nullable()->constrained('corso_elementi')->cascadeOnDelete();
            $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('materia_id')->nullable()->constrained('materie')->nullOnDelete();
            $t->boolean('condivisa')->default(false);
            $t->unsignedInteger('ordine')->default(0);
            $t->string('tipo', 12);
            $t->text('testo');
            $t->json('dati');
            $t->decimal('punti', 5, 2)->default(1);
            $t->text('spiegazione')->nullable();
            $t->timestamps();
        });
        Schema::create('corso_tentativi', function (Blueprint $t) {
            $t->id();
            $t->foreignId('elemento_id')->constrained('corso_elementi')->cascadeOnDelete();
            $t->foreignId('alunno_id')->constrained('alunni')->cascadeOnDelete();
            $t->unsignedSmallInteger('numero');
            $t->unsignedInteger('seme');
            $t->dateTime('iniziato_il');
            $t->dateTime('scade_il')->nullable();
            $t->dateTime('consegnato_il')->nullable();
            $t->json('risposte')->nullable();
            $t->json('punteggi')->nullable();
            $t->timestamps();
            $t->unique(['elemento_id', 'alunno_id', 'numero']);
            $t->index(['consegnato_il', 'scade_il']);
        });
        // L'impegno in agenda nato da un compito o da un quiz ne segue le modifiche.
        Schema::table('eventi_agenda', fn (Blueprint $t) => $t->foreignId('elemento_id')->nullable()->constrained('corso_elementi')->nullOnDelete());
    }

    public function down(): void
    {
        Schema::table('eventi_agenda', fn (Blueprint $t) => $t->dropConstrainedForeignId('elemento_id'));
        foreach (array_reverse(self::TABELLE) as $t) {
            Schema::dropIfExists($t);
        }
    }
};
