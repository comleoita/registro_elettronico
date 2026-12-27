<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('elezioni', fn (Blueprint $t) => $t->json('seggio')->nullable());
        // Si svuota insieme al codice quando l'elettore vota: non resta traccia di quando ha votato.
        Schema::table('elezioni_elettori', fn (Blueprint $t) => $t->dateTime('codice_scade')->nullable());
    }

    public function down(): void
    {
        Schema::table('elezioni', fn (Blueprint $t) => $t->dropColumn('seggio'));
        Schema::table('elezioni_elettori', fn (Blueprint $t) => $t->dropColumn('codice_scade'));
    }
};
