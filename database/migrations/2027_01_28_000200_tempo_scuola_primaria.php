<?php

use App\Services\CaricaIndirizzi;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Quadri della primaria per il tempo scuola di 24, 30 e 40 ore, accanto a quello di 27. */
return new class extends Migration
{
    public function up(): void
    {
        if (! DB::table('indirizzi')->where('codice', 'SP-40')->exists()) {
            (new CaricaIndirizzi)->esegui();
        }
    }

    public function down(): void
    {
        $id = DB::table('indirizzi')->whereIn('codice', ['SP-24', 'SP-30', 'SP-40'])->whereNotIn('id', DB::table('classi')->whereNotNull('indirizzo_id')->select('indirizzo_id'))->pluck('id');
        DB::table('quadri_orari')->whereIn('indirizzo_id', $id)->delete();
        DB::table('indirizzi')->whereIn('id', $id)->delete();
    }
};
