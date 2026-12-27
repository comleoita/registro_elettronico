<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('libri', function (Blueprint $t) {
            $t->id();
            $t->string('isbn', 13)->nullable()->unique(); // manca solo per dispense e materiali della scuola
            $t->string('titolo', 300);
            $t->string('sottotitolo', 300)->nullable();
            $t->string('autori', 300)->nullable();
            $t->string('volume', 20)->nullable();
            $t->string('editore', 150)->nullable();
            $t->decimal('prezzo', 8, 2)->nullable();
            $t->string('versione', 20)->nullable(); // vedi Libro::VERSIONI
            $t->string('copertina')->nullable();
            $t->string('copertina_fonte', 20)->nullable();
            $t->timestamp('copertina_cercata_il')->nullable();
            $t->foreignId('creato_da')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });
        // Libri adottati nelle scuole della regione: serve solo a trovare un titolo senza ricopiarne i dati.
        Schema::create('libri_repertorio', function (Blueprint $t) {
            $t->string('isbn', 13)->primary();
            $t->string('titolo', 300)->index();
            $t->string('sottotitolo', 300)->nullable();
            $t->string('autori', 300)->nullable();
            $t->string('volume', 20)->nullable();
            $t->string('editore', 150)->nullable();
            $t->decimal('prezzo', 8, 2)->nullable();
            $t->unsignedInteger('adozioni')->default(0);
        });
        // Un elenco per classe e anno. La classe si riconosce da anno di corso e sezione: a maggio quella dell'anno dopo non esiste ancora.
        Schema::create('libri_elenchi', function (Blueprint $t) {
            $t->id();
            $t->unsignedSmallInteger('anno_inizio');
            $t->string('ordine', 20);
            $t->unsignedTinyInteger('anno');
            $t->string('sezione', 20);
            $t->foreignId('indirizzo_id')->nullable()->constrained('indirizzi')->nullOnDelete();
            $t->string('indirizzo', 200)->nullable();
            $t->json('gruppi')->nullable(); // classe articolata: nome e indirizzo di ogni gruppo
            $t->foreignId('consiglio_id')->nullable()->constrained('classi')->nullOnDelete(); // classe il cui consiglio propone
            $t->string('stato', 20)->default('proposta');
            $t->decimal('tetto', 8, 2)->nullable(); // solo se la scuola ne indica uno diverso dalla tabella
            $t->text('motivazione')->nullable();
            $t->foreignId('riunione_id')->nullable()->constrained('riunioni')->nullOnDelete();
            $t->date('deliberato_il')->nullable();
            $t->string('delibera', 40)->nullable();
            $t->date('approvato_il')->nullable();
            $t->string('approvazione', 40)->nullable();
            $t->string('origine', 20)->nullable();
            $t->timestamps();
            $t->unique(['anno_inizio', 'ordine', 'anno', 'sezione']);
        });
        Schema::create('libri_adozioni', function (Blueprint $t) {
            $t->id();
            $t->foreignId('elenco_id')->constrained('libri_elenchi')->cascadeOnDelete();
            $t->foreignId('libro_id')->constrained('libri')->restrictOnDelete();
            $t->foreignId('materia_id')->nullable()->constrained('materie')->nullOnDelete();
            $t->string('disciplina', 150);
            $t->string('gruppo', 60)->nullable();
            $t->decimal('prezzo', 8, 2)->nullable(); // quello del momento dell'adozione
            $t->boolean('nuova')->default(false);
            $t->boolean('da_acquistare')->default(true);
            $t->boolean('consigliato')->default(false);
            $t->text('relazione')->nullable();
            $t->foreignId('proposto_da')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->index(['elenco_id', 'libro_id']);
        });
        Schema::create('libri_tetti', function (Blueprint $t) {
            $t->id();
            $t->unsignedSmallInteger('anno_inizio');
            $t->string('percorso', 30);
            $t->unsignedTinyInteger('anno');
            $t->decimal('importo', 8, 2)->nullable();
            $t->unique(['anno_inizio', 'percorso', 'anno']);
        });

        // I siti già creati ricevono la nuova voce di menu; quelli nuovi la prendono dalla configurazione.
        if ($didattica = DB::table('sito_menu')->where('chiave', 'didattica')->whereNull('genitore_id')->value('id')) {
            $riga = ['genitore_id' => $didattica, 'chiave' => 'libri', 'nome' => 'Libri di testo', 'url' => 'didattica/libri-di-testo', 'visibile' => true, 'ordine' => 1 + (int) DB::table('sito_menu')->where('genitore_id', $didattica)->max('ordine')];
            DB::table('sito_menu')->insert($riga + (Schema::hasColumn('sito_menu', 'created_at') ? ['created_at' => now(), 'updated_at' => now()] : []));
        }
    }

    public function down(): void
    {
        DB::table('sito_menu')->where('chiave', 'libri')->delete();
        foreach (['libri_tetti', 'libri_adozioni', 'libri_elenchi', 'libri_repertorio', 'libri'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
