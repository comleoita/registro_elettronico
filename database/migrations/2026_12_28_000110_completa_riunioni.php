<?php

use App\Models\MessaggioRiunione;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('riunioni_tipi', fn (Blueprint $t) => $t->boolean('scrutinio')->default(false));
        Schema::table('riunioni', function (Blueprint $t) {
            $t->foreignId('periodo_id')->nullable()->constrained('periodi')->nullOnDelete();
            $t->string('collegamento_password', 60)->nullable();
            $t->dateTime('live_il')->nullable();
            $t->dateTime('live_fine')->nullable();
            // Documenti da firmare oltre al verbale e opzioni della stampa.
            $t->json('documenti_firma')->nullable();
            $t->json('stampa')->nullable();
        });
        Schema::table('riunione_partecipanti', fn (Blueprint $t) => $t->string('firma_prevista', 20)->nullable());
        // Una riga per ogni documento firmato: il partecipante ha finito quando li ha firmati tutti.
        Schema::create('riunione_firme', function (Blueprint $t) {
            $t->id();
            $t->foreignId('partecipante_id')->constrained('riunione_partecipanti')->cascadeOnDelete();
            $t->string('documento', 40);
            $t->string('tipo', 20);
            $t->string('impronta', 64);
            $t->dateTime('firmata_il');
            $t->unique(['partecipante_id', 'documento']);
        });
        Schema::create('riunioni_messaggi', function (Blueprint $t) {
            $t->id();
            $t->string('nome', 100);
            $t->string('oggetto', 150);
            $t->string('testo', 480);
            $t->timestamps();
        });
        // "online": ognuno vota dal registro. "presidente": chi presiede registra i voti espressi in aula.
        Schema::table('votazioni', fn (Blueprint $t) => $t->string('modo', 12)->default('online'));
        // Senza modelli: in un'installazione da zero ricordano le colonne lette dalle migrazioni precedenti.
        DB::table('riunioni_tipi')->insert(['nome' => 'Scrutinio', 'di_sistema' => true, 'ambito' => 'classe', 'gruppi' => json_encode(['classe_docenti']), 'con_dirigente' => true, 'scrutinio' => true, 'odg' => "Andamento della classe\nOperazioni di scrutinio", 'created_at' => now(), 'updated_at' => now()]);
        MessaggioRiunione::withoutEvents(fn () => MessaggioRiunione::create(['nome' => 'Convocazione standard', 'oggetto' => 'Convocazione: [titolo]', 'testo' => 'È convocata la riunione "[titolo]" il [data], ore [orario], [luogo]. Nel registro trovi l\'ordine del giorno.']));
    }

    public function down(): void
    {
        DB::table('riunioni_tipi')->where('scrutinio', true)->whereNotIn('id', DB::table('riunioni')->select('tipo_id'))->delete();
        Schema::table('votazioni', fn (Blueprint $t) => $t->dropColumn('modo'));
        Schema::dropIfExists('riunioni_messaggi');
        Schema::dropIfExists('riunione_firme');
        Schema::table('riunione_partecipanti', fn (Blueprint $t) => $t->dropColumn('firma_prevista'));
        Schema::table('riunioni', function (Blueprint $t) {
            $t->dropConstrainedForeignId('periodo_id');
            $t->dropColumn(['collegamento_password', 'live_il', 'live_fine', 'documenti_firma', 'stampa']);
        });
        Schema::table('riunioni_tipi', fn (Blueprint $t) => $t->dropColumn('scrutinio'));
    }
};
