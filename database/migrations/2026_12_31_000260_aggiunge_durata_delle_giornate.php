<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Quante ore al massimo fa una classe in ogni giorno: nella stessa scuola un indirizzo può uscire alla quinta ora e un altro all'ottava. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('classi', fn (Blueprint $t) => $t->json('ore_giorni')->nullable());
    }

    public function down(): void
    {
        Schema::table('classi', fn (Blueprint $t) => $t->dropColumn('ore_giorni'));
    }
};
