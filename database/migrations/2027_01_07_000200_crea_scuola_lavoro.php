<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Vuoto: valgono le ore minime della legge per il tipo di indirizzo.
        Schema::table('indirizzi', fn (Blueprint $t) => $t->unsignedSmallInteger('ore_fsl')->nullable());

        Schema::create('fsl_strutture', function (Blueprint $t) {
            $t->id();
            $t->string('nome', 160);
            $t->string('tipo', 20)->default('impresa');
            $t->string('codice_fiscale', 16)->nullable();
            $t->string('sede', 200)->nullable();
            $t->string('settore', 120)->nullable();
            $t->string('rappresentante', 120)->nullable();
            $t->string('referente', 120)->nullable();
            $t->string('email', 160)->nullable();
            $t->string('telefono', 40)->nullable();
            $t->unsignedSmallInteger('posti')->nullable();
            $t->string('rischio', 10)->nullable();
            $t->string('note', 500)->nullable();
            $t->boolean('attiva')->default(true);
            $t->timestamps();
        });

        Schema::create('fsl_convenzioni', function (Blueprint $t) {
            $t->id();
            $t->foreignId('struttura_id')->constrained('fsl_strutture')->restrictOnDelete();
            $t->string('codice', 20)->unique();
            $t->date('dal');
            $t->date('al');
            $t->longText('testo')->nullable();
            // Impronta del testo stampato: compare su ogni pagina insieme al codice.
            $t->string('impronta', 64)->nullable();
            $t->dateTime('preparata_il')->nullable();
            $t->dateTime('chiusa_il')->nullable();
            $t->string('motivo', 200)->nullable();
            $t->string('avvisata', 12)->nullable();
            $t->foreignId('autore_id')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->index('al');
        });

        Schema::create('fsl_percorsi', function (Blueprint $t) {
            $t->id();
            $t->foreignId('alunno_id')->constrained('alunni')->cascadeOnDelete();
            $t->foreignId('convenzione_id')->constrained('fsl_convenzioni')->restrictOnDelete();
            $t->foreignId('tutor_id')->nullable()->constrained('docenti')->nullOnDelete();
            $t->string('codice', 20)->unique();
            $t->string('titolo', 160);
            $t->string('tutor_esterno', 120);
            $t->date('dal');
            $t->date('al');
            $t->unsignedSmallInteger('ore_previste');
            $t->string('orario', 200)->nullable();
            $t->text('attivita')->nullable();
            $t->longText('patto')->nullable();
            $t->string('livello', 12)->nullable();
            $t->text('relazione')->nullable();
            $t->unsignedTinyInteger('voto_studente')->nullable();
            $t->text('parere_studente')->nullable();
            $t->dateTime('chiuso_il')->nullable();
            $t->boolean('riconosciuto')->default(true);
            $t->foreignId('autore_id')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });

        Schema::create('fsl_giornate', function (Blueprint $t) {
            $t->id();
            $t->foreignId('percorso_id')->constrained('fsl_percorsi')->cascadeOnDelete();
            $t->date('data');
            $t->string('dalle', 5);
            $t->string('alle', 5);
            $t->unsignedSmallInteger('minuti');
            $t->string('attivita', 300)->nullable();
            $t->foreignId('autore_id')->nullable()->constrained('users')->nullOnDelete();
            $t->dateTime('convalidata_il')->nullable();
            $t->foreignId('convalidata_da')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->index(['percorso_id', 'data']);
        });

        // Scansioni e file firmati di convenzioni e percorsi: cifrati e riletti solo se l'impronta corrisponde.
        Schema::create('fsl_documenti', function (Blueprint $t) {
            $t->id();
            $t->morphs('soggetto');
            $t->string('tipo', 12);
            $t->string('nome', 200);
            $t->string('mime', 100);
            $t->unsignedInteger('dimensione');
            $t->string('percorso', 200);
            $t->string('sha256', 64);
            $t->string('firma', 10)->nullable();
            $t->string('originale', 200)->nullable();
            $t->foreignId('conforme_da')->nullable()->constrained('users')->nullOnDelete();
            $t->dateTime('conforme_il')->nullable();
            $t->dateTime('sostituito_il')->nullable();
            $t->foreignId('autore_id')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });

        // Monte ore diverso da quello dell'indirizzo per un singolo studente.
        Schema::create('fsl_obiettivi', function (Blueprint $t) {
            $t->id();
            $t->foreignId('alunno_id')->unique()->constrained('alunni')->cascadeOnDelete();
            $t->unsignedSmallInteger('ore');
            $t->string('motivo', 200);
            $t->foreignId('autore_id')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });

        Schema::table('attivita_extra', function (Blueprint $t) {
            $t->string('fsl_modo', 10)->nullable();
            $t->unsignedSmallInteger('fsl_ore')->nullable();
            $t->dateTime('fsl_confermata_il')->nullable();
            $t->foreignId('fsl_confermata_da')->nullable()->constrained('users')->nullOnDelete();
        });
        Schema::table('attivita_alunno', fn (Blueprint $t) => $t->boolean('fsl_confermato')->default(false));

        Schema::table('formazione_lavoro', function (Blueprint $t) {
            $t->string('tipo', 12)->default('interna');
            $t->unsignedInteger('minuti')->default(0);
            $t->foreignId('classe_id')->nullable()->constrained('classi')->nullOnDelete();
            $t->boolean('nel_triennio')->default(true);
            $t->foreignId('attivita_id')->nullable()->constrained('attivita_extra')->cascadeOnDelete();
            $t->foreignId('percorso_id')->nullable()->unique()->constrained('fsl_percorsi')->cascadeOnDelete();
            $t->string('note', 200)->nullable();
            $t->unique(['attivita_id', 'alunno_id']);
        });
        $this->converti();
        Schema::table('formazione_lavoro', fn (Blueprint $t) => $t->dropColumn('ore'));
    }

    /** Le ore già registrate restano: si aggiungono minuti, tipo e classe frequentata in quel periodo. */
    private function converti(): void
    {
        foreach (DB::table('formazione_lavoro')->orderBy('id')->get() as $r) {
            $y = (int) substr($r->dal, 0, 4) - ((int) substr($r->dal, 5, 2) < 9 ? 1 : 0);
            $c = DB::table('iscrizioni')->join('classi', 'classi.id', '=', 'iscrizioni.classe_id')->join('anni_scolastici', 'anni_scolastici.id', '=', 'classi.anno_scolastico_id')
                ->where('iscrizioni.alunno_id', $r->alunno_id)->whereBetween('anni_scolastici.inizio', ["$y-08-01", ($y + 1).'-07-31'])
                ->orderByRaw('case when iscrizioni.dal <= ? then 0 else 1 end', [substr($r->dal, 0, 10)])->orderByDesc('iscrizioni.dal')->first(['classi.id', 'classi.anno', 'classi.ordine', 'classi.indirizzo_id']);
            $ore = $c?->indirizzo_id ? DB::table('indirizzi')->where('id', $c->indirizzo_id)->value('ore') : null;
            $durata = $ore ? count(explode(' ', $ore)) : 5;
            DB::table('formazione_lavoro')->where('id', $r->id)->update([
                'minuti' => $r->ore * 60, 'tipo' => trim((string) $r->ente) === '' ? 'interna' : 'struttura', 'classe_id' => $c?->id,
                'nel_triennio' => ! $c || ($c->ordine === 'secondo_grado' && $c->anno >= $durata - 2),
            ]);
        }
    }

    public function down(): void
    {
        Schema::table('formazione_lavoro', fn (Blueprint $t) => $t->unsignedSmallInteger('ore')->default(0));
        DB::table('formazione_lavoro')->update(['ore' => DB::raw('round(minuti / 60.0)')]);
        Schema::table('formazione_lavoro', function (Blueprint $t) {
            $t->dropForeign(['attivita_id']);
            $t->dropForeign(['percorso_id']);
            $t->dropForeign(['classe_id']);
            $t->dropUnique(['attivita_id', 'alunno_id']);
            $t->dropUnique(['percorso_id']);
            $t->dropColumn(['tipo', 'minuti', 'classe_id', 'nel_triennio', 'attivita_id', 'percorso_id', 'note']);
        });
        Schema::table('attivita_alunno', fn (Blueprint $t) => $t->dropColumn('fsl_confermato'));
        Schema::table('attivita_extra', function (Blueprint $t) {
            $t->dropForeign(['fsl_confermata_da']);
            $t->dropColumn(['fsl_modo', 'fsl_ore', 'fsl_confermata_il', 'fsl_confermata_da']);
        });
        foreach (['fsl_obiettivi', 'fsl_documenti', 'fsl_giornate', 'fsl_percorsi', 'fsl_convenzioni', 'fsl_strutture'] as $t) {
            Schema::dropIfExists($t);
        }
        Schema::table('indirizzi', fn (Blueprint $t) => $t->dropColumn('ore_fsl'));
    }
};
