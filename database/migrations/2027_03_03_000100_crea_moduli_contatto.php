<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sito_contatti', function (Blueprint $t) {
            $t->id();
            $t->string('titolo', 120);
            $t->string('slug', 140)->unique();
            $t->text('testo')->nullable();
            $t->string('conferma', 500)->nullable();
            $t->boolean('attivo')->default(false);
            $t->date('dal')->nullable();
            $t->date('al')->nullable();
            $t->string('aspetto', 10)->default('modulo');
            $t->boolean('in_home')->default(false);
            $t->boolean('nel_piede')->default(false);
            $t->string('telefono', 12)->default('facoltativo');
            $t->json('argomenti')->nullable();
            $t->unsignedTinyInteger('conserva_mesi')->default(12);
            $t->foreignId('autore_id')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });
        Schema::create('sito_contatti_destinatari', function (Blueprint $t) {
            $t->foreignId('contatto_id')->constrained('sito_contatti')->cascadeOnDelete();
            $t->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $t->primary(['contatto_id', 'user_id']);
        });
        Schema::create('sito_contatti_pagine', function (Blueprint $t) {
            $t->foreignId('contatto_id')->constrained('sito_contatti')->cascadeOnDelete();
            $t->foreignId('contenuto_id')->constrained('sito_contenuti')->cascadeOnDelete();
            $t->primary(['contatto_id', 'contenuto_id']);
        });
        Schema::create('sito_messaggi', function (Blueprint $t) {
            $t->id();
            $t->foreignId('contatto_id')->constrained('sito_contatti')->cascadeOnDelete();
            $t->string('nome', 120);
            $t->string('email', 190);
            $t->string('telefono', 30)->nullable();
            $t->string('argomento', 120)->nullable();
            $t->text('testo');
            $t->dateTime('gestito_il')->nullable();
            $t->foreignId('gestito_da')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->index(['contatto_id', 'created_at']);
        });
    }

    public function down(): void
    {
        foreach (['sito_messaggi', 'sito_contatti_pagine', 'sito_contatti_destinatari', 'sito_contatti'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
