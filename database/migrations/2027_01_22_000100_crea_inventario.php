<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Inventari della scuola (D.I. 129/2018, artt. 29-35). I beni restano in magazzino_beni: qui ci sono registri, numeri e scritture. */
return new class extends Migration
{
    public function up(): void
    {
        // Un registro per ogni categoria; quelli con un concedente contengono beni di altri (art. 31, c. 4).
        Schema::create('inventario_registri', function (Blueprint $t) {
            $t->id();
            $t->string('categoria', 12)->index();
            $t->string('concedente', 150)->nullable();
            $t->string('titolo_concessione', 200)->nullable();
            $t->string('disposizioni', 1000)->nullable();
            $t->date('aperto_il');
            $t->date('chiuso_il')->nullable(); // chiuso dal rinnovo, che ne apre uno nuovo
            $t->foreignId('precedente_id')->nullable()->unique()->constrained('inventario_registri')->restrictOnDelete();
            $t->unsignedInteger('ultimo_numero')->default(0);
            $t->timestamps();
        });
        Schema::table('magazzino_beni', function (Blueprint $t) {
            $t->foreignId('registro_id')->nullable()->constrained('inventario_registri')->restrictOnDelete();
            $t->unsignedInteger('numero_inventario')->nullable();
            $t->date('inventariato_il')->nullable();
            $t->string('provenienza', 12)->nullable();
            $t->string('titolo_provenienza', 200)->nullable(); // fattura, atto di donazione, contratto
            $t->unsignedInteger('quantita')->default(1);
            $t->string('universalita', 200)->nullable();
            $t->decimal('valore_iniziale', 12, 2)->nullable();
            $t->json('dettagli')->nullable(); // solo delle categorie che li chiedono: targa, dati catastali, scadenza del titolo...
            $t->unique(['registro_id', 'numero_inventario']);
        });
        Schema::create('inventario_discarichi', function (Blueprint $t) {
            $t->id();
            $t->string('causa', 14);
            $t->string('stato', 10)->default('bozza')->index();
            $t->string('numero', 30)->nullable();
            $t->date('data')->nullable();
            $t->text('motivazione')->nullable();
            $t->string('responsabilita', 10)->nullable(); // esclusa | reintegro
            $t->text('responsabilita_testo')->nullable();
            $t->text('relazione_dsga')->nullable();
            $t->json('commissione')->nullable();
            $t->text('verbale_commissione')->nullable();
            $t->date('verbale_il')->nullable();
            $t->string('denuncia', 200)->nullable(); // autorità, numero e data; la copia è fra gli allegati
            $t->date('avviso_il')->nullable();
            $t->date('offerte_entro')->nullable();
            $t->json('offerte')->nullable();
            $t->boolean('gara_deserta')->default(false);
            $t->string('destinatario', 200)->nullable();
            $t->decimal('corrispettivo', 12, 2)->nullable();
            $t->string('versamento', 200)->nullable();
            $t->foreignId('autore_id')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('emesso_da_id')->nullable()->constrained('users')->nullOnDelete();
            $t->string('dirigente', 150)->nullable();
            $t->string('dsga', 150)->nullable();
            $t->timestamps();
        });
        Schema::create('inventario_discarichi_beni', function (Blueprint $t) {
            $t->id();
            $t->foreignId('discarico_id')->constrained('inventario_discarichi')->cascadeOnDelete();
            $t->foreignId('bene_id')->constrained('magazzino_beni')->restrictOnDelete();
            $t->decimal('valore_stimato', 12, 2)->nullable();
            $t->unique(['discarico_id', 'bene_id']);
        });
        Schema::create('inventario_ricognizioni', function (Blueprint $t) {
            $t->id();
            $t->string('tipo', 12); // periodica | rinnovo | consegne
            $t->date('dal');
            $t->date('chiusa_il')->nullable();
            $t->string('nomina', 200)->nullable();
            $t->json('commissione')->nullable();
            $t->json('intervenuti')->nullable(); // passaggio di consegne: chi lascia, chi subentra, dirigente, presidente del Consiglio
            $t->date('cessazione_il')->nullable();
            $t->text('note')->nullable();
            $t->foreignId('autore_id')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });
        Schema::create('inventario_rilievi', function (Blueprint $t) {
            $t->id();
            $t->foreignId('ricognizione_id')->constrained('inventario_ricognizioni')->cascadeOnDelete();
            $t->foreignId('bene_id')->nullable()->constrained('magazzino_beni')->restrictOnDelete(); // vuoto: trovato ma non iscritto
            $t->string('descrizione', 300);
            $t->string('esito', 12)->nullable()->index();
            $t->string('stato', 12)->nullable();
            $t->foreignId('aula_id')->nullable()->constrained('aule')->nullOnDelete();
            $t->string('note', 300)->nullable();
            $t->decimal('valore_prima', 12, 2)->nullable();
            $t->decimal('valore_nuovo', 12, 2)->nullable();
            $t->string('rilevato_da', 150)->nullable();
            $t->unique(['ricognizione_id', 'bene_id']);
        });
        Schema::create('inventario_variazioni', function (Blueprint $t) {
            $t->id();
            $t->foreignId('registro_id')->constrained('inventario_registri')->restrictOnDelete();
            $t->foreignId('bene_id')->constrained('magazzino_beni')->restrictOnDelete();
            $t->unsignedInteger('numero'); // numero d'inventario in quel registro
            $t->date('data');
            $t->string('tipo', 12);
            $t->string('descrizione', 300);
            $t->string('causale', 300);
            $t->decimal('variazione', 14, 2);
            $t->decimal('valore', 14, 2); // valore del bene dopo la scrittura
            $t->foreignId('discarico_id')->nullable()->constrained('inventario_discarichi')->restrictOnDelete();
            $t->foreignId('ricognizione_id')->nullable()->constrained('inventario_ricognizioni')->restrictOnDelete();
            $t->foreignId('autore_id')->nullable()->constrained('users')->nullOnDelete();
            $t->string('operatore', 150);
            $t->timestamp('created_at')->nullable();
            $t->index(['registro_id', 'data']);
        });
        // I sub-consegnatari comunicano le variazioni al consegnatario (art. 30, c. 3).
        Schema::create('inventario_segnalazioni', function (Blueprint $t) {
            $t->id();
            $t->foreignId('bene_id')->nullable()->constrained('magazzino_beni')->restrictOnDelete();
            $t->string('sede', 80)->nullable();
            $t->string('testo', 500);
            $t->foreignId('autore_id')->nullable()->constrained('users')->nullOnDelete();
            $t->string('autore', 150);
            $t->dateTime('vista_il')->nullable();
            $t->string('esito', 300)->nullable();
            $t->timestamps();
        });
        Schema::table('incarichi', fn (Blueprint $t) => $t->string('sede', 80)->nullable());
        Schema::table('magazzino_affidamenti', fn (Blueprint $t) => $t->string('dsga', 150)->nullable());
        Schema::table('magazzino_beni_affidati', function (Blueprint $t) {
            $t->unsignedInteger('riconsegna')->nullable(); // numero del verbale di riconsegna dentro l'affidamento
            $t->string('riconsegna_dsga', 150)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('magazzino_beni_affidati', fn (Blueprint $t) => $t->dropColumn(['riconsegna', 'riconsegna_dsga']));
        Schema::table('magazzino_affidamenti', fn (Blueprint $t) => $t->dropColumn('dsga'));
        Schema::table('incarichi', fn (Blueprint $t) => $t->dropColumn('sede'));
        foreach (['segnalazioni', 'variazioni', 'rilievi', 'ricognizioni', 'discarichi_beni', 'discarichi'] as $t) {
            Schema::dropIfExists("inventario_$t");
        }
        Schema::table('magazzino_beni', function (Blueprint $t) {
            $t->dropUnique(['registro_id', 'numero_inventario']);
            $t->dropConstrainedForeignId('registro_id');
            $t->dropColumn(['numero_inventario', 'inventariato_il', 'provenienza', 'titolo_provenienza', 'quantita', 'universalita', 'valore_iniziale', 'dettagli']);
        });
        Schema::dropIfExists('inventario_registri');
    }
};
