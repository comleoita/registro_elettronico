<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Aule dedicate a una materia (DADA). Resta separata da "aula_materia", che indica i laboratori richiesti da una materia.
        Schema::create('aule_ambienti', function (Blueprint $t) {
            $t->id();
            $t->foreignId('aula_id')->constrained('aule')->cascadeOnDelete();
            $t->foreignId('materia_id')->constrained('materie')->cascadeOnDelete();
            $t->json('chi'); // classi che la usano, nelle stesse forme delle regole di disposizione
            $t->unique(['aula_id', 'materia_id']);
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('aule_ambienti');
        DB::table('impostazioni')->whereIn('chiave', ['dada_attiva', 'dada_ripiego'])->delete();
    }
};
