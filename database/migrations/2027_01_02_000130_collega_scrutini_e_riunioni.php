<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('scrutinio_voti', function (Blueprint $t) {
            // Sufficienza raggiunta con un lieve aiuto: nel tabellone ha l'asterisco.
            $t->boolean('aiuto')->default(false);
            // Prova di recupero chiesta dal docente nello scrutinio finale.
            $t->string('prova', 20)->nullable();
        });
        // Scrutinio differito: stessa classe e stesso periodo di quello finale, con una riunione propria.
        Schema::table('riunioni', fn (Blueprint $t) => $t->boolean('integrativo')->default(false));
    }

    public function down(): void
    {
        Schema::table('riunioni', fn (Blueprint $t) => $t->dropColumn('integrativo'));
        Schema::table('scrutinio_voti', fn (Blueprint $t) => $t->dropColumn(['aiuto', 'prova']));
    }
};
