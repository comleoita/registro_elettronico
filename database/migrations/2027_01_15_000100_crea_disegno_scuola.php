<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('edifici', function (Blueprint $t) {
            $t->id();
            $t->string('nome', 80)->unique();
            // Nome del plesso, come per classi e aule.
            $t->string('sede', 80)->nullable()->index();
            // Sfondo catastale: file, centro, lato in metri, posizione e rotazione rispetto al disegno.
            $t->json('mappa')->nullable();
            $t->timestamps();
        });
        Schema::create('edifici_piani', function (Blueprint $t) {
            $t->id();
            $t->foreignId('edificio_id')->constrained('edifici')->cascadeOnDelete();
            $t->string('nome', 60);
            $t->smallInteger('livello')->default(0);
            // Aumenta a ogni salvataggio: due persone non si cancellano il lavoro a vicenda.
            $t->unsignedInteger('versione')->default(1);
            $t->timestamps();
            $t->unique(['edificio_id', 'livello']);
        });
        Schema::create('spazi', function (Blueprint $t) {
            $t->id();
            $t->foreignId('piano_id')->constrained('edifici_piani')->cascadeOnDelete();
            $t->string('tipo', 20);
            $t->string('nome', 60)->nullable();
            // Uno spazio per ogni aula in anagrafica.
            $t->foreignId('aula_id')->nullable()->unique()->constrained('aule')->nullOnDelete();
            $t->json('punti');
            $t->json('porte')->nullable();
            $t->unsignedSmallInteger('ordine')->default(0);
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('spazi');
        Schema::dropIfExists('edifici_piani');
        Schema::dropIfExists('edifici');
    }
};
