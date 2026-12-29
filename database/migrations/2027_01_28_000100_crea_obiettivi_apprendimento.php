<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Obiettivi di apprendimento della primaria, facoltativi nel documento di valutazione (art. 3, c. 3, O.M. 3/2025). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('obiettivi_apprendimento', function (Blueprint $t) {
            $t->id();
            $t->foreignId('materia_id')->constrained('materie')->cascadeOnDelete();
            $t->unsignedTinyInteger('anno');
            // Uno per riga. Se quelli finali mancano valgono gli intermedi.
            $t->text('intermedi')->nullable();
            $t->text('finali')->nullable();
            $t->timestamps();
            $t->unique(['materia_id', 'anno']);
        });
        // Obiettivi com'erano alla chiusura: cambiarli dopo non tocca i documenti già fatti.
        Schema::table('scrutini', fn (Blueprint $t) => $t->json('obiettivi')->nullable());
    }

    public function down(): void
    {
        Schema::table('scrutini', fn (Blueprint $t) => $t->dropColumn('obiettivi'));
        Schema::dropIfExists('obiettivi_apprendimento');
    }
};
