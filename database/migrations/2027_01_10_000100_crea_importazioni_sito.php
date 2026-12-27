<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Trasferimento del sito che la scuola aveva prima. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sito_importazioni', function (Blueprint $table) {
            $table->id();
            $table->string('fonte', 30);
            $table->string('indirizzo', 300);
            $table->string('stato', 20)->default('analisi');
            $table->json('cursore')->nullable();
            $table->json('scelte')->nullable();
            $table->json('sezioni')->nullable();
            $table->string('messaggio', 300)->nullable();
            $table->foreignId('autore_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
        Schema::create('sito_importazione_voci', function (Blueprint $table) {
            $table->id();
            $table->foreignId('importazione_id')->constrained('sito_importazioni')->cascadeOnDelete();
            $table->string('origine', 300);
            $table->string('tipo', 20);
            $table->string('titolo', 300);
            $table->string('url', 1000);
            $table->dateTime('data')->nullable();
            $table->json('dati')->nullable();
            $table->string('stato', 20)->default('trovata');
            $table->string('nota', 500)->nullable();
            $table->unsignedTinyInteger('tentativi')->default(0);
            $table->foreignId('contenuto_id')->nullable()->constrained('sito_contenuti')->nullOnDelete();
            $table->unique(['importazione_id', 'origine']);
            $table->index(['importazione_id', 'stato']);
        });
        // I vecchi indirizzi continuano a funzionare: portano alla pagina o al file nuovo.
        Schema::create('sito_reindirizzamenti', function (Blueprint $table) {
            $table->id();
            $table->char('chiave', 40)->unique();
            $table->string('percorso', 1000);
            $table->foreignId('importazione_id')->nullable()->constrained('sito_importazioni')->cascadeOnDelete();
            $table->foreignId('contenuto_id')->nullable()->constrained('sito_contenuti')->cascadeOnDelete();
            $table->foreignId('file_id')->nullable()->constrained('sito_file')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sito_reindirizzamenti');
        Schema::dropIfExists('sito_importazione_voci');
        Schema::dropIfExists('sito_importazioni');
    }
};
