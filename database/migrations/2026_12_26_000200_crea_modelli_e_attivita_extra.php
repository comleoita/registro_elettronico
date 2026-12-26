<?php

use App\Models\Modello;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('attivita_extra', function (Blueprint $t) {
            $t->id();
            $t->foreignId('anno_scolastico_id')->constrained('anni_scolastici');
            $t->string('titolo', 150);
            $t->string('categoria', 60)->nullable();
            $t->text('descrizione')->nullable();
            $t->foreignId('referente_id')->constrained('docenti');
            $t->date('dal');
            $t->date('al');
            $t->string('luogo', 120)->nullable();
            $t->unsignedSmallInteger('ore_previste')->nullable();
            $t->unsignedTinyInteger('soglia')->default(75);
            $t->unsignedBigInteger('modello_id')->nullable();
            $t->timestamp('conclusa_il')->nullable();
            $t->timestamps();
        });
        // Testi modificabili dalla scuola. "originale" non cambia mai: è la copia di riserva sempre ripristinabile.
        Schema::create('modelli', function (Blueprint $t) {
            $t->id();
            $t->string('tipo', 20)->index();
            $t->string('nome', 100);
            $t->longText('testo');
            $t->longText('originale');
            $t->boolean('di_sistema')->default(false);
            $t->foreignId('attivita_id')->nullable()->constrained('attivita_extra')->cascadeOnDelete();
            $t->timestamps();
        });
        Schema::create('versioni_testo', function (Blueprint $t) {
            $t->id();
            $t->morphs('documento');
            $t->longText('testo');
            $t->foreignId('autore_id')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('created_at')->nullable();
        });
        Schema::create('attivita_docente', function (Blueprint $t) {
            $t->foreignId('attivita_id')->constrained('attivita_extra')->cascadeOnDelete();
            $t->foreignId('docente_id')->constrained('docenti')->cascadeOnDelete();
            $t->primary(['attivita_id', 'docente_id']);
        });
        Schema::create('attivita_gruppi', function (Blueprint $t) {
            $t->id();
            $t->foreignId('attivita_id')->constrained('attivita_extra')->cascadeOnDelete();
            $t->string('nome', 60);
            $t->unique(['attivita_id', 'nome']);
        });
        Schema::create('attivita_alunno', function (Blueprint $t) {
            $t->id();
            $t->foreignId('attivita_id')->constrained('attivita_extra')->cascadeOnDelete();
            $t->foreignId('alunno_id')->constrained('alunni')->cascadeOnDelete();
            $t->foreignId('gruppo_id')->nullable()->constrained('attivita_gruppi')->nullOnDelete();
            $t->date('ritirato_il')->nullable();
            $t->unique(['attivita_id', 'alunno_id']);
        });
        Schema::create('attivita_incontri', function (Blueprint $t) {
            $t->id();
            $t->foreignId('attivita_id')->constrained('attivita_extra')->cascadeOnDelete();
            $t->foreignId('gruppo_id')->nullable()->constrained('attivita_gruppi')->nullOnDelete();
            $t->date('data');
            $t->string('inizio', 5);
            $t->string('fine', 5);
            $t->foreignId('aula_id')->nullable()->constrained('aule')->nullOnDelete();
            $t->string('argomento', 500)->nullable();
            $t->foreignId('docente_id')->nullable()->constrained('docenti')->nullOnDelete();
            $t->timestamp('registrato_il')->nullable();
            $t->timestamps();
        });
        Schema::create('attivita_presenze', function (Blueprint $t) {
            $t->id();
            $t->foreignId('incontro_id')->constrained('attivita_incontri')->cascadeOnDelete();
            $t->foreignId('alunno_id')->constrained('alunni')->cascadeOnDelete();
            $t->unsignedSmallInteger('minuti')->default(0);
            $t->unique(['incontro_id', 'alunno_id']);
        });
        Schema::create('attestati', function (Blueprint $t) {
            $t->id();
            $t->foreignId('anno_scolastico_id')->constrained('anni_scolastici');
            $t->unsignedInteger('numero');
            $t->foreignId('attivita_id')->constrained('attivita_extra');
            $t->foreignId('alunno_id')->constrained('alunni');
            $t->longText('testo');
            $t->decimal('ore', 6, 1);
            $t->foreignId('emesso_da')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('emesso_il');
            $t->timestamp('annullato_il')->nullable();
            $t->timestamps();
            $t->unique(['anno_scolastico_id', 'numero']);
        });
        Modello::installa(['attestato']);
    }

    public function down(): void
    {
        foreach (['attestati', 'attivita_presenze', 'attivita_incontri', 'attivita_alunno', 'attivita_gruppi', 'attivita_docente', 'versioni_testo', 'modelli', 'attivita_extra'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
