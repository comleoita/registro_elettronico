<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('minisiti', function (Blueprint $t) {
            $t->id();
            $t->string('nome', 120);
            $t->string('slug', 80)->unique();
            $t->string('descrizione', 400)->nullable();
            $t->string('stato', 20)->default('bozza');
            // Deciso da chi gestisce il sito della scuola: prevale sullo stato.
            $t->boolean('sospeso')->default(false);
            $t->unsignedBigInteger('logo_id')->nullable();
            $t->unsignedBigInteger('copertina_id')->nullable();
            $t->json('colori')->nullable();
            $t->json('testata')->nullable();
            $t->json('menu')->nullable();
            $t->json('piede')->nullable();
            $t->boolean('studenti_pubblicano')->default(false);
            $t->string('dominio', 190)->nullable()->unique();
            $t->dateTime('dominio_verificato_il')->nullable();
            $t->boolean('dominio_principale')->default(false);
            $t->foreignId('autore_id')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->softDeletes();
        });
        Schema::create('minisito_contenuti', function (Blueprint $t) {
            $t->id();
            $t->foreignId('minisito_id')->constrained('minisiti')->cascadeOnDelete();
            $t->string('tipo', 20);
            $t->string('titolo', 200);
            $t->string('slug', 120);
            $t->string('sommario', 400)->nullable();
            $t->longText('testo')->nullable();
            $t->unsignedBigInteger('copertina_id')->nullable();
            $t->string('stato', 20)->default('bozza');
            $t->dateTime('pubblicato_il')->nullable();
            $t->unsignedInteger('ordine')->default(0);
            // Modifiche a un contenuto già in linea, in attesa di chi può pubblicarle.
            $t->json('proposta')->nullable();
            $t->foreignId('proposta_da')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('autore_id')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('modificato_da')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->softDeletes();
            $t->unique(['minisito_id', 'tipo', 'slug']);
        });
        Schema::create('minisito_persone', function (Blueprint $t) {
            $t->id();
            $t->foreignId('minisito_id')->constrained('minisiti')->cascadeOnDelete();
            $t->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $t->string('ruolo', 20);
            $t->foreignId('autore_id')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->unique(['minisito_id', 'user_id']);
        });
    }

    public function down(): void
    {
        foreach (['minisito_persone', 'minisito_contenuti', 'minisiti'] as $x) {
            Schema::dropIfExists($x);
        }
    }
};
