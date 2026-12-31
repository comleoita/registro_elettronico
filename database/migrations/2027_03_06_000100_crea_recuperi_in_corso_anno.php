<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Prova con cui il docente verifica, nelle sue ore, il recupero di un'insufficienza del primo periodo. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('recuperi_in_corso', function (Blueprint $t) {
            $t->id();
            $t->foreignId('scrutinio_voto_id')->unique()->constrained('scrutinio_voti')->cascadeOnDelete();
            $t->date('data');
            $t->string('prova', 20)->nullable();
            $t->unsignedTinyInteger('voto');
            $t->string('nota', 500)->nullable();
            $t->foreignId('autore_id')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('recuperi_in_corso');
    }
};
