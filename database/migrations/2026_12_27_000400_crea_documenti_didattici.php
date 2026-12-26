<?php

use App\Models\Modello;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('documenti_didattici', function (Blueprint $t) {
            $t->id();
            $t->foreignId('anno_scolastico_id')->constrained('anni_scolastici')->cascadeOnDelete();
            $t->string('tipo', 20);
            // Tipo e cattedra (o classe): impedisce due documenti uguali anche con richieste contemporanee.
            $t->string('chiave', 60)->unique();
            $t->foreignId('classe_id')->constrained('classi')->cascadeOnDelete();
            $t->foreignId('materia_id')->nullable()->constrained('materie')->restrictOnDelete();
            $t->foreignId('cattedra_id')->nullable()->constrained('cattedre')->nullOnDelete();
            $t->foreignId('autore_id')->nullable()->constrained('users')->nullOnDelete();
            $t->longText('testo')->nullable();
            $t->string('stato', 20)->default('bozza');
            $t->text('osservazioni')->nullable();
            $t->timestamp('consegnato_il')->nullable();
            $t->foreignId('esaminato_da')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('esaminato_il')->nullable();
            $t->timestamp('pubblicato_il')->nullable();
            $t->timestamps();
            $t->index(['anno_scolastico_id', 'classe_id']);
        });
        // Parte di ciascun docente nel documento del consiglio di classe.
        Schema::create('documento_contributi', function (Blueprint $t) {
            $t->id();
            $t->foreignId('documento_id')->constrained('documenti_didattici')->cascadeOnDelete();
            $t->foreignId('cattedra_id')->constrained('cattedre')->cascadeOnDelete();
            $t->foreignId('autore_id')->nullable()->constrained('users')->nullOnDelete();
            $t->longText('testo');
            $t->timestamps();
            $t->unique(['documento_id', 'cattedra_id']);
        });
        Schema::create('documenti_scadenze', function (Blueprint $t) {
            $t->id();
            $t->foreignId('anno_scolastico_id')->constrained('anni_scolastici')->cascadeOnDelete();
            $t->string('tipo', 20);
            $t->date('data');
            $t->unique(['anno_scolastico_id', 'tipo']);
        });
        Modello::installa(['piano_lavoro', 'programma_svolto', 'relazione_finale', 'documento_maggio']);
    }

    public function down(): void
    {
        foreach (['documenti_scadenze', 'documento_contributi', 'documenti_didattici'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
