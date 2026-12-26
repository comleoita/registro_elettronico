<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('immagini_testi', function (Blueprint $t) {
            $t->id();
            $t->string('chiave', 40)->unique();
            $t->string('percorso');
            $t->string('mime', 40);
            $t->unsignedBigInteger('dimensione');
            $t->foreignId('autore_id')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });
        // Documenti che contengono l'immagine: chi può leggere uno di questi può vederla.
        Schema::create('immagini_testi_usi', function (Blueprint $t) {
            $t->id();
            $t->foreignId('immagine_id')->constrained('immagini_testi')->cascadeOnDelete();
            $t->string('documento_type', 120);
            $t->unsignedBigInteger('documento_id');
            $t->string('campo', 30);
            // Falso se l'immagine è stata tolta dal testo e resta solo nelle versioni precedenti.
            $t->boolean('attuale')->default(true);
            $t->unique(['immagine_id', 'documento_type', 'documento_id', 'campo'], 'immagini_testi_usi_unico');
            $t->index(['documento_type', 'documento_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('immagini_testi_usi');
        Schema::dropIfExists('immagini_testi');
    }
};
