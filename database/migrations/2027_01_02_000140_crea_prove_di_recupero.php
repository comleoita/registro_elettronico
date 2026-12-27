<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('recuperi_sessioni', function (Blueprint $t) {
            $t->id();
            $t->foreignId('anno_scolastico_id')->unique()->constrained('anni_scolastici')->cascadeOnDelete();
            $t->date('dal');
            $t->date('al');
            $t->string('ora_inizio', 5)->default('08:30');
            $t->string('ora_fine', 5)->default('13:30');
            $t->unsignedSmallInteger('minuti_scritta')->default(120);
            $t->unsignedSmallInteger('minuti_pratica')->default(120);
            $t->unsignedSmallInteger('minuti_orale')->default(20);
            $t->unsignedTinyInteger('docenti_minimi')->default(2);
            $t->unsignedTinyInteger('riempimento')->default(100);
            $t->json('problemi')->nullable();
            $t->timestamp('calcolata_il')->nullable();
            $t->timestamp('pubblicata_il')->nullable();
            $t->timestamps();
        });
        Schema::create('recuperi_prove', function (Blueprint $t) {
            $t->id();
            $t->foreignId('sessione_id')->constrained('recuperi_sessioni')->cascadeOnDelete();
            $t->foreignId('materia_id')->constrained('materie')->restrictOnDelete();
            $t->string('tipo', 20);
            $t->date('data');
            $t->string('inizio', 5);
            $t->string('fine', 5);
            $t->foreignId('aula_id')->nullable()->constrained('aule')->nullOnDelete();
            $t->timestamps();
            $t->index(['data', 'inizio']);
        });
        Schema::create('recuperi_studenti', function (Blueprint $t) {
            $t->id();
            $t->foreignId('prova_id')->constrained('recuperi_prove')->cascadeOnDelete();
            $t->foreignId('scrutinio_voto_id')->constrained('scrutinio_voti')->cascadeOnDelete();
            $t->foreignId('alunno_id')->constrained('alunni')->cascadeOnDelete();
            $t->foreignId('classe_id')->constrained('classi')->cascadeOnDelete();
            $t->boolean('presente')->nullable();
            $t->unsignedTinyInteger('voto')->nullable();
            $t->string('giudizio', 500)->nullable();
            $t->unique(['prova_id', 'alunno_id']);
        });
        Schema::create('recuperi_docenti', function (Blueprint $t) {
            $t->id();
            $t->foreignId('prova_id')->constrained('recuperi_prove')->cascadeOnDelete();
            $t->foreignId('docente_id')->constrained('docenti')->cascadeOnDelete();
            // titolare: insegna la materia nella classe; sostituto: nominato al suo posto; assistente: altro docente del Consiglio.
            $t->string('ruolo', 12);
            $t->foreignId('al_posto_di_id')->nullable()->constrained('docenti')->nullOnDelete();
            $t->string('motivo', 200)->nullable();
            $t->boolean('confermato')->default(true);
            $t->unique(['prova_id', 'docente_id']);
        });
    }

    public function down(): void
    {
        foreach (['recuperi_docenti', 'recuperi_studenti', 'recuperi_prove', 'recuperi_sessioni'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
