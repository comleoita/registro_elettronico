<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Gite: una sola pratica, dall'approvazione alla raccolta delle adesioni. Sostituzioni: entrate posticipate e uscite anticipate di una classe. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('autorizzazioni', function (Blueprint $t) {
            $t->timestamp('inviata_il')->nullable();
            $t->string('approva', 20)->nullable();
            $t->timestamp('approvata_il')->nullable();
            $t->foreignId('approvatore_id')->nullable()->constrained('users')->nullOnDelete();
            $t->string('motivo_rifiuto', 500)->nullable();
        });
        DB::table('autorizzazioni')->whereNotNull('pubblicata_il')->update(['approvata_il' => DB::raw('pubblicata_il')]);
        DB::table('moduli')->where('codice', 'gita')->where('istruzioni', 'like', '%Il consenso delle famiglie si raccoglie da Autorizzazioni%')
            ->update(['istruzioni' => '<p>Una sola pratica: descrivi l\'uscita, chiedi l\'approvazione e, quando arriva, avvia la raccolta delle adesioni delle famiglie.</p>']);

        Schema::create('variazioni_orario', function (Blueprint $t) {
            $t->id();
            $t->date('data');
            $t->foreignId('classe_id')->constrained('classi')->cascadeOnDelete();
            $t->string('tipo', 10);
            $t->unsignedTinyInteger('ora_da');
            $t->unsignedTinyInteger('ora_a');
            $t->foreignId('evento_id')->nullable()->constrained('eventi_agenda')->nullOnDelete();
            $t->foreignId('autore_id')->constrained('users')->restrictOnDelete();
            $t->timestamps();
            $t->unique(['data', 'classe_id', 'tipo']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('variazioni_orario');
        Schema::table('autorizzazioni', function (Blueprint $t) {
            $t->dropConstrainedForeignId('approvatore_id');
            $t->dropColumn(['inviata_il', 'approva', 'approvata_il', 'motivo_rifiuto']);
        });
    }
};
