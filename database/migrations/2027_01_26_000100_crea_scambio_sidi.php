<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('alunni', fn (Blueprint $t) => $t->string('codice_sidi', 12)->nullable()->unique());
        // Codici del SIDI per sedi, classi, indirizzi, materie e Stati: il riferimento è la chiave nel registro.
        Schema::create('sidi_codici', function (Blueprint $t) {
            $t->id();
            $t->string('tipo', 20);
            $t->string('riferimento', 100);
            $t->string('codice', 40);
            $t->timestamps();
            $t->unique(['tipo', 'riferimento']);
        });
        // File preparati: si conserva l'impronta, non il contenuto, che è fatto di dati personali.
        Schema::create('sidi_invii', function (Blueprint $t) {
            $t->id();
            $t->foreignId('anno_scolastico_id')->constrained('anni_scolastici')->cascadeOnDelete();
            $t->string('flusso', 20);
            $t->string('scuola', 10);
            $t->string('file', 150);
            $t->string('impronta', 64);
            $t->unsignedInteger('alunni');
            $t->unsignedInteger('esclusi')->default(0);
            $t->string('stato', 12)->default('preparato');
            $t->string('nota', 500)->nullable();
            $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sidi_invii');
        Schema::dropIfExists('sidi_codici');
        Schema::table('alunni', function (Blueprint $t) {
            $t->dropUnique(['codice_sidi']);
            $t->dropColumn('codice_sidi');
        });
    }
};
