<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pagelline', function (Blueprint $t) {
            $t->id();
            $t->foreignId('classe_id')->constrained('classi')->cascadeOnDelete();
            $t->foreignId('periodo_id')->constrained('periodi')->cascadeOnDelete();
            $t->string('titolo', 120);
            $t->date('al'); // ultimo giorno di voti e presenze
            $t->text('testo')->nullable();
            $t->dateTime('pubblicata_il')->nullable()->index();
            $t->foreignId('autore_id')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });
        Schema::create('pagelline_studenti', function (Blueprint $t) {
            $t->id();
            $t->foreignId('pagellina_id')->constrained('pagelline')->cascadeOnDelete();
            $t->foreignId('alunno_id')->constrained('alunni')->cascadeOnDelete();
            $t->text('nota')->nullable();
            $t->json('dati')->nullable(); // voti e presenze come erano alla pubblicazione
            $t->unique(['pagellina_id', 'alunno_id']);
        });
        // Una riga per persona, studente e versione: se un documento viene ripubblicato la lettura va confermata di nuovo.
        Schema::create('letture_scrutini', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $t->foreignId('alunno_id')->constrained('alunni')->cascadeOnDelete();
            $t->string('tipo', 12);
            $t->unsignedBigInteger('documento_id');
            $t->dateTime('versione');
            $t->dateTime('aperta_il');
            $t->dateTime('confermata_il')->nullable();
            $t->unique(['user_id', 'alunno_id', 'tipo', 'documento_id', 'versione'], 'letture_scrutini_unica');
            $t->index(['tipo', 'documento_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('letture_scrutini');
        Schema::dropIfExists('pagelline_studenti');
        Schema::dropIfExists('pagelline');
    }
};
