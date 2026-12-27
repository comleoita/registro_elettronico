<?php

use App\Models\Modello;
use App\Support\TestoFormattato;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        Modello::installa(['convenzione_fsl', 'patto_fsl']);

        // Il documento del 15 maggio riceve l'elenco delle attività; un modello già modificato dalla scuola non si tocca.
        $m = DB::table('modelli')->where('tipo', 'documento_maggio')->where('di_sistema', true)->first();
        if ($m && $m->testo === $m->originale && ! str_contains($m->testo, '[formazione_lavoro]')) {
            $testo = TestoFormattato::pulisci(file_get_contents(resource_path('modelli/documento_maggio.html')));
            DB::table('modelli')->where('id', $m->id)->update(['testo' => $testo, 'originale' => $testo]);
        }
    }

    public function down(): void
    {
        DB::table('modelli')->whereIn('tipo', ['convenzione_fsl', 'patto_fsl'])->delete();
    }
};
