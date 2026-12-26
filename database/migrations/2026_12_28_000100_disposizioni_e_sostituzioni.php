<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Ore già pagate in cui il docente è a scuola senza classe: servono a coprire i colleghi assenti.
        Schema::create('disposizioni', function (Blueprint $t) {
            $t->id();
            $t->foreignId('docente_id')->constrained('docenti')->cascadeOnDelete();
            $t->unsignedTinyInteger('giorno');
            $t->unsignedTinyInteger('ora');
            $t->unique(['docente_id', 'giorno', 'ora']);
            $t->index(['giorno', 'ora']);
        });
        Schema::table('docenti', fn (Blueprint $t) => $t->unsignedTinyInteger('ore_disposizione')->default(0));
        Schema::table('supplenze_orarie', function (Blueprint $t) {
            // Lezione coperta: distingue i gruppi di una classe articolata e dà materia e aula.
            $t->foreignId('cattedra_id')->nullable()->constrained('cattedre')->nullOnDelete();
            $t->boolean('automatica')->default(false);
            $t->dateTime('avvisato_il')->nullable();
        });
        Schema::table('assenze_docenti', fn (Blueprint $t) => $t->foreignId('autorizzazione_id')->nullable()->constrained('autorizzazioni')->nullOnDelete());
    }

    public function down(): void
    {
        Schema::table('assenze_docenti', fn (Blueprint $t) => $t->dropConstrainedForeignId('autorizzazione_id'));
        Schema::table('supplenze_orarie', function (Blueprint $t) {
            $t->dropConstrainedForeignId('cattedra_id');
            $t->dropColumn(['automatica', 'avvisato_il']);
        });
        Schema::table('docenti', fn (Blueprint $t) => $t->dropColumn('ore_disposizione'));
        Schema::dropIfExists('disposizioni');
    }
};
