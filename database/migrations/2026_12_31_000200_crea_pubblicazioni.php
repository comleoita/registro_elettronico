<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Albo online e Amministrazione trasparente: si pubblica solo ciò che ha un numero di protocollo. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pubblicazioni', function (Blueprint $t) {
            $t->id();
            $t->foreignId('registrazione_id')->constrained('protocollo_registrazioni')->restrictOnDelete();
            $t->string('dove', 12);
            $t->string('voce', 160);
            $t->string('titolo', 300);
            // Solo per l'albo: progressivo per anno solare.
            $t->unsignedInteger('numero')->nullable();
            $t->unsignedSmallInteger('anno')->nullable();
            $t->date('dal');
            $t->date('al');
            $t->json('documenti');
            $t->dateTime('annullata_il')->nullable();
            $t->string('motivo', 300)->nullable();
            $t->foreignId('autore_id')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->unique(['anno', 'numero']);
            $t->index(['dove', 'voce', 'dal']);
        });
        // Prima gli atti si numeravano sui contenuti del sito, senza passare dal protocollo.
        if (! DB::table('sito_contenuti')->whereNotNull('albo_numero')->orWhereNotNull('trasparenza')->exists()) {
            Schema::table('sito_contenuti', function (Blueprint $t) {
                $t->dropUnique(['albo_anno', 'albo_numero']);
                $t->dropIndex(['trasparenza']);
            });
            Schema::table('sito_contenuti', fn (Blueprint $t) => $t->dropColumn(['albo_numero', 'albo_anno', 'trasparenza', 'annullato_il', 'annullato_motivo']));
        }
        DB::table('protocollo_regole')->where('tipo', 'albo')->delete();
    }

    public function down(): void
    {
        Schema::dropIfExists('pubblicazioni');
    }
};
