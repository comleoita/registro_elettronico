<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sito_contenuti', function (Blueprint $t) {
            $t->id();
            $t->string('tipo', 20);
            $t->string('titolo', 200);
            $t->string('slug', 120);
            $t->string('sommario', 400)->nullable();
            $t->longText('testo')->nullable();
            $t->string('categoria', 80)->nullable();
            $t->json('dati')->nullable();
            $t->foreignId('genitore_id')->nullable()->constrained('sito_contenuti')->nullOnDelete();
            $t->unsignedBigInteger('copertina_id')->nullable();
            $t->string('stato', 20)->default('bozza');
            $t->string('visibilita', 20)->default('tutti');
            $t->dateTime('dal')->nullable();
            $t->dateTime('al')->nullable();
            $t->boolean('in_evidenza')->default(false);
            $t->dateTime('inizio')->nullable();
            $t->dateTime('fine')->nullable();
            // Albo online: numero progressivo per anno solare. Un atto pubblicato si annulla, non si elimina.
            $t->unsignedInteger('albo_numero')->nullable();
            $t->unsignedSmallInteger('albo_anno')->nullable();
            $t->string('trasparenza', 160)->nullable();
            $t->dateTime('annullato_il')->nullable();
            $t->string('annullato_motivo', 300)->nullable();
            $t->unsignedInteger('ordine')->default(0);
            $t->unsignedBigInteger('visite')->default(0);
            $t->foreignId('autore_id')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->softDeletes();
            $t->unique(['tipo', 'slug']);
            $t->unique(['albo_anno', 'albo_numero']);
            $t->index(['tipo', 'stato', 'dal']);
            $t->index('trasparenza');
        });
        Schema::create('sito_file', function (Blueprint $t) {
            $t->id();
            // Senza contenuto il file sta nell'archivio ed è pubblico; altrimenti lo vede solo chi vede quel contenuto.
            $t->foreignId('contenuto_id')->nullable()->constrained('sito_contenuti')->cascadeOnDelete();
            $t->string('uso', 20)->default('archivio');
            $t->string('cartella', 80)->nullable();
            $t->string('nome', 200);
            $t->string('descrizione', 250)->nullable();
            $t->string('percorso');
            $t->string('mime', 120);
            $t->unsignedBigInteger('dimensione');
            $t->unsignedInteger('ordine')->default(0);
            $t->foreignId('autore_id')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->softDeletes();
        });
        Schema::create('sito_argomenti', function (Blueprint $t) {
            $t->id();
            $t->string('nome', 60);
            $t->string('slug', 80)->unique();
            $t->boolean('nel_menu')->default(false);
        });
        Schema::create('sito_argomento_contenuto', function (Blueprint $t) {
            $t->foreignId('argomento_id')->constrained('sito_argomenti')->cascadeOnDelete();
            $t->foreignId('contenuto_id')->constrained('sito_contenuti')->cascadeOnDelete();
            $t->primary(['argomento_id', 'contenuto_id']);
        });
        Schema::create('sito_aree', function (Blueprint $t) {
            $t->id();
            // Senza pagina il riquadro sta nella home.
            $t->foreignId('contenuto_id')->nullable()->constrained('sito_contenuti')->cascadeOnDelete();
            $t->string('tipo', 20);
            $t->string('titolo', 120)->nullable();
            $t->json('opzioni')->nullable();
            $t->boolean('visibile')->default(true);
            $t->unsignedInteger('ordine')->default(0);
            $t->timestamps();
        });
        Schema::create('sito_elementi', function (Blueprint $t) {
            $t->id();
            $t->foreignId('area_id')->constrained('sito_aree')->cascadeOnDelete();
            $t->foreignId('contenuto_id')->nullable()->constrained('sito_contenuti')->cascadeOnDelete();
            $t->foreignId('file_id')->nullable()->constrained('sito_file')->nullOnDelete();
            $t->string('titolo', 200)->nullable();
            $t->text('testo')->nullable();
            $t->string('url', 500)->nullable();
            $t->unsignedInteger('ordine')->default(0);
        });
        Schema::create('sito_menu', function (Blueprint $t) {
            $t->id();
            $t->foreignId('genitore_id')->nullable()->constrained('sito_menu')->cascadeOnDelete();
            $t->string('chiave', 40)->nullable()->unique();
            $t->string('nome', 60);
            $t->string('url', 500)->nullable();
            $t->foreignId('contenuto_id')->nullable()->constrained('sito_contenuti')->cascadeOnDelete();
            $t->boolean('visibile')->default(true);
            $t->unsignedInteger('ordine')->default(0);
        });
        Schema::create('sito_avvisi', function (Blueprint $t) {
            $t->id();
            $t->string('testo', 300);
            $t->string('colore', 20)->default('info');
            $t->string('url', 500)->nullable();
            $t->date('dal')->nullable();
            $t->date('al')->nullable();
            $t->timestamps();
        });
        // Chi cura solo alcune pagine, senza il permesso "Web".
        Schema::create('sito_assegnazioni', function (Blueprint $t) {
            $t->foreignId('contenuto_id')->constrained('sito_contenuti')->cascadeOnDelete();
            $t->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $t->primary(['contenuto_id', 'user_id']);
        });
        Schema::table('attivita_extra', fn (Blueprint $t) => $t->boolean('sul_sito')->default(false));
    }

    public function down(): void
    {
        Schema::table('attivita_extra', fn (Blueprint $t) => $t->dropColumn('sul_sito'));
        foreach (['assegnazioni', 'avvisi', 'menu', 'elementi', 'aree', 'argomento_contenuto', 'argomenti', 'file', 'contenuti'] as $x) {
            Schema::dropIfExists("sito_$x");
        }
    }
};
