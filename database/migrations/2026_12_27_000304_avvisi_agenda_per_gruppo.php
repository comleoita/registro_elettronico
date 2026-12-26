<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// L'avviso raggiunge solo chi è interessato dall'evento, anche quando l'evento è già stato eliminato.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('avvisi_agenda', function (Blueprint $t) {
            $t->unsignedBigInteger('gruppo_id')->nullable();
            $t->unsignedBigInteger('materia_id')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('avvisi_agenda', fn (Blueprint $t) => $t->dropColumn(['gruppo_id', 'materia_id']));
    }
};
