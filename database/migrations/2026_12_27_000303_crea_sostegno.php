<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Alunni seguiti con una cattedra di sostegno: chi supplisce sulla cattedra li eredita.
        Schema::create('alunno_cattedra', function (Blueprint $t) {
            $t->foreignId('cattedra_id')->constrained('cattedre')->cascadeOnDelete();
            $t->foreignId('alunno_id')->constrained('alunni')->cascadeOnDelete();
            $t->primary(['cattedra_id', 'alunno_id']);
        });
        Schema::create('attivita_sostegno', function (Blueprint $t) {
            $t->id();
            $t->foreignId('alunno_id')->constrained('alunni')->cascadeOnDelete();
            $t->foreignId('classe_id')->constrained('classi')->cascadeOnDelete();
            $t->foreignId('docente_id')->constrained('docenti')->restrictOnDelete();
            $t->date('data');
            $t->unsignedTinyInteger('ora')->nullable();
            $t->text('testo'); // cifrato
            $t->boolean('visibile_famiglia')->default(false);
            $t->timestamps();
            $t->index(['alunno_id', 'data']);
            $t->index(['classe_id', 'data']);
        });
        // Un impegno con materia "Sostegno" direbbe a tutte le famiglie che in classe c'è un alunno seguito.
        DB::table('eventi_agenda')->whereIn('materia_id', DB::table('materie')->where('tipo', 'sostegno')->select('id'))->update(['materia_id' => null]);
        // Prima il docente di sostegno firmava in compresenza.
        DB::table('lezioni')->whereIn('materia_id', DB::table('materie')->where('tipo', 'sostegno')->select('id'))->where('tipo', '!=', 'sostituzione')->update(['tipo' => 'sostegno']);
    }

    public function down(): void
    {
        Schema::dropIfExists('attivita_sostegno');
        Schema::dropIfExists('alunno_cattedra');
    }
};
