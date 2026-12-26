<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('aule', function (Blueprint $t) {
            $t->id();
            $t->string('nome', 60)->unique();
            $t->string('tipo', 20)->default('aula');
            $t->string('sede', 80)->nullable();
            $t->unsignedSmallInteger('posti')->nullable();
            $t->unsignedTinyInteger('classi_insieme')->default(1);
            $t->boolean('attiva')->default(true);
            $t->timestamps();
        });
        Schema::create('aula_materia', function (Blueprint $t) {
            $t->foreignId('aula_id')->constrained('aule')->cascadeOnDelete();
            $t->foreignId('materia_id')->constrained('materie')->cascadeOnDelete();
            $t->primary(['aula_id', 'materia_id']);
        });
        Schema::table('classi', fn (Blueprint $t) => $t->foreignId('aula_id')->nullable()->constrained('aule')->nullOnDelete());
        Schema::table('docenti', fn (Blueprint $t) => $t->json('vincoli_orario')->nullable());
        Schema::table('cattedre', function (Blueprint $t) {
            $t->string('blocchi', 40)->nullable();
            $t->unsignedTinyInteger('ore_speciali')->nullable();
            $t->string('gruppo_parallelo', 20)->nullable();
        });
        Schema::table('orario', function (Blueprint $t) {
            $t->foreignId('aula_id')->nullable()->constrained('aule')->nullOnDelete();
            $t->boolean('bloccata')->default(false);
        });
        // Ore in cui un docente, una classe o un locale non sono disponibili ("no") o sarebbe meglio evitarli ("evita").
        Schema::create('orario_indisponibilita', function (Blueprint $t) {
            $t->id();
            $t->string('tipo', 10);
            $t->unsignedBigInteger('soggetto_id');
            $t->unsignedTinyInteger('giorno');
            $t->unsignedTinyInteger('ora');
            $t->string('livello', 5)->default('no');
            $t->unique(['tipo', 'soggetto_id', 'giorno', 'ora'], 'indisponibilita_unica');
        });
        Schema::create('orario_versioni', function (Blueprint $t) {
            $t->id();
            $t->foreignId('anno_scolastico_id')->constrained('anni_scolastici')->cascadeOnDelete();
            $t->string('nome', 80);
            $t->json('esito')->nullable();
            $t->timestamp('pubblicata_il')->nullable();
            $t->foreignId('autore_id')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });
        Schema::create('orario_bozze', function (Blueprint $t) {
            $t->id();
            $t->foreignId('versione_id')->constrained('orario_versioni')->cascadeOnDelete();
            $t->foreignId('cattedra_id')->constrained('cattedre')->cascadeOnDelete();
            $t->unsignedTinyInteger('giorno');
            $t->unsignedTinyInteger('ora');
            $t->foreignId('aula_id')->nullable()->constrained('aule')->nullOnDelete();
            $t->boolean('bloccata')->default(false);
            $t->unique(['versione_id', 'cattedra_id', 'giorno', 'ora']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('orario_bozze');
        Schema::dropIfExists('orario_versioni');
        Schema::dropIfExists('orario_indisponibilita');
        Schema::table('orario', function (Blueprint $t) {
            $t->dropConstrainedForeignId('aula_id');
            $t->dropColumn('bloccata');
        });
        Schema::table('cattedre', fn (Blueprint $t) => $t->dropColumn(['blocchi', 'ore_speciali', 'gruppo_parallelo']));
        Schema::table('docenti', fn (Blueprint $t) => $t->dropColumn('vincoli_orario'));
        Schema::table('classi', fn (Blueprint $t) => $t->dropConstrainedForeignId('aula_id'));
        Schema::dropIfExists('aula_materia');
        Schema::dropIfExists('aule');
    }
};
