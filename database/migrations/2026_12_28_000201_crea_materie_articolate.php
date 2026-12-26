<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Scelta della scuola per una materia di una classe articolata; senza riga vale la proposta ricavata dai quadri orari.
        Schema::create('materie_articolate', function (Blueprint $t) {
            $t->id();
            $t->foreignId('classe_id')->constrained('classi')->cascadeOnDelete();
            $t->string('materia', 150);
            $t->boolean('insieme');
            $t->timestamps();
            $t->unique(['classe_id', 'materia']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('materie_articolate');
    }
};
