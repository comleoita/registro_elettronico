<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Solo i crediti che non risultano da uno scrutinio di questa scuola.
        Schema::create('crediti_precedenti', function (Blueprint $t) {
            $t->id();
            $t->foreignId('alunno_id')->constrained('alunni')->cascadeOnDelete();
            $t->unsignedTinyInteger('anno_corso');
            $t->unsignedTinyInteger('credito');
            $t->timestamps();
            $t->unique(['alunno_id', 'anno_corso']);
        });
        Schema::create('periodi_estero', function (Blueprint $t) {
            $t->id();
            $t->foreignId('alunno_id')->constrained('alunni')->cascadeOnDelete();
            $t->date('dal');
            $t->date('al');
            $t->string('destinazione', 120);
            $t->string('scuola', 160)->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('periodi_estero');
        Schema::dropIfExists('crediti_precedenti');
    }
};
