<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Solo le ore in cui lo studente ha uno stato diverso da quello della giornata.
        Schema::create('presenze_ore', function (Blueprint $t) {
            $t->id();
            $t->foreignId('alunno_id')->constrained('alunni')->cascadeOnDelete();
            $t->foreignId('classe_id')->constrained('classi')->cascadeOnDelete();
            $t->date('data');
            $t->unsignedTinyInteger('ora');
            $t->string('stato', 12);
            $t->foreignId('autore_id')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->unique(['alunno_id', 'data', 'ora']);
            $t->index(['classe_id', 'data']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('presenze_ore');
    }
};
