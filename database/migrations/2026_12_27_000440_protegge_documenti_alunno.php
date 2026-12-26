<?php

use App\Services\ArchivioRiservato;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** I file già caricati si cifrano uno alla volta: l'originale si elimina solo dopo aver riletto la copia cifrata. */
    public function up(): void
    {
        Schema::table('allegati', fn (Blueprint $t) => $t->boolean('cifrato')->default(false)->after('dimensione'));
        Schema::table('documenti_alunno', fn (Blueprint $t) => $t->boolean('riservato')->default(true)->after('titolo'));
        app(ArchivioRiservato::class)->cifraTutti();
    }

    public function down(): void
    {
        app(ArchivioRiservato::class)->decifraTutti();
        Schema::table('documenti_alunno', fn (Blueprint $t) => $t->dropColumn('riservato'));
        Schema::table('allegati', fn (Blueprint $t) => $t->dropColumn('cifrato'));
    }
};
