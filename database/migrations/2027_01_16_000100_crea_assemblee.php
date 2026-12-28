<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('assemblee', function (Blueprint $t) {
            $t->id();
            $t->foreignId('anno_scolastico_id')->constrained('anni_scolastici')->cascadeOnDelete();
            $t->foreignId('classe_id')->nullable()->constrained('classi')->cascadeOnDelete(); // vuota: assemblea di istituto
            $t->foreignId('autore_id')->constrained('users')->cascadeOnDelete();
            $t->date('data');
            $t->unsignedTinyInteger('ora');
            $t->unsignedTinyInteger('durata');
            $t->text('ordine_giorno');
            $t->string('luogo', 150)->nullable();
            $t->text('esperti')->nullable();
            $t->json('docenti')->nullable(); // chi ha lezione in quelle ore e, secondo chi chiede, acconsente
            $t->string('stato', 12)->default('inviata');
            $t->foreignId('decisa_da_id')->nullable()->constrained('users')->nullOnDelete();
            $t->dateTime('decisa_il')->nullable();
            $t->text('nota')->nullable();
            $t->timestamps();
            $t->index(['anno_scolastico_id', 'data']);
        });
        Schema::table('eventi_agenda', function (Blueprint $t) {
            $t->foreignId('assemblea_id')->nullable()->constrained('assemblee')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('eventi_agenda', fn (Blueprint $t) => $t->dropConstrainedForeignId('assemblea_id'));
        Schema::dropIfExists('assemblee');
    }
};
