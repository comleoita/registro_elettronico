<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('anni_scolastici', function (Blueprint $t) {
            $t->timestamp('attivato_il')->nullable();
            // Ciò che serve per annullare il passaggio finché nel nuovo anno non si lavora.
            $t->longText('ripristino')->nullable();
        });
        Schema::table('classi', function (Blueprint $t) {
            // Classe dell'anno prima da cui arrivano gli studenti promossi.
            $t->foreignId('precedente_id')->nullable()->constrained('classi')->nullOnDelete();
        });
        // Destinazione di ogni studente nel nuovo anno, finché non si attiva.
        Schema::create('passaggi', function (Blueprint $t) {
            $t->id();
            $t->foreignId('anno_scolastico_id')->constrained('anni_scolastici')->cascadeOnDelete();
            $t->foreignId('alunno_id')->constrained('alunni')->cascadeOnDelete();
            $t->foreignId('da_classe_id')->constrained('classi')->cascadeOnDelete();
            $t->foreignId('classe_id')->nullable()->constrained('classi')->nullOnDelete();
            $t->string('esito', 12);
            $t->boolean('manuale')->default(false);
            $t->timestamps();
            $t->unique(['anno_scolastico_id', 'alunno_id']);
        });
        Schema::create('archivio_registri', function (Blueprint $t) {
            $t->id();
            $t->string('chiave', 80)->unique();
            $t->foreignId('anno_scolastico_id')->constrained('anni_scolastici')->restrictOnDelete();
            $t->foreignId('classe_id')->nullable()->constrained('classi')->nullOnDelete();
            $t->foreignId('docente_id')->nullable()->constrained('docenti')->nullOnDelete();
            $t->foreignId('alunno_id')->nullable()->constrained('alunni')->nullOnDelete();
            $t->string('tipo', 12);
            $t->string('titolo', 200);
            $t->string('percorso', 120);
            // Impronta SHA-256 del PDF: permette di verificare che non sia cambiato.
            $t->string('impronta', 64);
            $t->unsignedInteger('dimensione');
            $t->foreignId('autore_id')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->index(['anno_scolastico_id', 'classe_id', 'tipo']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('archivio_registri');
        Schema::dropIfExists('passaggi');
        Schema::table('classi', fn (Blueprint $t) => $t->dropConstrainedForeignId('precedente_id'));
        Schema::table('anni_scolastici', fn (Blueprint $t) => $t->dropColumn(['attivato_il', 'ripristino']));
    }
};
