<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Gli appunti personali stanno in una tabella propria: nessun elenco di osservazioni può mostrarli per errore. */
    public function up(): void
    {
        Schema::create('osservazioni', function (Blueprint $t) {
            $t->id();
            $t->foreignId('classe_id')->constrained('classi')->cascadeOnDelete();
            $t->foreignId('alunno_id')->nullable()->constrained('alunni')->cascadeOnDelete();
            $t->foreignId('autore_id')->constrained('users')->restrictOnDelete();
            $t->date('data');
            $t->text('testo');
            $t->boolean('visibile_famiglia')->default(false);
            $t->timestamps();
            $t->index(['classe_id', 'data']);
            $t->index(['alunno_id', 'data']);
        });
        Schema::create('appunti_personali', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $t->foreignId('classe_id')->nullable()->constrained('classi')->nullOnDelete();
            $t->foreignId('alunno_id')->nullable()->constrained('alunni')->nullOnDelete();
            $t->date('data');
            $t->text('testo');
            $t->timestamps();
            $t->index(['user_id', 'data']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('appunti_personali');
        Schema::dropIfExists('osservazioni');
    }
};
