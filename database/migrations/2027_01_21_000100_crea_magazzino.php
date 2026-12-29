<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Materiale di consumo con movimenti e richieste, beni durevoli di poco valore e loro affidamenti. Niente dipende dall'anno scolastico. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('magazzino_articoli', function (Blueprint $t) {
            $t->id();
            $t->string('nome', 150);
            $t->string('categoria', 60)->nullable()->index();
            $t->string('unita', 30)->default('pezzi');
            $t->integer('scorta_minima')->default(0);
            $t->integer('giacenza')->default(0); // la cambia solo il servizio Magazzino, insieme al movimento
            $t->string('posto', 100)->nullable();
            $t->string('codice_barre', 64)->nullable()->unique();
            $t->boolean('richiedibile')->default(true);
            $t->boolean('attivo')->default(true);
            $t->timestamps();
        });
        Schema::create('magazzino_richieste', function (Blueprint $t) {
            $t->id();
            $t->foreignId('autore_id')->nullable()->constrained('users')->nullOnDelete();
            $t->string('richiedente', 150);
            $t->foreignId('classe_id')->nullable()->constrained('classi')->nullOnDelete();
            $t->foreignId('aula_id')->nullable()->constrained('aule')->nullOnDelete();
            $t->string('destinazione', 200)->nullable(); // nomi di classe e aula al momento della richiesta
            $t->string('note', 500)->nullable();
            $t->string('stato', 12)->default('inviata')->index();
            $t->foreignId('decisa_da_id')->nullable()->constrained('users')->nullOnDelete();
            $t->dateTime('decisa_il')->nullable();
            $t->string('risposta', 500)->nullable();
            $t->foreignId('consegnata_da_id')->nullable()->constrained('users')->nullOnDelete();
            $t->dateTime('consegnata_il')->nullable();
            $t->timestamps();
        });
        Schema::create('magazzino_richieste_righe', function (Blueprint $t) {
            $t->id();
            $t->foreignId('richiesta_id')->constrained('magazzino_richieste')->cascadeOnDelete();
            $t->foreignId('articolo_id')->constrained('magazzino_articoli')->restrictOnDelete();
            $t->integer('chiesti');
            $t->integer('approvati')->nullable();
            $t->unique(['richiesta_id', 'articolo_id'], 'mag_righe_unica');
        });
        Schema::create('magazzino_movimenti', function (Blueprint $t) {
            $t->id();
            $t->foreignId('articolo_id')->constrained('magazzino_articoli')->restrictOnDelete();
            $t->string('tipo', 12);
            $t->integer('quantita'); // con il segno: positiva se entra
            $t->integer('saldo'); // giacenza dopo il movimento
            $t->string('fornitore', 150)->nullable();
            $t->string('documento', 100)->nullable();
            $t->decimal('prezzo', 10, 2)->nullable(); // di una unità
            $t->string('motivo', 200)->nullable();
            $t->foreignId('richiesta_id')->nullable()->constrained('magazzino_richieste')->restrictOnDelete();
            $t->foreignId('annulla_id')->nullable()->unique()->constrained('magazzino_movimenti')->restrictOnDelete();
            $t->foreignId('autore_id')->nullable()->constrained('users')->nullOnDelete();
            $t->string('operatore', 150);
            $t->dateTime('created_at')->index();
        });
        Schema::create('magazzino_beni', function (Blueprint $t) {
            $t->id();
            $t->unsignedInteger('numero')->unique();
            $t->string('nome', 150);
            $t->string('categoria', 60)->nullable()->index();
            $t->string('seriale', 100)->nullable()->index();
            $t->foreignId('aula_id')->nullable()->constrained('aule')->nullOnDelete();
            $t->string('posto', 100)->nullable();
            $t->string('stato', 12)->default('buono');
            $t->decimal('valore', 10, 2)->nullable();
            $t->date('acquistato_il')->nullable();
            $t->string('fornitore', 150)->nullable();
            $t->string('note', 500)->nullable();
            $t->date('dismesso_il')->nullable();
            $t->string('dismesso_motivo', 200)->nullable();
            $t->timestamps();
        });
        Schema::create('magazzino_affidamenti', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->string('persona', 150);
            $t->foreignId('aula_id')->nullable()->constrained('aule')->nullOnDelete();
            $t->string('luogo', 100)->nullable();
            $t->date('dal');
            $t->string('note', 500)->nullable();
            $t->foreignId('autore_id')->nullable()->constrained('users')->nullOnDelete();
            $t->string('operatore', 150);
            $t->timestamps();
        });
        Schema::create('magazzino_beni_affidati', function (Blueprint $t) {
            $t->id();
            $t->foreignId('affidamento_id')->constrained('magazzino_affidamenti')->cascadeOnDelete();
            $t->foreignId('bene_id')->constrained('magazzino_beni')->restrictOnDelete();
            // Uguale a bene_id finché il bene è fuori, poi vuoto: un bene non può essere affidato due volte.
            $t->foreignId('aperto_id')->nullable()->unique()->constrained('magazzino_beni')->restrictOnDelete();
            $t->string('descrizione', 300); // com'era scritto alla consegna: il verbale non cambia più
            $t->string('stato_consegna', 12);
            $t->date('restituito_il')->nullable();
            $t->string('stato_restituzione', 12)->nullable();
            $t->string('note_restituzione', 300)->nullable();
            $t->string('ripreso_da', 150)->nullable();
        });
    }

    public function down(): void
    {
        foreach (['beni_affidati', 'affidamenti', 'beni', 'movimenti', 'richieste_righe', 'richieste', 'articoli'] as $t) {
            Schema::dropIfExists("magazzino_$t");
        }
    }
};
