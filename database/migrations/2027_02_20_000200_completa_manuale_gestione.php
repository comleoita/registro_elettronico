<?php

use App\Models\Modello;
use App\Support\TestoFormattato;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Il modello del manuale ha nuovi capitoli. Il testo cambia solo se la scuola non l'ha modificato;
     * altrimenti resta il suo e la versione nuova si ritrova con "Ripristina l'originale".
     */
    public function up(): void
    {
        $nuovo = TestoFormattato::pulisci(file_get_contents(resource_path('modelli/manuale_protocollo.html')));
        foreach (DB::table('modelli')->where(['tipo' => 'manuale_protocollo', 'di_sistema' => true])->get() as $m) {
            DB::table('modelli')->where('id', $m->id)->update(['originale' => $nuovo] + ($m->testo === $m->originale ? ['testo' => $nuovo] : []));
        }
        Modello::installa(['manuale_protocollo']);
    }
};
