<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Uno studente maggiorenne prenota i colloqui da sé: in quel caso il genitore resta vuoto. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('prenotazioni_colloqui', fn (Blueprint $t) => $t->unsignedBigInteger('genitore_id')->nullable()->change());
    }

    public function down(): void
    {
        DB::table('prenotazioni_colloqui')->whereNull('genitore_id')->delete();
        Schema::table('prenotazioni_colloqui', fn (Blueprint $t) => $t->unsignedBigInteger('genitore_id')->nullable(false)->change());
    }
};
