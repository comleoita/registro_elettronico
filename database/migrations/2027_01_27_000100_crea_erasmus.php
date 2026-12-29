<?php

use App\Models\Modello;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Progetti Erasmus+ ed eTwinning: partner, mobilità, selezioni, partecipanti, conti, scadenze e documenti. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('erasmus_progetti', function (Blueprint $t) {
            $t->id();
            $t->string('tipo', 20);
            $t->string('titolo', 200);
            $t->string('codice', 60)->nullable();
            $t->string('cup', 20)->nullable();
            $t->string('stato', 20)->default('idea');
            $t->date('inizio')->nullable();
            $t->date('fine')->nullable();
            $t->decimal('contributo', 12, 2)->nullable();
            $t->text('descrizione')->nullable();
            $t->text('obiettivi')->nullable();
            $t->string('twinspace', 300)->nullable();
            $t->json('autovalutazione')->nullable();
            $t->unsignedBigInteger('minisito_id')->nullable()->index();
            $t->foreignId('referente_id')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('autore_id')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });
        Schema::create('erasmus_squadra', function (Blueprint $t) {
            $t->id();
            $t->foreignId('progetto_id')->constrained('erasmus_progetti')->cascadeOnDelete();
            $t->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $t->string('ruolo', 15);
            $t->unique(['progetto_id', 'user_id', 'ruolo']);
        });
        Schema::create('erasmus_partner', function (Blueprint $t) {
            $t->id();
            $t->foreignId('progetto_id')->constrained('erasmus_progetti')->cascadeOnDelete();
            $t->string('nome', 200);
            $t->string('ruolo', 20)->default('ospitante');
            $t->string('paese', 2);
            $t->string('citta', 120)->nullable();
            $t->string('oid', 20)->nullable();
            $t->string('referente', 160)->nullable();
            $t->string('email', 160)->nullable();
            $t->string('telefono', 40)->nullable();
            $t->timestamps();
        });
        Schema::create('erasmus_mobilita', function (Blueprint $t) {
            $t->id();
            $t->foreignId('progetto_id')->constrained('erasmus_progetti')->cascadeOnDelete();
            $t->foreignId('partner_id')->nullable()->constrained('erasmus_partner')->nullOnDelete();
            $t->string('tipo', 20);
            $t->string('titolo', 200);
            $t->string('stato', 15)->default('programmata');
            $t->string('paese', 2);
            $t->string('citta', 120)->nullable();
            $t->date('dal');
            $t->date('al');
            $t->date('partenza');
            $t->date('rientro');
            $t->string('distanza', 10)->nullable();
            $t->boolean('verde')->default(false);
            $t->unsignedSmallInteger('giorni_corso')->nullable();
            $t->text('obiettivi')->nullable();
            $t->string('polizza', 200)->nullable();
            $t->timestamp('confermata_il')->nullable();
            $t->timestamps();
        });
        Schema::create('erasmus_avvisi', function (Blueprint $t) {
            $t->id();
            $t->foreignId('progetto_id')->constrained('erasmus_progetti')->cascadeOnDelete();
            $t->foreignId('mobilita_id')->nullable()->constrained('erasmus_mobilita')->nullOnDelete();
            $t->string('destinatari', 15);
            $t->json('classi')->nullable();
            $t->string('titolo', 200);
            $t->longText('testo');
            $t->unsignedSmallInteger('posti');
            $t->json('criteri');
            $t->decimal('soglia', 6, 2)->default(0);
            $t->date('scade_il');
            $t->unsignedSmallInteger('reclami_giorni')->default(5);
            $t->timestamp('pubblicato_il')->nullable();
            $t->timestamp('graduatoria_il')->nullable();
            $t->timestamp('definitiva_il')->nullable();
            $t->foreignId('autore_id')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });
        Schema::create('erasmus_candidature', function (Blueprint $t) {
            $t->id();
            $t->foreignId('avviso_id')->constrained('erasmus_avvisi')->cascadeOnDelete();
            $t->foreignId('alunno_id')->nullable()->constrained('alunni')->cascadeOnDelete();
            $t->foreignId('user_id')->nullable()->constrained('users')->cascadeOnDelete();
            $t->string('codice', 12);
            $t->text('motivazione');
            $t->string('lingue', 300)->nullable();
            $t->text('titoli')->nullable();
            $t->text('esigenze')->nullable();
            $t->foreignId('inviata_da')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('confermata_il')->nullable();
            $t->foreignId('confermata_da')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('ritirata_il')->nullable();
            $t->json('punti')->nullable();
            $t->decimal('totale', 6, 2)->nullable();
            $t->unsignedSmallInteger('precedenza')->nullable();
            $t->string('nota', 500)->nullable();
            $t->boolean('esclusa')->default(false);
            $t->string('esito', 12)->nullable();
            $t->unsignedSmallInteger('posizione')->nullable();
            $t->timestamps();
            $t->unique(['avviso_id', 'alunno_id']);
            $t->unique(['avviso_id', 'user_id']);
        });
        Schema::create('erasmus_partecipanti', function (Blueprint $t) {
            $t->id();
            $t->foreignId('mobilita_id')->constrained('erasmus_mobilita')->cascadeOnDelete();
            $t->foreignId('alunno_id')->nullable()->constrained('alunni')->cascadeOnDelete();
            $t->foreignId('user_id')->nullable()->constrained('users')->cascadeOnDelete();
            $t->string('nome', 160)->nullable();
            $t->string('ente', 200)->nullable();
            $t->string('ruolo', 15)->default('partecipante');
            $t->foreignId('candidatura_id')->nullable()->constrained('erasmus_candidature')->nullOnDelete();
            $t->boolean('minori_opportunita')->default(false);
            $t->boolean('lingua')->default(false);
            $t->foreignId('tutor_id')->nullable()->constrained('users')->nullOnDelete();
            $t->string('tutor_ospitante', 160)->nullable();
            // Dati per il viaggio, cifrati: li scrive chi parte o la sua famiglia.
            $t->text('viaggio')->nullable();
            $t->date('documento_scade')->nullable();
            $t->boolean('tessera')->default(false);
            $t->boolean('autorizzato')->nullable();
            $t->timestamp('risposta_il')->nullable();
            $t->foreignId('risposta_da')->nullable()->constrained('users')->nullOnDelete();
            $t->boolean('immagini')->default(false);
            $t->text('risultati')->nullable();
            $t->text('attivita')->nullable();
            $t->text('valutazione')->nullable();
            $t->text('riconoscimento')->nullable();
            $t->decimal('ore_fsl', 6, 2)->nullable();
            $t->text('relazione')->nullable();
            $t->date('rapporto_il')->nullable();
            $t->boolean('presente')->nullable();
            $t->timestamps();
            $t->unique(['mobilita_id', 'alunno_id']);
            $t->unique(['mobilita_id', 'user_id']);
        });
        // Accordi, programmi, attestati: testo modificabile finché non si emette.
        Schema::create('erasmus_atti', function (Blueprint $t) {
            $t->id();
            $t->morphs('soggetto');
            $t->string('tipo', 20);
            $t->string('codice', 20)->unique();
            $t->longText('testo');
            $t->unsignedBigInteger('modello_id')->nullable()->index();
            $t->timestamp('emesso_il')->nullable();
            $t->foreignId('autore_id')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->unique(['soggetto_type', 'soggetto_id', 'tipo']);
        });
        Schema::create('erasmus_documenti', function (Blueprint $t) {
            $t->id();
            $t->morphs('soggetto');
            $t->string('tipo', 20);
            $t->string('nome', 200);
            $t->string('mime', 100);
            $t->unsignedBigInteger('dimensione');
            $t->string('percorso', 200);
            $t->string('sha256', 64);
            $t->foreignId('autore_id')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });
        Schema::create('erasmus_spese', function (Blueprint $t) {
            $t->id();
            $t->foreignId('progetto_id')->constrained('erasmus_progetti')->cascadeOnDelete();
            $t->foreignId('mobilita_id')->nullable()->constrained('erasmus_mobilita')->nullOnDelete();
            $t->string('voce', 15);
            $t->string('descrizione', 200);
            $t->string('beneficiario', 160)->nullable();
            $t->string('documento', 120)->nullable();
            $t->date('data');
            $t->decimal('importo', 10, 2);
            $t->foreignId('autore_id')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });
        Schema::create('erasmus_scadenze', function (Blueprint $t) {
            $t->id();
            $t->foreignId('progetto_id')->constrained('erasmus_progetti')->cascadeOnDelete();
            $t->string('titolo', 200);
            $t->string('nota', 500)->nullable();
            $t->date('scade_il')->nullable();
            $t->foreignId('responsabile_id')->nullable()->constrained('users')->nullOnDelete();
            $t->date('fatta_il')->nullable();
            $t->string('estremi', 200)->nullable();
            $t->string('avvisata', 10)->nullable();
            $t->unsignedSmallInteger('ordine')->default(0);
            $t->timestamps();
        });
        // eTwinning: docenti registrati, studenti nel TwinSpace, riconoscimenti.
        Schema::create('etwinning_docenti', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->unique()->constrained('users')->cascadeOnDelete();
            $t->date('dal');
            $t->boolean('attivo')->default(true);
            $t->timestamps();
        });
        Schema::create('etwinning_alunni', function (Blueprint $t) {
            $t->id();
            $t->foreignId('progetto_id')->constrained('erasmus_progetti')->cascadeOnDelete();
            $t->foreignId('alunno_id')->constrained('alunni')->cascadeOnDelete();
            $t->boolean('consenso')->nullable();
            $t->boolean('immagini')->default(false);
            $t->timestamp('risposta_il')->nullable();
            $t->foreignId('risposta_da')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->unique(['progetto_id', 'alunno_id']);
        });
        Schema::create('etwinning_riconoscimenti', function (Blueprint $t) {
            $t->id();
            $t->foreignId('progetto_id')->nullable()->constrained('erasmus_progetti')->nullOnDelete();
            $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->string('tipo', 15);
            $t->string('stato', 15);
            $t->date('data');
            $t->string('nota', 300)->nullable();
            $t->timestamps();
        });
        // Chi è in mobilità non risulta assente e le ore dei docenti si coprono.
        Schema::table('periodi_estero', fn (Blueprint $t) => $t->foreignId('mobilita_id')->nullable()->constrained('erasmus_mobilita')->cascadeOnDelete());
        Schema::table('assenze_docenti', fn (Blueprint $t) => $t->foreignId('mobilita_id')->nullable()->constrained('erasmus_mobilita')->cascadeOnDelete());
        if (Schema::hasTable('modelli')) {
            Modello::installa(['avviso_erasmus', 'accordo_erasmus', 'contratto_erasmus', 'programma_erasmus', 'risultati_erasmus', 'attestato_erasmus', 'incarico_erasmus']);
        }
    }

    public function down(): void
    {
        foreach (['periodi_estero', 'assenze_docenti'] as $tabella) {
            Schema::table($tabella, fn (Blueprint $t) => $t->dropConstrainedForeignId('mobilita_id'));
        }
        foreach (['etwinning_riconoscimenti', 'etwinning_alunni', 'etwinning_docenti', 'erasmus_scadenze', 'erasmus_spese', 'erasmus_documenti', 'erasmus_atti', 'erasmus_partecipanti', 'erasmus_candidature', 'erasmus_avvisi', 'erasmus_mobilita', 'erasmus_partner', 'erasmus_squadra', 'erasmus_progetti'] as $tabella) {
            Schema::dropIfExists($tabella);
        }
        DB::table('modelli')->whereIn('tipo', ['avviso_erasmus', 'accordo_erasmus', 'contratto_erasmus', 'programma_erasmus', 'risultati_erasmus', 'attestato_erasmus', 'incarico_erasmus'])->delete();
    }
};
