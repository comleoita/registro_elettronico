<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sito_file', function (Blueprint $t) {
            $t->string('etichetta', 200)->nullable();
            $t->string('parole', 250)->nullable();
            // Senza vincolo: SQLite dovrebbe ricreare la tabella, a cui altre fanno riferimento.
            $t->unsignedBigInteger('minisito_id')->nullable()->index();
        });
        // Le immagini già caricate restano dove sono, con lo stesso indirizzo: ricevono solo un nome e le parole con cui cercarle.
        DB::table('sito_file')->whereIn('mime', ['image/jpeg', 'image/png', 'image/gif', 'image/webp'])->orderBy('id')->each(function ($f) {
            DB::table('sito_file')->where('id', $f->id)->update(['etichetta' => mb_substr($f->descrizione ?: pathinfo($f->nome, PATHINFO_FILENAME), 0, 200), 'parole' => $f->cartella]);
        });
    }

    public function down(): void
    {
        Schema::table('sito_file', function (Blueprint $t) {
            $t->dropIndex(['minisito_id']);
            $t->dropColumn(['etichetta', 'parole', 'minisito_id']);
        });
    }
};
