<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const TABELLE = ['delibere', 'incarichi', 'fsl_percorsi', 'consegne_credenziali'];

    public function up(): void
    {
        Schema::table('modelli', fn (Blueprint $t) => $t->boolean('principale')->default(false));
        // Se il modello non c'è più si usa quello principale.
        foreach (self::TABELLE as $tabella) {
            Schema::table($tabella, fn (Blueprint $t) => $t->unsignedBigInteger('modello_id')->nullable());
        }
        Schema::table('elezioni', fn (Blueprint $t) => $t->json('modelli')->nullable());
    }

    public function down(): void
    {
        Schema::table('elezioni', fn (Blueprint $t) => $t->dropColumn('modelli'));
        foreach (self::TABELLE as $tabella) {
            Schema::table($tabella, fn (Blueprint $t) => $t->dropColumn('modello_id'));
        }
        Schema::table('modelli', fn (Blueprint $t) => $t->dropColumn('principale'));
    }
};
