<?php

use App\Models\Modello;
use App\Support\TitolarioScuole;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Protocollo informatico, titolario, fascicoli e archivio documentale. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('protocollo_voci', function (Blueprint $t) {
            $t->id();
            $t->foreignId('genitore_id')->nullable()->constrained('protocollo_voci');
            $t->string('codice', 30)->unique();
            $t->string('nome');
            $t->unsignedTinyInteger('livello');
            $t->unsignedInteger('ordine')->default(0);
            $t->boolean('ufficiale')->default(false);
            $t->boolean('attiva')->default(true);
            $t->unsignedSmallInteger('conservazione')->nullable(); // anni; 9999 = senza limite
            $t->string('note', 500)->nullable();
            $t->timestamps();
        });

        // Un contatore per registro e anno: la riga si aggiorna nella stessa transazione della registrazione.
        Schema::create('protocollo_contatori', function (Blueprint $t) {
            $t->string('registro', 60);
            $t->unsignedSmallInteger('anno');
            $t->unsignedInteger('ultimo')->default(0);
            $t->primary(['registro', 'anno']);
        });

        Schema::create('protocollo_emergenze', function (Blueprint $t) {
            $t->id();
            $t->string('causa', 500);
            $t->string('autorizzazione', 300);
            $t->dateTime('dal');
            $t->dateTime('al')->nullable();
            $t->foreignId('autore_id')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });

        Schema::create('protocollo_registrazioni', function (Blueprint $t) {
            $t->id();
            $t->unsignedSmallInteger('anno');
            $t->unsignedInteger('numero');
            $t->dateTime('registrata_il')->index();
            $t->string('verso', 10);
            $t->text('oggetto');
            $t->string('tipo', 40)->nullable()->index();
            $t->string('tipo_documento', 100)->nullable();
            $t->string('mezzo', 30)->nullable();
            $t->string('mittente_protocollo', 100)->nullable();
            $t->date('mittente_data')->nullable();
            $t->dateTime('arrivata_il')->nullable();
            $t->string('differimento', 500)->nullable();
            $t->string('collocazione', 200)->nullable();
            $t->foreignId('voce_id')->nullable()->constrained('protocollo_voci');
            $t->unsignedSmallInteger('conservazione')->nullable();
            $t->boolean('riservata')->default(false);
            $t->date('riservata_fino')->nullable();
            $t->date('rispondere_entro')->nullable()->index();
            $t->dateTime('risposta_il')->nullable();
            $t->nullableMorphs('origine');
            $t->string('fase', 40)->nullable();
            $t->string('chiave', 64)->nullable()->unique();
            $t->foreignId('emergenza_id')->nullable()->constrained('protocollo_emergenze');
            $t->unsignedInteger('emergenza_numero')->nullable();
            $t->dateTime('emergenza_il')->nullable();
            $t->foreignId('autore_id')->nullable()->constrained('users')->nullOnDelete();
            $t->string('operatore', 150);
            $t->dateTime('annullata_il')->nullable();
            $t->foreignId('annullata_da')->nullable()->constrained('users')->nullOnDelete();
            $t->string('annullamento_operatore', 150)->nullable();
            $t->string('annullamento_motivo', 500)->nullable();
            $t->string('annullamento_provvedimento', 300)->nullable();
            $t->timestamps();
            $t->unique(['anno', 'numero']);
            $t->unique(['emergenza_id', 'emergenza_numero'], 'protocollo_emergenza_unica');
        });

        Schema::create('protocollo_documenti', function (Blueprint $t) {
            $t->id();
            $t->foreignId('registrazione_id')->constrained('protocollo_registrazioni');
            $t->boolean('principale')->default(false);
            $t->string('nome', 200);
            $t->string('mime', 120);
            $t->unsignedBigInteger('dimensione');
            $t->char('sha256', 64)->index();
            $t->string('percorso');
            $t->string('nota', 300)->nullable();
            $t->foreignId('autore_id')->nullable()->constrained('users')->nullOnDelete();
            $t->dateTime('inserito_il');
        });

        Schema::create('protocollo_corrispondenti', function (Blueprint $t) {
            $t->id();
            $t->string('tipo', 10)->default('ente');
            $t->string('nome', 200)->index();
            $t->string('codice', 40)->nullable();
            $t->string('email', 190)->nullable();
            $t->string('pec', 190)->nullable()->index();
            $t->string('indirizzo', 300)->nullable();
            $t->string('gruppo', 100)->nullable()->index();
            $t->boolean('attivo')->default(true);
            $t->timestamps();
        });

        // Mittenti e destinatari come risultano nel giorno della registrazione: la rubrica può cambiare, questi no.
        Schema::create('protocollo_soggetti', function (Blueprint $t) {
            $t->id();
            $t->foreignId('registrazione_id')->constrained('protocollo_registrazioni');
            $t->string('ruolo', 15);
            $t->string('tipo', 10)->default('ente');
            $t->string('nome', 200)->index();
            $t->string('recapito', 300)->nullable();
            $t->string('codice', 40)->nullable();
            $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('alunno_id')->nullable()->constrained('alunni')->nullOnDelete();
        });

        Schema::create('protocollo_collegamenti', function (Blueprint $t) {
            $t->id();
            $t->foreignId('registrazione_id')->constrained('protocollo_registrazioni');
            $t->foreignId('collegata_id')->constrained('protocollo_registrazioni');
            $t->string('tipo', 20)->default('collegata');
            $t->foreignId('autore_id')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->unique(['registrazione_id', 'collegata_id'], 'protocollo_collegamento_unico');
        });

        Schema::create('protocollo_assegnazioni', function (Blueprint $t) {
            $t->id();
            $t->foreignId('registrazione_id')->constrained('protocollo_registrazioni');
            $t->foreignId('user_id')->nullable()->constrained('users')->cascadeOnDelete();
            $t->string('ufficio', 100)->nullable()->index();
            $t->string('per', 15)->default('competenza');
            $t->string('nota', 500)->nullable();
            $t->foreignId('assegnata_da')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('presa_da')->nullable()->constrained('users')->nullOnDelete();
            $t->dateTime('presa_il')->nullable();
            $t->dateTime('conclusa_il')->nullable();
            $t->dateTime('tolta_il')->nullable();
            $t->timestamps();
        });

        // Solo aggiunte: ogni variazione conserva il valore di prima e quello di dopo.
        Schema::create('protocollo_variazioni', function (Blueprint $t) {
            $t->id();
            $t->foreignId('registrazione_id')->constrained('protocollo_registrazioni');
            $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->string('operatore', 150);
            $t->string('cosa', 60);
            $t->text('prima')->nullable();
            $t->text('dopo')->nullable();
            $t->dateTime('creata_il');
        });

        Schema::create('fascicoli', function (Blueprint $t) {
            $t->id();
            $t->foreignId('genitore_id')->nullable()->constrained('fascicoli');
            $t->string('tipo', 20)->index();
            $t->string('chiave', 100)->nullable()->unique();
            $t->nullableMorphs('soggetto');
            $t->foreignId('voce_id')->nullable()->constrained('protocollo_voci');
            $t->string('codice', 60)->unique();
            $t->string('oggetto', 250)->index();
            $t->string('descrizione', 1000)->nullable();
            $t->foreignId('responsabile_id')->nullable()->constrained('users')->nullOnDelete();
            $t->boolean('riservato')->default(false);
            $t->string('collocazione', 200)->nullable();
            $t->date('aperto_il');
            $t->date('chiuso_il')->nullable();
            $t->foreignId('autore_id')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });

        Schema::create('fascicolo_registrazione', function (Blueprint $t) {
            $t->id();
            $t->foreignId('fascicolo_id')->constrained('fascicoli');
            $t->foreignId('registrazione_id')->constrained('protocollo_registrazioni');
            $t->foreignId('autore_id')->nullable()->constrained('users')->nullOnDelete();
            $t->dateTime('inserita_il');
            $t->unique(['fascicolo_id', 'registrazione_id']);
        });

        // Documenti in attesa del numero: proposti dalle regole, posta caricata, protocolli automatici non riusciti.
        Schema::create('protocollo_attese', function (Blueprint $t) {
            $t->id();
            $t->string('tipo', 40)->index();
            $t->string('stato', 15)->default('attesa')->index();
            $t->string('verso', 10);
            $t->text('oggetto');
            $t->boolean('riservata')->default(false);
            $t->nullableMorphs('origine');
            $t->string('fase', 40)->nullable();
            $t->string('chiave', 64)->nullable()->unique();
            $t->longText('dati')->nullable(); // cifrati
            $t->string('errore', 500)->nullable();
            $t->unsignedTinyInteger('tentativi')->default(0);
            $t->string('motivo', 300)->nullable();
            $t->foreignId('registrazione_id')->nullable()->constrained('protocollo_registrazioni');
            $t->foreignId('autore_id')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });

        Schema::create('protocollo_regole', function (Blueprint $t) {
            $t->string('tipo', 40)->primary();
            $t->string('modo', 15);
            $t->foreignId('voce_id')->nullable()->constrained('protocollo_voci');
            $t->boolean('fascicola')->default(true);
            $t->boolean('riservata')->default(false);
            $t->timestamps();
        });

        Schema::create('protocollo_modelli', function (Blueprint $t) {
            $t->id();
            $t->string('nome', 120);
            $t->text('dati');
            $t->timestamps();
        });

        Schema::create('protocollo_giornalieri', function (Blueprint $t) {
            $t->id();
            $t->date('giorno')->unique();
            $t->unsignedInteger('primo')->nullable();
            $t->unsignedInteger('ultimo')->nullable();
            $t->unsignedInteger('quante')->default(0);
            $t->unsignedInteger('variazioni')->default(0);
            $t->string('percorso');
            $t->char('sha256', 64);
            $t->unsignedBigInteger('dimensione');
            $t->dateTime('creato_il');
        });

        Schema::create('protocollo_versamenti', function (Blueprint $t) {
            $t->id();
            $t->string('descrizione', 200);
            $t->date('dal');
            $t->date('al');
            $t->unsignedInteger('documenti')->default(0);
            $t->char('sha256', 64);
            $t->unsignedBigInteger('dimensione');
            $t->date('consegnato_il')->nullable();
            $t->string('rapporto', 200)->nullable();
            $t->foreignId('autore_id')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });

        TitolarioScuole::installa();
        Modello::installa(['manuale_protocollo']);
    }

    public function down(): void
    {
        foreach (['protocollo_versamenti', 'protocollo_giornalieri', 'protocollo_modelli', 'protocollo_regole', 'protocollo_attese', 'fascicolo_registrazione', 'fascicoli', 'protocollo_variazioni', 'protocollo_assegnazioni', 'protocollo_collegamenti', 'protocollo_soggetti', 'protocollo_corrispondenti', 'protocollo_documenti', 'protocollo_registrazioni', 'protocollo_emergenze', 'protocollo_contatori', 'protocollo_voci'] as $t) {
            Schema::dropIfExists($t);
        }
        DB::table('modelli')->where('tipo', 'manuale_protocollo')->delete();
    }
};
