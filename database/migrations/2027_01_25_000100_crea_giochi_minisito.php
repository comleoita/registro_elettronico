<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Giochi dei minisiti: domande, parole, schema e opzioni stanno in "dati".
        Schema::create('minisito_giochi', function (Blueprint $t) {
            $t->id();
            $t->foreignId('minisito_id')->constrained('minisiti')->cascadeOnDelete();
            $t->string('tipo', 20);
            $t->string('titolo', 150);
            $t->string('slug', 120);
            $t->string('istruzioni', 500)->nullable();
            $t->longText('dati');
            $t->foreignId('copertina_id')->nullable()->constrained('sito_file')->nullOnDelete();
            $t->string('stato', 12)->default('bozza');
            $t->dateTime('pubblicato_il')->nullable();
            $t->unsignedInteger('versione')->default(1);
            $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->unique(['minisito_id', 'slug']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('minisito_giochi');
    }
};
