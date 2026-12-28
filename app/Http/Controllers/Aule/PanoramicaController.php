<?php

namespace App\Http\Controllers\Aule;

use App\Http\Controllers\Controller;
use App\Models\Aula;
use App\Models\Aule\Piano;
use App\Models\Aule\Proposta;
use App\Models\Classe;
use App\Services\Aule\Ambienti;

/** Pagina iniziale del modulo: che cosa si può fare e a che punto si è. */
class PanoramicaController extends Controller
{
    public function __invoke()
    {
        $classi = Classe::correnti()->get();
        $senza = $classi->whereNull('aula_id');
        $senza = $senza->count() - count((new Ambienti)->senzaAulaFissa($senza));
        $aule = Aula::where('attiva', true)->withExists('spazio')->get();
        $uso = Proposta::where('anno_scolastico_id', anno_corrente()?->id)->whereNotNull('confermata_il')->first();
        $piani = Piano::has('spazi')->count();

        return view('aule.index', [
            'numeri' => ['Aule' => $aule->where('tipo', 'aula')->count(), 'Classi' => $classi->count(), 'Classi senza aula' => $senza],
            'passi' => array_filter([
                ['Disegno della scuola', route('aule.disegno'), $piani ? ($piani === 1 ? 'Un piano disegnato' : "$piani piani disegnati").', '.$aule->where('spazio_exists', true)->count().' locali su '.$aule->count() : 'Da iniziare. Serve per vedere dove sono le aule e per calcolare posti e distanze.'],
                ['Aule e capienza', route('aule.capienza'), $aule->whereNotNull('capienza_confermata_il')->count().' capienze confermate su '.$aule->count()],
                ['Disposizione delle classi', route('aule.disposizione'), $uso ? "In uso: {$uso->nome}" : 'Il registro propone un\'aula per ogni classe, con le tue regole.'],
                modulo('orario') ? ['Aule per materia (DADA)', route('aule.dada'), Ambienti::attivi() ? count((new Ambienti)->aule()).' aule dedicate' : 'Facoltativo: le classi si spostano nelle aule delle materie.'] : null,
                ['Planimetrie da stampare', route('aule.stampe'), 'Piante in A4 e A3 ed elenco delle classi da appendere.'],
                ['Che cosa vedono gli esterni', route('aule.esterni'), ($n = $aule->where('pubblica', true)->count()) === 1 ? 'Un\'aula visibile' : "$n aule visibili"],
            ]),
        ]);
    }
}
