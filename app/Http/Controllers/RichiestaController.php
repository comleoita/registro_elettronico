<?php

namespace App\Http\Controllers;

use App\Models\Classe;
use App\Models\Modulo;
use App\Models\Richiesta;
use App\Services\Azioni\Richieste;
use App\Services\CopieProtocollate;
use App\Services\DocumentiProtocollo;
use App\Services\EsportaTabella;
use App\Support\Campi;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/** Richieste online: invio, decisione, storico e registrazione nel registro di classe. */
class RichiestaController extends Controller
{
    public function __construct(private Richieste $azioni) {}

    public function index(Request $request)
    {
        $dati = $this->azioni->index($request);

        return view(isset($dati['classi']) ? 'moduli.richieste.gestione' : 'moduli.richieste.index', $dati);
    }

    public function esporta(Request $request, string $formato, EsportaTabella $esporta)
    {
        $this->consenti($request->user()->personale());
        $righe = $this->azioni->elenco($request)->get();
        // Un PDF con centinaia di righe esaurisce la memoria del server.
        if ($formato === 'pdf' && $righe->count() > 400) {
            return back()->withErrors('Per il PDF restringi l\'elenco con i filtri, oppure scarica Excel o CSV.');
        }
        // Con un solo modulo si esportano anche le risposte, una colonna per domanda.
        $campi = $request->integer('modulo') ? $righe->flatMap(fn ($r) => Campi::normalizza($r->campi))->unique('id')->values() : collect();

        return $esporta->risposta($formato, 'Richieste'.($campi->isNotEmpty() ? ' - '.$righe->first()->titolo : ''), ['N.', 'Inviata il', 'Modulo', 'Studente', 'Classe', 'Inviata da', 'Periodo', 'Permesso', 'Stato', 'Decisa da', ...$campi->pluck('etichetta')],
            $righe->map(fn ($r) => [$r->id, $r->created_at->format('d/m/Y H:i'), $r->titolo, $r->alunno?->nominativo, $r->classe?->nome, $r->autore->nominativo, $r->periodo, $r->permesso, $r->stato_testo, $r->decisore?->nominativo,
                ...$campi->map(fn ($c) => Campi::leggibile($c, $r->risposte[$c['id']] ?? null))]));
    }

    public function create(Request $request, Modulo $modulo)
    {
        $u = $request->user();
        $this->consenti($modulo->inviabileDa($u));
        if ($modulo->codice === 'gita') {
            return redirect()->route('moduli.autorizzazioni.create');
        }

        return view('moduli.richieste.form', $this->azioni->modulo($request, $modulo));
    }

    public function store(Request $request, Modulo $modulo)
    {
        return $this->prosegui($this->azioni->store($request, $modulo));
    }

    public function show(Request $request, Richiesta $richiesta)
    {
        return view('moduli.richieste.show', $this->azioni->show($request, $richiesta));
    }

    public function pdf(Request $request, Richiesta $richiesta)
    {
        $this->consenti($richiesta->riservataA($request->user()));

        $nome = "richiesta-{$richiesta->id}.pdf";
        $r = $richiesta->load(['alunno', 'classe', 'autore', 'passaggi.user', 'allegati', 'annoScolastico']);

        return app(CopieProtocollate::class)->scarica(DocumentiProtocollo::tipoRichiesta($r, in_array($r->stato, ['accolta', 'respinta'], true)), $r, $nome, fn () => Pdf::loadView('pdf.richiesta', ['r' => $r])->download($nome), assegna: $r->stato !== 'annullata' && ($r->regole['protocolla'] ?? true));
    }

    public function decidi(Request $request, Richiesta $richiesta)
    {
        return $this->prosegui($this->azioni->decidi($request, $richiesta));
    }

    public function annulla(Request $request, Richiesta $richiesta)
    {
        return $this->prosegui($this->azioni->annulla($request, $richiesta));
    }

    public function archivia(Request $request, Richiesta $richiesta)
    {
        return $this->prosegui($this->azioni->archivia($request, $richiesta));
    }

    /** Accoglie o archivia più richieste insieme, saltando quelle che non si possono trattare. */
    public function insieme(Request $request)
    {
        return $this->prosegui($this->azioni->insieme($request));
    }

    /** Dal registro di classe: segna l'uscita o l'entrata già autorizzata, giustificata da chi l'ha chiesta. */
    public function registra(Request $request, Richiesta $richiesta, Classe $classe)
    {
        return $this->prosegui($this->azioni->registra($request, $richiesta, $classe));
    }

    /** Verbali delle prove di evacuazione di un giorno e classi che mancano. */
    public function evacuazione(Request $request)
    {
        $this->consenti($request->user()->gestione());

        return view('moduli.richieste.evacuazione', $this->riepilogo($request));
    }

    private function riepilogo(Request $request): array
    {
        $verbali = Richiesta::with('autore')->where('codice', Modulo::EVACUAZIONE)->where('stato', '!=', 'annullata')->where('anno_scolastico_id', anno_corrente()?->id);
        $giorni = (clone $verbali)->reorder()->distinct()->orderByDesc('dal')->pluck('dal')->map->format('Y-m-d')->unique()->values();
        $giorno = Carbon::parse($request->date('giorno') ?? $giorni->first() ?? today())->startOfDay();
        $del = $verbali->where('dal', $giorno->format('Y-m-d'))->get()->keyBy('classe_id');

        return ['giorno' => $giorno, 'giorni' => $giorni, 'classi' => Classe::correnti()->with('coordinatore')->get(), 'verbali' => $del,
            'totali' => collect(['presenti', 'dispersi', 'feriti'])->mapWithKeys(fn ($k) => [$k => (int) $del->sum(fn ($v) => (int) ($v->risposte[$k] ?? 0))])->all()];
    }

    public function esportaEvacuazione(Request $request, string $formato, EsportaTabella $esporta)
    {
        $this->consenti($request->user()->gestione());
        $d = $this->riepilogo($request);

        return $esporta->risposta($formato, 'Prova di evacuazione del '.$d['giorno']->format('d-m-Y'), ['Classe', 'Verbale', 'Docente', 'Allarme', 'Arrivo', 'Punto di raccolta', 'Presenti', 'Dispersi', 'Feriti'],
            $d['classi']->map(function ($c) use ($d) {
                $v = $d['verbali'][$c->id] ?? null;

                return [$c->nome_completo, $v ? 'Consegnato' : 'Manca', $v?->autore->nominativo, ...array_map(fn ($k) => $v?->risposte[$k] ?? '', ['allarme', 'arrivo', 'punto', 'presenti', 'dispersi', 'feriti'])];
            }));
    }
}
