<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Api\Risorse\ClasseVirtuale;
use App\Models\Alunno;
use App\Models\Corsi\Annuncio;
use App\Models\Corsi\Corso;
use App\Models\Corsi\Elemento;
use App\Services\Azioni\Bacheca;
use App\Services\Azioni\Consegne;
use App\Services\Azioni\Corsi;
use App\Services\Azioni\ElementiCorso;
use Illuminate\Http\Request;

class CorsiController extends ApiController
{
    public function __construct(private Corsi $corsi, private ElementiCorso $elementi) {}

    public function index(Request $request)
    {
        $d = $this->corsi->index($request);
        $scadenze = ($d['daFare'] ?? null) ? $d['daFare']['ritardo']->concat($d['daFare']['settimana'])->concat($d['daFare']['dopo'])->countBy('corso_id') : [];

        return $this->lista($d['corsi']->concat($d['liberi'] ?? []), fn ($c) => ClasseVirtuale::riga($c) + ['da_fare' => isset($d['attese']) ? null : ($scadenze[$c->id] ?? 0), 'da_correggere' => isset($d['attese']) ? (int) ($d['attese'][$c->id] ?? 0) : null]);
    }

    public function daFare(Request $request)
    {
        $d = $this->corsi->daFare($request);
        $gruppo = fn ($g) => self::tutte($d['gruppi'][$g] ?? [], fn ($e) => ClasseVirtuale::elemento($e, true));

        return $this->dati(['studente' => ClasseVirtuale::alunno($d['alunno']), 'in_ritardo' => $gruppo('ritardo'), 'questa_settimana' => $gruppo('settimana'), 'piu_avanti' => $gruppo('dopo'), 'consegnati' => $gruppo('consegnati'), 'restituiti' => $gruppo('restituiti')]);
    }

    public function daCorreggere(Request $request)
    {
        return $this->lista($this->corsi->daCorreggere($request)['elementi'], fn ($e) => ClasseVirtuale::elemento($e, false));
    }

    public function show(Request $request, Corso $corso)
    {
        $d = $this->corsi->show($request, $corso);

        return $this->dati(ClasseVirtuale::riga($corso) + ['gestisce' => $d['gestisce'], 'commenta' => $d['commenta'], 'prossimi' => self::tutte($d['prossimi'], fn ($e) => ClasseVirtuale::elemento($e, false))]);
    }

    public function annunci(Request $request, Corso $corso)
    {
        $d = $this->corsi->show($request, $corso);

        return $this->pagine($d['annunci'], fn ($a) => ClasseVirtuale::annuncio($a, $request->user(), $d['gestisce'], $d['commenta']));
    }

    public function pubblica(Request $request, Corso $corso, Bacheca $bacheca)
    {
        return $this->riuscita($bacheca->pubblica($request, $corso));
    }

    public function persone(Request $request, Corso $corso)
    {
        $u = $request->user();
        $this->consenti($corso->commenta($u));

        return $this->dati($corso->nominabili($u)->pluck('nome')->all());
    }

    public function commenta(Request $request, Annuncio $annuncio, Bacheca $bacheca)
    {
        return $this->riuscita($bacheca->commenta($request, $annuncio));
    }

    public function lezioni(Request $request, Corso $corso)
    {
        $d = $this->elementi->lezioni($request, $corso);
        $famiglia = $request->user()->famiglia();
        $gruppi = [[null, null], ...$d['argomenti']->map(fn ($a) => [$a->id, $a->titolo])->all()];

        return $this->lista(array_filter($gruppi, fn ($g) => isset($d['elementi'][$g[0] ?? 0]) || ($d['gestisce'] && $g[0])), fn ($g) => ['id' => $g[0], 'titolo' => $g[1], 'elementi' => self::tutte($d['elementi'][$g[0] ?? 0] ?? [], fn ($e) => ClasseVirtuale::elemento($e, $famiglia))]);
    }

    public function compiti(Request $request, Corso $corso)
    {
        $d = $this->elementi->compiti($request, $corso);
        $riga = fn ($e) => ClasseVirtuale::elemento($e, $request->user()->famiglia());

        return $this->dati(['attivi' => self::tutte($d['attivi'], $riga), 'passati' => self::tutte($d['passati'], $riga)]);
    }

    public function valutazioni(Request $request, Corso $corso)
    {
        $d = $this->corsi->valutazioni($request, $corso);

        return $this->lista($d['alunni'], fn ($a) => ClasseVirtuale::valutazioni($a, $d['elementi']));
    }

    public function elemento(Request $request, Elemento $elemento)
    {
        return $this->dati(ClasseVirtuale::completo($this->elementi->show($request, $elemento), $request->user()));
    }

    public function consegna(Request $request, Elemento $elemento, Consegne $consegne)
    {
        return $this->riuscita($consegne->salva($request, $elemento));
    }

    public function ritira(Request $request, Elemento $elemento, Consegne $consegne)
    {
        return $this->riuscita($consegne->ritira($request, $elemento));
    }

    public function messaggio(Request $request, Elemento $elemento, Alunno $alunno, Consegne $consegne)
    {
        return $this->riuscita($consegne->messaggio($request, $elemento, $alunno));
    }
}
