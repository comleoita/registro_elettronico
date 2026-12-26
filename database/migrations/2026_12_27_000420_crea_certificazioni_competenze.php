<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('certificazioni_competenze', function (Blueprint $t) {
            $t->id();
            $t->foreignId('scrutinio_id')->constrained('scrutini')->cascadeOnDelete();
            $t->foreignId('alunno_id')->constrained('alunni')->cascadeOnDelete();
            $t->string('modello', 20);
            $t->json('livelli')->nullable();
            $t->json('lingue')->nullable();
            $t->text('altre_competenze')->nullable();
            // Nota esplicativa per gli alunni con PEI: è un dato riservato, si conserva cifrata.
            $t->text('nota')->nullable();
            $t->boolean('da_rilasciare')->default(true);
            $t->timestamps();
            $t->unique(['scrutinio_id', 'alunno_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('certificazioni_competenze');
    }
};
