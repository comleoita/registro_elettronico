<?php

namespace App\Http\Controllers\Mensa;

use App\Http\Controllers\Controller;
use App\Models\Mensa\Iscrizione;
use App\Models\Mensa\Pasto;
use App\Services\EsportaTabella;
use App\Services\Mensa;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** Foglio per la cucina e conteggio mensile dei pasti. */
class CucinaController extends Controller
{
    public function __construct(private Mensa $mensa) {}

    public function cucina(Request $request)
    {
        $data = ($request->date('data') ?? today())->startOfDay();

        return view('mensa.cucina', ['data' => $data, 'righe' => $this->mensa->foglio($data), 'piatto' => $this->mensa->piatto($data), 'mensa' => $this->mensa]);
    }

    public function esportaCucina(Request $request, string $formato, EsportaTabella $esporta)
    {
        $data = ($request->date('data') ?? today())->startOfDay();
        $righe = $this->mensa->foglio($data);
        // Il foglio da appendere in cucina ha un'impaginazione sua; Excel e CSV restano tabelle.
        if ($formato === 'pdf') {
            return Pdf::loadView('pdf.mensa_cucina', ['titolo' => 'Mensa del '.$data->format('d/m/Y'), 'righe' => $righe, 'piatto' => $this->mensa->piatto($data), 'mensa' => $this->mensa])
                ->setPaper('a4')->download('mensa-'.$data->format('Ymd').'.pdf');
        }
        $diete = fn ($s, $a) => [collect($s)->map(fn ($d) => "{$d['chi']}: {$d['indicazione']}")->join('; '), collect($a)->map(fn ($n, $i) => "$i: $n")->join('; ')];
        $totale = fn (string $nome, Collection $r) => [$nome, '', '', '', $r->sum('pasti'), $r->sum('da_casa'), $r->sum('adulti'), '', '', ''];
        $tabella = $righe->groupBy(fn ($r) => $r->classe->sede ?? '')->flatMap(fn ($g, $sede) => [
            ...$g->map(fn ($r) => [$sede, $r->turno?->nome, $this->mensa->oraPasto($r->turno), $r->classe->nome, $r->pasti, $r->da_casa, $r->adulti, ...$diete($r->sanitarie, $r->altre), $r->confermata ? 'confermato' : 'previsto']),
            $totale('Totale '.($sede ?: 'scuola'), $g),
        ]);
        if ($righe->pluck('classe.sede')->unique()->count() > 1) {
            $tabella->push($totale('Totale generale', $righe));
        }

        return $esporta->risposta($formato, 'Mensa del '.$data->format('d-m-Y'), ['Plesso', 'Turno', 'Ora', 'Classe', 'Pasti', 'Da casa', 'Adulti', 'Diete sanitarie', 'Altre diete (quante)', 'Stato'], $tabella);
    }

    public function conteggi(Request $request)
    {
        $mese = $this->mese($request);

        return view('mensa.conteggi', ['mese' => $mese, 'righe' => $this->mensa->conteggi($mese), 'mancanti' => $this->senzaConferma($mese)]);
    }

    public function esportaConteggi(Request $request, string $formato, EsportaTabella $esporta)
    {
        $mese = $this->mese($request);
        // Il codice fiscale serve a chi fattura; lo scarica solo chi nel registro già lo vede.
        $cf = $request->user()->gestione();
        $euro = fn (?float $v) => $v === null ? '' : number_format($v, 2, ',', '');

        return $esporta->risposta($formato, 'Pasti di '.$mese->format('m-Y'), ['Alunno', ...($cf ? ['Codice fiscale'] : []), 'Classe', 'Plesso', 'Pasti', 'Pasti da casa', 'Fascia', 'Prezzo', 'Totale'],
            $this->mensa->conteggi($mese)->map(fn ($r) => [$r->alunno->nominativo, ...($cf ? [$r->alunno->codice_fiscale] : []), $r->classe?->nome, $r->classe?->sede, $r->pasti, $r->da_casa, $r->fascia, $euro($r->prezzo), $euro($r->totale)]));
    }

    /** Giorni passati del mese in cui nessuna classe ha confermato le presenze, pur avendo iscritti. @return list<string> */
    private function senzaConferma(Carbon $mese): array
    {
        $anno = anno_corrente();
        $iscrizioni = Iscrizione::where('anno_scolastico_id', $anno?->id)->get();
        $confermati = Pasto::whereNotNull('alunno_id')->whereBetween('data', [$mese->format('Y-m-d'), $mese->copy()->endOfMonth()->format('Y-m-d')])->distinct()->pluck('data')->map(fn ($d) => $d->format('Y-m-d'))->flip();
        $mancanti = [];
        for ($g = $mese->copy(); $g <= $mese->copy()->endOfMonth() && $g < today(); $g->addDay()) {
            if (! isset($confermati[$g->format('Y-m-d')]) && $this->mensa->giornoDiScuola($g) && $iscrizioni->contains(fn ($i) => $i->vale($g))) {
                $mancanti[] = $g->format('d/m');
            }
        }

        return $mancanti;
    }

    private function mese(Request $request): Carbon
    {
        $m = (string) $request->query('mese');

        return preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $m) ? Carbon::parse("$m-01") : today()->startOfMonth();
    }
}
