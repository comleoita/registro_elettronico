<?php

use App\Models\Modello;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Elezioni degli organi collegiali. Chi ha votato e che cosa ha votato stanno in tabelle senza alcun legame tra loro. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('elezioni', function (Blueprint $t) {
            $t->id();
            $t->foreignId('anno_scolastico_id')->constrained('anni_scolastici');
            $t->string('tipo', 20);
            $t->string('titolo', 150);
            $t->boolean('suppletiva')->default(false);
            $t->string('stato', 20)->default('bozza')->index();
            $t->dateTime('apre');
            $t->dateTime('chiude');
            $t->dateTime('liste_dal')->nullable();
            $t->dateTime('liste_fino')->nullable();
            $t->string('regolamento', 300)->nullable();
            $t->timestamp('indetta_il')->nullable();
            $t->timestamp('manifesto_il')->nullable();
            $t->timestamp('aperta_il')->nullable();
            $t->timestamp('scrutinata_il')->nullable();
            $t->foreignId('scrutinata_da')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('proclamata_il')->nullable();
            $t->timestamp('schede_eliminate_il')->nullable();
            $t->string('motivo_annullamento', 300)->nullable();
            $t->text('osservazioni')->nullable();
            $t->longText('verbale')->nullable();
            $t->text('chiave_pubblica')->nullable();
            $t->text('chiave_segreta')->nullable();
            $t->foreignId('autore_id')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });
        Schema::create('elezioni_collegi', function (Blueprint $t) {
            $t->id();
            $t->foreignId('elezione_id')->constrained('elezioni')->cascadeOnDelete();
            $t->string('componente', 20);
            $t->foreignId('classe_id')->nullable()->constrained('classi')->cascadeOnDelete();
            $t->string('modo', 20);
            $t->unsignedTinyInteger('seggi');
            $t->unsignedTinyInteger('preferenze');
            $t->unsignedInteger('aventi')->nullable();
            $t->unsignedInteger('votanti')->nullable();
            $t->unsignedInteger('schede')->nullable();
            $t->unsignedInteger('bianche')->nullable();
            $t->unsignedInteger('nulle')->nullable();
            $t->json('esito')->nullable();
            $t->unique(['elezione_id', 'componente', 'classe_id']);
        });
        Schema::create('elezioni_elettori', function (Blueprint $t) {
            $t->id();
            $t->foreignId('collegio_id')->constrained('elezioni_collegi')->cascadeOnDelete();
            $t->string('chiave', 40);
            $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->string('nome', 150);
            $t->string('nota', 150)->nullable();
            $t->boolean('aggiunto')->default(false);
            $t->string('escluso', 200)->nullable();
            $t->string('codice', 64)->nullable()->unique();
            // Solo sì o no: nessuna data, così non si può confrontare con altro.
            $t->boolean('ha_votato')->default(false);
            $t->unique(['collegio_id', 'chiave']);
        });
        Schema::create('elezioni_liste', function (Blueprint $t) {
            $t->id();
            $t->foreignId('collegio_id')->constrained('elezioni_collegi')->cascadeOnDelete();
            $t->unsignedTinyInteger('numero')->nullable();
            $t->string('motto', 120);
            $t->string('stato', 20)->default('raccolta');
            $t->unsignedInteger('firme_carta')->default(0);
            $t->string('motivo', 300)->nullable();
            $t->timestamp('presentata_il')->nullable();
            $t->foreignId('autore_id')->nullable()->constrained('users')->nullOnDelete();
            $t->unsignedInteger('voti')->nullable();
            $t->unsignedTinyInteger('posti')->nullable();
            $t->timestamps();
        });
        Schema::create('elezioni_firme', function (Blueprint $t) {
            $t->id();
            $t->foreignId('lista_id')->constrained('elezioni_liste')->cascadeOnDelete();
            $t->foreignId('collegio_id')->constrained('elezioni_collegi')->cascadeOnDelete();
            $t->foreignId('elettore_id')->constrained('elezioni_elettori')->cascadeOnDelete();
            // Nessun elettore può firmare più di una lista.
            $t->unique(['collegio_id', 'elettore_id']);
        });
        Schema::create('elezioni_candidati', function (Blueprint $t) {
            $t->id();
            $t->foreignId('collegio_id')->constrained('elezioni_collegi')->cascadeOnDelete();
            $t->foreignId('lista_id')->nullable()->constrained('elezioni_liste')->cascadeOnDelete();
            $t->foreignId('elettore_id')->constrained('elezioni_elettori')->cascadeOnDelete();
            $t->unsignedTinyInteger('ordine')->default(0);
            $t->string('stato', 20)->default('invitato');
            $t->unsignedInteger('voti')->nullable();
            $t->unsignedInteger('posizione')->nullable();
            $t->boolean('eletto')->default(false);
            // Nessun candidato può stare in più liste.
            $t->unique(['collegio_id', 'elettore_id']);
        });
        Schema::create('elezioni_commissione', function (Blueprint $t) {
            $t->id();
            $t->foreignId('elezione_id')->constrained('elezioni')->cascadeOnDelete();
            $t->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $t->string('ruolo', 20)->default('membro');
            $t->unique(['elezione_id', 'user_id']);
        });
        Schema::create('elezioni_nomine', function (Blueprint $t) {
            $t->id();
            $t->foreignId('collegio_id')->constrained('elezioni_collegi')->cascadeOnDelete();
            $t->foreignId('candidato_id')->constrained('elezioni_candidati')->cascadeOnDelete();
            $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->string('nome', 150);
            $t->string('stato', 20)->default('in_carica');
            $t->date('dal');
            $t->date('al')->nullable();
            $t->string('motivo', 200)->nullable();
            $t->foreignId('al_posto_di_id')->nullable()->constrained('elezioni_nomine')->nullOnDelete();
            $t->longText('decreto');
            $t->timestamps();
        });

        // Urna: identificativo casuale, nessuna data e nessun numero d'ordine. In SQLite anche il numero di riga nascosto
        // direbbe l'ordine di arrivo: "WITHOUT ROWID" lo toglie e le righe restano ordinate per identificativo casuale.
        if (DB::getDriverName() === 'sqlite') {
            DB::statement('CREATE TABLE elezioni_schede (id varchar(32) NOT NULL PRIMARY KEY, collegio_id integer NOT NULL, busta text NOT NULL, FOREIGN KEY (collegio_id) REFERENCES elezioni_collegi(id) ON DELETE CASCADE) WITHOUT ROWID');
            DB::statement('CREATE INDEX elezioni_schede_collegio_id_index ON elezioni_schede (collegio_id)');
        } else {
            Schema::create('elezioni_schede', function (Blueprint $t) {
                $t->char('id', 32)->primary();
                $t->foreignId('collegio_id')->constrained('elezioni_collegi')->cascadeOnDelete();
                $t->text('busta');
            });
        }
        Modello::installa(['manifesto_elezione', 'verbale_elezione', 'decreto_elezione', 'manifesto_eletti']);
    }

    public function down(): void
    {
        foreach (['schede', 'nomine', 'commissione', 'candidati', 'firme', 'liste', 'elettori', 'collegi'] as $t) {
            Schema::dropIfExists("elezioni_$t");
        }
        Schema::dropIfExists('elezioni');
        DB::table('modelli')->whereIn('tipo', ['manifesto_elezione', 'verbale_elezione', 'decreto_elezione', 'manifesto_eletti'])->delete();
    }
};
