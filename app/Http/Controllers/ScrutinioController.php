<?php

namespace App\Http\Controllers;

use App\Models\Alunno;
use App\Models\AssenzaDocente;
use App\Models\Cattedra;
use App\Models\CertificazioneCompetenze;
use App\Models\Classe;
use App\Models\Docente;
use App\Models\Materia;
use App\Models\Periodo;
use App\Models\Riunione;
use App\Models\Scrutinio;
use App\Models\ScrutinioEsito;
use App\Models\ScrutinioVoto;
use App\Services\Calendario\Recuperi;
use App\Services\CopieProtocollate;
use App\Services\CreditiTriennio;
use App\Services\CriteriCredito;
use App\Services\DocumentiProtocollo;
use App\Services\EsportaTabella;
use App\Services\Frequenza;
use App\Services\GestoreScrutinio;
use App\Services\LettureScrutinio;
use App\Services\Obiettivi;
use App\Services\Pagella;
use App\Services\Protocollo;
use App\Services\SeduteScrutinio;
use App\Support\CreditoScolastico;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class ScrutinioController extends Controller
{
    public function __construct(private GestoreScrutinio $gestore, private Frequenza $frequenza, private SeduteScrutinio $sedute, private CriteriCredito $criteri, private CreditiTriennio $triennio) {}

    public function index(Request $request)
    {
        $u = $request->user();
        $scrutini = Scrutinio::whereIn('classe_id', Classe::correnti()->reorder()->select('id'))->with(['presenze.docente', 'classe', 'periodo'])->get()->keyBy(fn ($s) => $s->classe_id.'-'.$s->periodo_id);

        return view('scrutini.index', [
            'periodi' => anno_corrente()?->periodi ?? collect(),
            'cattedre' => $u->cattedreAttive()->filter(fn ($c) => $u->propone($c)),
            'classi' => Classe::correnti()->with('coordinatore')->get()->filter(fn ($c) => $u->gestione() || $u->coordina($c) || $u->insegnaIn($c)),
            'rappresentati' => ! $u->docente ? collect() : $scrutini->filter(fn ($s) => $s->presenze->contains(fn ($p) => ! $p->presente && $p->sostituito_da_id === $u->docente->id)),
            'scrutini' => $scrutini, 'convoca' => $u->gestisceRiunioni(),
            'riunioni' => Riunione::where('anno_scolastico_id', anno_corrente()?->id)->whereNotNull('periodo_id')->where('integrativo', false)->whereNotIn('stato', ['calendarizzata', 'annullata'])->get()->keyBy(fn ($r) => $r->classe_id.'-'.$r->periodo_id),
        ]);
    }

    /* ---------- Proposte di voto del docente ---------- */

    public function proposte(Request $request, Cattedra $cattedra, Periodo $periodo)
    {
        $this->consenti($request->user()->propone($cattedra));
        if (! $s = $this->gestore->aperto($cattedra->classe, $periodo)) {
            return $this->daAprire($cattedra->classe);
        }

        return view('scrutini.proposte', [
            'cattedra' => $cattedra, 'scrutinio' => $s, 'alunni' => $this->alunniMateria($s, $cattedra),
            'medie' => $this->gestore->medie($s, $cattedra->materia_id), 'ore' => $this->gestore->oreAssenza($s, $cattedra->materia_id),
            'voti' => $s->voti()->where('materia_id', $cattedra->materia_id)->get()->keyBy('alunno_id'),
            'elementi' => $cattedra->civica() ? $this->gestore->elementi($s, $cattedra->materia_id) : null,
        ]);
    }

    private function alunniMateria(Scrutinio $s, Cattedra $cattedra)
    {
        return $this->gestore->alunni($s)->filter(fn ($a) => $cattedra->riguarda($a));
    }

    public function salvaProposte(Request $request, Cattedra $cattedra, Periodo $periodo)
    {
        $this->consenti($request->user()->propone($cattedra));
        $s = $this->gestore->aperto($cattedra->classe, $periodo);
        abort_unless($s, 422, 'Lo scrutinio non è ancora aperto.');
        abort_if($s->chiuso(), 422, 'Lo scrutinio è chiuso.');
        $dati = $request->validate([
            'righe' => 'required|array',
            'righe.*.proposto' => 'nullable|integer|between:1,10',
            'righe.*.ore_assenza' => 'nullable|integer|between:0,999',
            'righe.*.recupero' => ['nullable', Rule::in(array_keys(config('registro.tipi_recupero')))],
            'righe.*.carenze' => 'nullable|string|max:2000', 'righe.*.aiuto' => 'nullable|boolean', 'righe.*.prova' => ['nullable', Rule::in(array_keys(config('registro.tipi_prova')))],
        ]);
        $ammessi = $this->alunniMateria($s, $cattedra)->pluck('id')->all();
        DB::transaction(function () use ($dati, $ammessi, $s, $cattedra) {
            foreach ($dati['righe'] as $id => $r) {
                if (in_array((int) $id, $ammessi, true)) {
                    $this->gestoreRiga($s, (int) $id, $cattedra->materia_id, $r);
                }
            }
        });

        return $this->fatto('Proposte di voto salvate.');
    }

    private function gestoreRiga(Scrutinio $s, int $alunno, int $materia, array $r): void
    {
        $campi = array_intersect_key($r, array_flip(['proposto', 'definitivo', 'non_classificato', 'ore_assenza', 'recupero', 'carenze', 'aiuto', 'prova']));
        $voto = $campi['definitivo'] ?? $campi['proposto'] ?? null;
        if ($voto !== null && (int) $voto !== 6) {
            $campi['aiuto'] = false;
        }
        if ($voto !== null && $voto >= 6) {
            $campi['recupero'] = $campi['carenze'] = $campi['prova'] = null;
        }
        ScrutinioVoto::updateOrCreate(['scrutinio_id' => $s->id, 'alunno_id' => $alunno, 'materia_id' => $materia], $campi);
    }

    /* ---------- Tabellone del Consiglio di classe ---------- */

    public function apri(Request $request, Classe $classe, Periodo $periodo)
    {
        $u = $request->user();
        $this->consenti($u->gestione() || $u->coordina($classe) || $u->insegnaIn($classe));

        return ($s = $this->gestore->aperto($classe, $periodo)) ? redirect()->route('scrutini.show', $s) : $this->daAprire($classe);
    }

    private function daAprire(Classe $classe)
    {
        return redirect()->route('scrutini.index')->withErrors("Lo scrutinio della {$classe->nome} non è ancora aperto: si apre quando viene convocato il Consiglio di classe.");
    }

    /** Apertura senza convocazione, per una o più classi: la decide la dirigenza. */
    public function apertura(Request $request)
    {
        $this->consenti($request->user()->dirigenza());
        $dati = $request->validate(['periodo_id' => ['required', Rule::in(anno_corrente()?->periodi->pluck('id') ?? [])], 'classi' => 'required|array', 'classi.*' => Rule::in(Classe::correnti()->pluck('classi.id'))], ['classi.required' => 'Scegli almeno una classe.']);
        $periodo = Periodo::find($dati['periodo_id']);
        $nuovi = Classe::whereIn('id', $dati['classi'])->get()->filter(fn ($c) => $this->gestore->apri($c, $periodo)->wasRecentlyCreated)->count();

        return $this->fatto("Scrutini aperti: $nuovi. I docenti possono proporre i voti.");
    }

    private function dati(Scrutinio $s): array
    {
        $s->loadMissing(['classe', 'periodo', 'segretario']);
        $alunni = $this->gestore->alunni($s);
        $voti = $s->voti()->with('materia')->get()->groupBy('alunno_id');
        $esiti = $s->esiti()->get()->keyBy('alunno_id');

        return [
            'scrutinio' => $s, 'alunni' => $alunni, 'materie' => $s->materie(),
            'voti' => $voti->map(fn ($v) => $v->keyBy('materia_id')), 'esiti' => $esiti,
            'medie' => $alunni->mapWithKeys(fn ($a) => [$a->id => $this->gestore->media($voti[$a->id] ?? collect(), $esiti[$a->id] ?? null)]),
            'frequenza' => $this->frequenza->riepilogo($s->classe, $alunni),
            'triennio' => $s->periodo->finale ? $this->triennio->riepilogo($s->classe, $alunni, $esiti) : collect(), 'estero' => $this->gestore->estero($s),
        ];
    }

    public function show(Request $request, Scrutinio $scrutinio)
    {
        $this->consenti($request->user()->vedeScrutinio($scrutinio));

        return view('scrutini.show', $this->dati($scrutinio) + $this->composizione($scrutinio) + [
            'gestisce' => $request->user()->gestisceScrutinio($scrutinio),
            'problemi' => $scrutinio->chiuso() ? [] : $this->gestore->problemi($scrutinio),
        ]);
    }

    private function modificabile(Request $request, Scrutinio $s): void
    {
        $this->consenti($request->user()->gestisceScrutinio($s));
        abort_if($s->chiuso(), 422, 'Lo scrutinio è chiuso: solo la dirigenza può riaprirlo.');
    }

    public function importa(Request $request, Scrutinio $scrutinio)
    {
        $this->modificabile($request, $scrutinio);

        return $this->fatto($this->gestore->importaProposte($scrutinio, $request->boolean('sovrascrivi')).' voti proposti copiati nei definitivi.');
    }

    public function alunno(Request $request, Scrutinio $scrutinio, Alunno $alunno)
    {
        $this->consenti($request->user()->vedeScrutinio($scrutinio));
        $dati = $this->dati($scrutinio);
        $elenco = $dati['alunni']->pluck('id')->values();
        $pos = $elenco->search($alunno->id);
        abort_if($pos === false, 404);
        $voti = $dati['voti'][$alunno->id] ?? collect();
        $esito = $dati['esiti'][$alunno->id] ?? null;
        $media = $dati['medie'][$alunno->id];
        $credito = $this->gestore->conCredito($scrutinio);
        $risultano = $credito ? $this->criteri->risultano($scrutinio, $alunno, $media, $dati['frequenza'][$alunno->id]['percentuale']) : [];

        return view('scrutini.alunno', [
            'scrutinio' => $scrutinio, 'alunno' => $alunno, 'voti' => $voti, 'esito' => $esito, 'media' => $media,
            'materie' => $scrutinio->classe->materiePer($alunno, $dati['materie']),
            'sostegno' => $request->user()->vedeSostegno($alunno) ? $alunno->cattedreSostegno()->with('docente')->where('classe_id', $scrutinio->classe_id)->get()->pluck('docente.nominativo')->unique() : collect(),
            'frequenza' => $dati['frequenza'][$alunno->id],
            'suggerimento' => $scrutinio->periodo->finale ? $this->gestore->suggerisci($scrutinio, $alunno, $voti, $esito, $dati['frequenza'][$alunno->id]) : null,
            'triennio' => $dati['triennio'][$alunno->id] ?? null, 'estero' => $dati['estero'][$alunno->id] ?? null,
            'conCredito' => $credito, 'banda' => $credito ? CreditoScolastico::banda($scrutinio->classe->anno, $media) : null,
            'criteri' => $this->criteri->elenco(), 'risultano' => $risultano, 'minimoCriteri' => $this->criteri->regole()['minimo'],
            'creditoProposto' => $credito ? CreditoScolastico::proposta($scrutinio->classe->anno, $media, $esito?->comportamento, $this->criteri->bastano($risultano)) : null,
            'precedente' => $elenco[$pos - 1] ?? null, 'successivo' => $elenco[$pos + 1] ?? null,
            'modifica' => $request->user()->gestisceScrutinio($scrutinio) && ! $scrutinio->chiuso(),
        ]);
    }

    /** Vincoli normativi fra comportamento ed esito. */
    private function incongruenze(Classe $classe, ?int $comp, ?string $esito): array
    {
        $errori = [];
        if ($comp !== null && $comp < 6 && in_array($esito, ['ammesso', 'ammesso_esame', 'sospeso'], true) && $classe->ordine !== 'primaria') {
            $errori[] = 'Con comportamento inferiore a sei decimi lo studente non può essere ammesso (L. 150/2024).';
        }
        if ($comp === 6 && $esito === 'ammesso' && $classe->ordine === 'secondo_grado') {
            $errori[] = 'Con comportamento pari a sei decimi il giudizio va sospeso in attesa dell\'elaborato di cittadinanza (L. 150/2024).';
        }
        if ($esito === 'sospeso' && ($classe->ordine !== 'secondo_grado' || $classe->terminale())) {
            $errori[] = 'La sospensione del giudizio è prevista solo nelle classi non terminali della secondaria di II grado.';
        }
        if ($esito === 'estero' && ($classe->ordine !== 'secondo_grado' || $classe->terminale())) {
            $errori[] = 'L\'anno di studio all\'estero riguarda solo le classi non terminali della secondaria di II grado.';
        }
        if ($esito && $classe->terminale() !== str_ends_with($esito, '_esame') && in_array($esito, ['ammesso', 'non_ammesso', 'ammesso_esame', 'non_ammesso_esame'], true)) {
            $errori[] = $classe->terminale() ? 'Per una classe terminale scegli un esito relativo all\'esame di Stato.' : 'L\'ammissione all\'esame riguarda solo le classi terminali.';
        }

        return $errori;
    }

    /** Modifica di un solo voto dal tabellone: chi gestisce lo scrutinio assegna il definitivo, il docente corregge la propria proposta. */
    public function salvaVoto(Request $request, Scrutinio $scrutinio, Alunno $alunno, Materia $materia)
    {
        $u = $request->user();
        $gestisce = $u->gestisceScrutinio($scrutinio);
        $this->consenti($gestisce || $u->proponeInScrutinio($scrutinio, $materia->id, $alunno));
        abort_if($scrutinio->chiuso(), 422, 'Lo scrutinio è chiuso: solo la dirigenza può riaprirlo.');
        abort_unless($this->gestore->alunni($scrutinio)->contains('id', $alunno->id) && $scrutinio->classe->materiePer($alunno)->contains('id', $materia->id), 404);
        $dati = $request->validate([
            'proposto' => 'nullable|integer|between:1,10', 'definitivo' => 'nullable|integer|between:1,10', 'non_classificato' => 'nullable|boolean',
            'ore_assenza' => 'nullable|integer|between:0,999', 'recupero' => ['nullable', Rule::in(array_keys(config('registro.tipi_recupero')))], 'carenze' => 'nullable|string|max:2000', 'prova' => ['nullable', Rule::in(array_keys(config('registro.tipi_prova')))],
        ]);
        $riga = ['aiuto' => $request->boolean('aiuto')] + array_intersect_key($dati, array_flip(['ore_assenza', 'recupero', 'carenze', 'prova']));
        $nc = $request->boolean('non_classificato');
        $riga += $gestisce ? ['definitivo' => $nc ? null : ($dati['definitivo'] ?? null), 'non_classificato' => $nc] : ['proposto' => $dati['proposto'] ?? null];
        $this->gestoreRiga($scrutinio, $alunno->id, $materia->id, $riga);

        return $this->controllaCredito($scrutinio, $alunno, "Voto di {$materia->nome} salvato.");
    }

    public function salvaComportamento(Request $request, Scrutinio $scrutinio, Alunno $alunno)
    {
        $this->modificabile($request, $scrutinio);
        abort_unless($this->gestore->alunni($scrutinio)->contains('id', $alunno->id), 404);
        $dati = $request->validate(['comportamento' => 'nullable|integer|between:1,10', 'giudizio_comportamento' => 'nullable|string|max:3000']);
        $comp = isset($dati['comportamento']) ? (int) $dati['comportamento'] : null;
        $esito = $scrutinio->esiti()->where('alunno_id', $alunno->id)->value('esito');
        if ($errori = $this->incongruenze($scrutinio->classe, $comp, $esito)) {
            return back()->withInput()->withErrors($errori);
        }
        ScrutinioEsito::updateOrCreate(['scrutinio_id' => $scrutinio->id, 'alunno_id' => $alunno->id], ['comportamento' => $comp, 'giudizio_comportamento' => $dati['giudizio_comportamento'] ?? null]);

        return $this->controllaCredito($scrutinio, $alunno, 'Comportamento salvato.');
    }

    /** Se la nuova media porta il credito fuori banda, il credito va riassegnato. */
    private function controllaCredito(Scrutinio $s, Alunno $alunno, string $messaggio)
    {
        $e = $s->esiti()->where('alunno_id', $alunno->id)->first();
        if ($e?->credito !== null) {
            $media = $this->gestore->media($s->voti()->with('materia')->where('alunno_id', $alunno->id)->get(), $e);
            // Il criterio sulla parte decimale cade da solo se la media scende.
            $criteri = array_values(array_filter($e->criteri_credito ?? [], fn ($c) => $c !== CriteriCredito::AUTOMATICI['decimale'] || CreditoScolastico::decimale($media)));
            if ($this->criteri->errore($s->classe->anno, $media, $e->comportamento, $e->credito, $criteri)) {
                $e->update(['credito' => null, 'criteri_credito' => null]);
                $messaggio .= ' La media è cambiata: il credito scolastico va assegnato di nuovo.';
            }
        }

        return $this->fatto($messaggio);
    }

    public function salvaAlunno(Request $request, Scrutinio $scrutinio, Alunno $alunno)
    {
        $this->modificabile($request, $scrutinio);
        abort_unless($this->gestore->alunni($scrutinio)->contains('id', $alunno->id), 404);
        $finale = $scrutinio->periodo->finale;
        $dati = $request->validate([
            'voti' => 'nullable|array',
            'voti.*.definitivo' => 'nullable|integer|between:1,10',
            'voti.*.non_classificato' => 'nullable|boolean',
            'voti.*.ore_assenza' => 'nullable|integer|between:0,999',
            'voti.*.recupero' => ['nullable', Rule::in(array_keys(config('registro.tipi_recupero')))],
            'voti.*.carenze' => 'nullable|string|max:2000', 'voti.*.aiuto' => 'nullable|boolean', 'voti.*.prova' => ['nullable', Rule::in(array_keys(config('registro.tipi_prova')))],
            'comportamento' => 'nullable|integer|between:1,10',
            'giudizio_comportamento' => 'nullable|string|max:3000',
            'giudizio' => 'nullable|string|max:5000',
            'esito' => ['nullable', Rule::in(array_keys(config('registro.esiti')))],
            'votazione' => 'nullable|in:unanimita,maggioranza',
            'credito' => 'nullable|integer|between:0,15',
            'motivazione_credito' => 'nullable|string|max:255', 'criteri' => 'nullable|array', 'criteri.*' => Rule::in($this->criteri->elenco()),
        ]);
        $materie = $scrutinio->classe->materiePer($alunno)->pluck('id')->all();
        $comp = isset($dati['comportamento']) ? (int) $dati['comportamento'] : null;
        $esito = $finale ? ($dati['esito'] ?? null) : null;
        $classe = $scrutinio->classe;

        $errori = $this->incongruenze($classe, $comp, $esito);
        if ($classe->ordine === 'primaria' && $esito === 'non_ammesso' && (($dati['votazione'] ?? null) !== 'unanimita' || blank($dati['giudizio'] ?? null))) {
            $errori[] = 'Nella primaria la non ammissione si decide all\'unanimità e va motivata nel giudizio globale (art. 3 D.Lgs. 62/2017).';
        }
        if ($errori) {
            return back()->withInput()->withErrors($errori);
        }

        return DB::transaction(function () use ($request, $dati, $scrutinio, $alunno, $materie, $comp, $esito, $classe) {
            foreach ($dati['voti'] ?? [] as $materia => $r) {
                if (in_array((int) $materia, $materie, true)) {
                    $nc = (bool) ($r['non_classificato'] ?? false);
                    $this->gestoreRiga($scrutinio, $alunno->id, (int) $materia, ['definitivo' => $nc ? null : ($r['definitivo'] ?? null), 'non_classificato' => $nc] + $r);
                }
            }
            $riga = ScrutinioEsito::updateOrCreate(['scrutinio_id' => $scrutinio->id, 'alunno_id' => $alunno->id], [
                'comportamento' => $comp, 'giudizio_comportamento' => $dati['giudizio_comportamento'] ?? null, 'giudizio' => $dati['giudizio'] ?? null,
                'esito' => $esito, 'votazione' => $dati['votazione'] ?? null, 'deroga_frequenza' => $request->boolean('deroga_frequenza'),
                'credito' => null, 'criteri_credito' => null, 'motivazione_credito' => $dati['motivazione_credito'] ?? null,
            ]);
            // Il credito si attribuisce solo agli ammessi: minimo o massimo della fascia, secondo i criteri della scuola.
            if ($this->gestore->conCredito($scrutinio) && in_array($esito, ['ammesso', 'ammesso_esame'], true) && isset($dati['credito'])) {
                $media = $this->gestore->media($scrutinio->voti()->with('materia')->where('alunno_id', $alunno->id)->get(), $riga);
                $criteri = array_values($dati['criteri'] ?? []);
                if ($errore = $this->criteri->errore($classe->anno, $media, $comp, (int) $dati['credito'], $criteri)) {
                    return $this->fatto('Voti ed esito salvati.')->withErrors("Credito non salvato: $errore.");
                }
                $massimo = (int) $dati['credito'] === CreditoScolastico::banda($classe->anno, $media)[1];
                $riga->update(['credito' => $dati['credito'], 'criteri_credito' => $massimo ? $criteri : null]);
            }

            return $this->fatto('Scrutinio dello studente salvato.');
        });
    }

    /** Il Consiglio conferma di aver discusso insieme il voto di educazione civica. */
    public function civica(Request $request, Scrutinio $scrutinio)
    {
        $this->modificabile($request, $scrutinio);
        $scrutinio->update(['civica_discussa' => $request->boolean('discussa')]);

        return $this->fatto($scrutinio->civica_discussa ? 'Discussione del voto di educazione civica registrata: sarà nel verbale.' : 'Conferma annullata.');
    }

    /* ---------- Seduta, verbale e chiusura ---------- */

    public function seduta(Request $request, Scrutinio $scrutinio)
    {
        $this->consenti($request->user()->vedeScrutinio($scrutinio));
        $scrutinio->load(['classe', 'periodo']);
        $gestisce = $request->user()->gestisceScrutinio($scrutinio);

        return view('scrutini.seduta', [
            'scrutinio' => $scrutinio, 'riunione' => $scrutinio->riunione(),
            'docenti' => Docente::where('attivo', true)->orderBy('cognome')->orderBy('nome')->get(),
            'gestisce' => $gestisce, 'modifica' => $gestisce && ! $scrutinio->chiuso(),
        ] + $this->composizione($scrutinio));
    }

    /** Docenti del Consiglio con materie, presenza e possibili sostituti. */
    private function composizione(Scrutinio $s): array
    {
        $consiglio = $this->gestore->consiglio($s->load('presenze.sostitutoDa'));
        $assenze = AssenzaDocente::valideIl($s->data)->whereNull('ora_da')->pluck('docente_id');
        $sostituti = $this->gestore->sostituti($s, $consiglio);
        $materie = Cattedra::whereIn('classe_id', Classe::correnti()->reorder()->select('id'))->valideIl($s->data)->with('materia')->get()
            ->reject->civica()->groupBy('docente_id')->map(fn ($c) => $c->pluck('materia.nome')->unique()->sort());

        return [
            'sostituti' => $sostituti->mapWithKeys(fn ($d) => [$d->id => $d->nominativo.(($m = $materie->get($d->id)) ? ' - '.$m->join(', ') : '')])->all(),
            'consiglio' => $consiglio->map(fn ($r) => $r + [
                'assenza' => $assenze->contains($r['docente']->id),
                'stessa' => $sostituti->filter(fn ($d) => ($materie->get($d->id) ?? collect())->intersect($materie->get($r['docente']->id) ?? [])->isNotEmpty())->pluck('nominativo')->join(', '),
            ]),
        ];
    }

    /** Presenza di un docente del Consiglio e nomina di chi lo sostituisce, anche di un'altra materia. */
    public function consiglio(Request $request, Scrutinio $scrutinio, Docente $docente)
    {
        $this->modificabile($request, $scrutinio);
        $consiglio = $this->gestore->consiglio($scrutinio->load('presenze'));
        abort_unless($consiglio->contains(fn ($r) => $r['docente']->id === $docente->id), 404);
        $presente = $request->boolean('presente');
        $dati = $request->validate(['presente' => 'nullable|boolean', 'sostituito_da_id' => ['nullable', 'integer', function ($campo, $id, $no) use ($scrutinio, $consiglio, $docente) {
            if ($consiglio->contains(fn ($r) => $r['docente']->id === (int) $id)) {
                $no('Il sostituto non può far già parte di questo Consiglio di classe.');
            } elseif ($scrutinio->presenze->contains(fn ($p) => $p->docente_id !== $docente->id && $p->sostituito_da_id === (int) $id)) {
                $no('Questo docente sostituisce già un altro collega: ogni assente ha il proprio sostituto.');
            } elseif (! $this->gestore->sostituti($scrutinio, $consiglio)->contains('id', (int) $id)) {
                $no('Il docente scelto non è disponibile nel giorno dello scrutinio.');
            }
        }]]);
        $sostituto = $presente ? null : Docente::find($dati['sostituito_da_id'] ?? null);
        $this->sedute->sostituisci($scrutinio, $docente, $presente, $sostituto);

        return $this->fatto(match (true) {
            $presente => "{$docente->nominativo} risulta presente.",
            $sostituto !== null => "{$sostituto->nominativo} sostituisce {$docente->nominativo}.",
            default => "{$docente->nominativo} risulta assente: nomina il sostituto prima di chiudere.",
        });
    }

    public function salvaSeduta(Request $request, Scrutinio $scrutinio)
    {
        $this->modificabile($request, $scrutinio);
        // Con una riunione convocata, data, luogo e ruoli si cambiano lì: qui resta il numero.
        $riunione = $scrutinio->riunione();
        $dati = $request->validate($riunione ? ['numero_verbale' => 'nullable|integer|between:1,9999'] : [
            'numero_verbale' => 'nullable|integer|between:1,9999', 'data' => 'required|date', 'ora_inizio' => 'nullable|date_format:H:i', 'ora_fine' => 'nullable|date_format:H:i|after:ora_inizio',
            'luogo' => 'nullable|string|max:80', 'presidente' => 'required|string|max:160', 'segretario_id' => 'required|exists:docenti,id', 'verbale' => 'nullable|string|max:100000',
        ]);
        $scrutinio->update($dati);
        // Senza riunione non c'è un appello: chi non è segnato assente è presente.
        if (! $riunione) {
            foreach ($this->gestore->consiglio($scrutinio->load('presenze')) as $r) {
                $scrutinio->presenze()->firstOrCreate(['docente_id' => $r['docente']->id], ['presente' => true]);
            }
        }

        return $this->fatto('Dati della seduta salvati.');
    }

    public function chiudi(Request $request, Scrutinio $scrutinio)
    {
        $this->modificabile($request, $scrutinio);
        if ($problemi = $this->gestore->problemi($scrutinio)) {
            return back()->withErrors('Non si può chiudere lo scrutinio: '.count($problemi).' elementi da completare, elencati nel tabellone.');
        }
        $scrutinio->update(['stato' => 'chiuso', 'chiuso_il' => now(), 'obiettivi' => app(Obiettivi::class)->attuali($scrutinio) ?: null]);
        $riunione = $this->conRiunione($scrutinio);
        $this->protocolla($scrutinio, $riunione ? ['tabellone'] : ['tabellone', 'verbale_scrutinio']);
        // Le certificazioni già spuntate per il rilascio diventano definitive adesso.
        foreach (CertificazioneCompetenze::where(['scrutinio_id' => $scrutinio->id, 'da_rilasciare' => true])->get() as $c) {
            app(Protocollo::class)->evento('competenze', $c, '', inCoda: true);
        }

        return $riunione?->stato === 'in_corso'
            ? $this->fatto('Scrutinio chiuso e tabellone allegato: ora componi il verbale della riunione, che riporta gli esiti.', 'riunioni.show', $riunione)
            : $this->fatto('Scrutinio chiuso: voti ed esiti non sono più modificabili.');
    }

    /** Riunione che raccoglie il verbale: riceve il tabellone definitivo. */
    private function conRiunione(Scrutinio $s, bool $integrativo = false): ?Riunione
    {
        $r = $s->riunione($integrativo);
        if ($r?->stato === 'in_corso') {
            $this->sedute->allega($r, $this->tabellone($s->fresh()), $integrativo ? 'Tabellone dopo lo scrutinio differito.pdf' : 'Tabellone definitivo.pdf');
        }

        return $r;
    }

    public function riapri(Request $request, Scrutinio $scrutinio)
    {
        $this->consenti($request->user()->dirigenza());
        $scrutinio->update(['stato' => 'aperto', 'chiuso_il' => null, 'pubblicato_il' => null, 'integrativo_chiuso_il' => null]);

        return $this->fatto('Scrutinio riaperto. I documenti non sono più visibili alle famiglie.');
    }

    public function pubblica(Request $request, Scrutinio $scrutinio)
    {
        $this->consenti($request->user()->gestione());
        abort_unless($scrutinio->chiuso(), 422, 'Chiudere prima lo scrutinio.');
        $this->mostra($scrutinio, ! $scrutinio->pubblicato_il);

        return $this->fatto($scrutinio->pubblicato_il ? 'Documenti di valutazione visibili alle famiglie: genitori e studenti hanno ricevuto un avviso.' : 'Pubblicazione revocata.');
    }

    private function mostra(Scrutinio $s, bool $visibile): void
    {
        $s->update(['pubblicato_il' => $visibile ? now() : null]);
        $this->protocolla($s, ['pagella']);
        if ($visibile) {
            app(LettureScrutinio::class)->avvisa($this->gestore->alunni($s), 'Pagella');
        }
    }

    /** Scrutini di un periodo da mostrare alle famiglie, scelti per anno di corso, ordine di scuola e stato. */
    public function pubblicazione(Request $request)
    {
        $this->consenti($request->user()->gestione());
        $periodi = anno_corrente()?->periodi ?? collect();
        $tutti = Scrutinio::whereIn('classe_id', Classe::correnti()->reorder()->select('id'))->whereIn('periodo_id', $periodi->pluck('id'))->get();
        // Si parte dal periodo che ha qualcosa da pubblicare, altrimenti dall'ultimo con scrutini chiusi.
        $chiusi = $tutti->filter->chiuso();
        $periodo = $periodi->firstWhere('id', $request->integer('periodo'))
            ?? $periodi->last(fn ($p) => $chiusi->contains(fn ($s) => $s->periodo_id === $p->id && ! $s->pubblicato_il))
            ?? $periodi->last(fn ($p) => $chiusi->contains('periodo_id', $p->id)) ?? $periodi->first();
        $stato = in_array($request->query('stato'), ['pubblicati', 'aperti'], true) ? $request->query('stato') : 'chiusi';
        $suoi = $tutti->where('periodo_id', $periodo?->id)->keyBy('classe_id');
        $classi = Classe::correnti()->get();
        $righe = $classi->map(fn ($c) => ['classe' => $c, 'scrutinio' => $s = $suoi->get($c->id), 'stato' => match (true) {
            ! $s?->chiuso() => 'aperti', (bool) $s->pubblicato_il => 'pubblicati', default => 'chiusi',
        }])->when($request->integer('anno'), fn ($r, $anno) => $r->filter(fn ($x) => (int) $x['classe']->anno === $anno))
            ->when(is_string($o = $request->query('ordine')) && $o !== '' ? $o : null, fn ($r, $o) => $r->filter(fn ($x) => $x['classe']->ordine === $o));

        return view('scrutini.pubblicazione', [
            'periodi' => $periodi, 'periodo' => $periodo, 'stato' => $stato, 'conta' => $righe->countBy('stato'), 'righe' => $righe->where('stato', $stato)->values(),
            'anni' => $classi->pluck('anno')->unique()->sort()->values(), 'ordini' => $classi->pluck('ordine')->unique()->values(),
        ]);
    }

    public function salvaPubblicazione(Request $request)
    {
        $this->consenti($request->user()->gestione());
        $dati = $request->validate(['azione' => 'required|in:pubblica,nascondi', 'scrutini' => 'required|array|max:300', 'scrutini.*' => 'integer'], ['scrutini.required' => 'Scegli almeno una classe.']);
        $visibile = $dati['azione'] === 'pubblica';
        set_time_limit(0);
        $n = 0;
        $scelti = Scrutinio::whereIn('id', $dati['scrutini'])->whereIn('classe_id', Classe::correnti()->reorder()->select('id'))->pluck('id');
        foreach ($scelti as $id) {
            // Riletto dentro la transazione: due invii insieme non avvisano due volte.
            $n += DB::transaction(function () use ($id, $visibile) {
                $s = Scrutinio::lockForUpdate()->find($id);
                if (! $s?->chiuso() || (bool) $s->pubblicato_il === $visibile) {
                    return 0;
                }
                $this->mostra($s, $visibile);

                return 1;
            });
        }
        $saltati = count(array_unique($dati['scrutini'])) - $n;

        return $this->fatto(($visibile ? "Classi pubblicate: $n. Genitori e studenti hanno ricevuto un avviso." : "Classi nascoste alle famiglie: $n.").($saltati ? " Saltate: $saltati, perché non chiuse o già a posto." : ''));
    }

    /** Gli atti prendono il numero alla chiusura; le pagelle quando sono pubblicate, una per studente. */
    private function protocolla(Scrutinio $s, array $tipi): void
    {
        $s = $s->fresh();
        $p = app(Protocollo::class);
        foreach ($tipi as $t) {
            if ($t !== 'pagella') {
                $p->evento($t, $s);
            } elseif ($s->pubblicato_il) {
                foreach (app(DocumentiProtocollo::class)->fasi($t, $s) as $fase) {
                    $p->evento($t, $s, $fase, inCoda: true);
                }
            }
        }
    }

    /* ---------- Scrutinio integrativo dopo la sospensione del giudizio ---------- */

    private function sospesi(Scrutinio $s)
    {
        return $s->esiti()->where('esito', 'sospeso')->with('alunno')->get()->sortBy('alunno.nominativo')->values();
    }

    public function integrativo(Request $request, Scrutinio $scrutinio)
    {
        $this->consenti($request->user()->vedeScrutinio($scrutinio));
        abort_unless($scrutinio->periodo->finale && $scrutinio->chiuso(), 422, 'Lo scrutinio integrativo si apre dopo la chiusura dello scrutinio finale.');

        $voti = $scrutinio->voti()->with('materia')->where('definitivo', '<', 6)->get()->filter->insufficiente();

        return view('scrutini.integrativo', [
            'scrutinio' => $scrutinio, 'esiti' => $this->sospesi($scrutinio),
            'criteri' => $scrutinio->classe->haCredito() && ! $this->criteri->regole()['sospesi_minimo'] ? $this->criteri->elenco() : [],
            'voti' => $voti->groupBy('alunno_id'), 'proposte' => app(Recuperi::class)->proposte($voti), 'riunione' => $scrutinio->riunione(true),
            'gestisce' => $request->user()->gestisceScrutinio($scrutinio) && ! $scrutinio->integrativo_chiuso_il,
        ]);
    }

    public function salvaIntegrativo(Request $request, Scrutinio $scrutinio)
    {
        $this->consenti($request->user()->gestisceScrutinio($scrutinio));
        abort_if(! $scrutinio->chiuso() || $scrutinio->integrativo_chiuso_il, 422);
        $dati = $request->validate([
            'data_integrativo' => 'required|date',
            'voti.*' => 'nullable|integer|between:1,10',
            'esiti.*.esito_integrativo' => ['nullable', Rule::in(array_keys(config('registro.esiti_integrativi')))],
            'esiti.*.elaborato_superato' => 'nullable|boolean',
            'esiti.*.credito' => 'nullable|in:minimo,massimo',
            'esiti.*.criteri' => 'nullable|array', 'esiti.*.criteri.*' => Rule::in($this->criteri->elenco()),
        ]);
        $sospesi = $this->sospesi($scrutinio);
        $errori = [];
        DB::transaction(function () use ($dati, $sospesi, $scrutinio, &$errori) {
            $scrutinio->update(['data_integrativo' => $dati['data_integrativo']]);
            foreach ($scrutinio->voti()->with('materia')->where('definitivo', '<', 6)->whereIn('alunno_id', $sospesi->pluck('alunno_id'))->get()->filter->insufficiente() as $v) {
                $v->update(['voto_recupero' => $dati['voti'][$v->id] ?? null]);
            }
            foreach ($sospesi as $e) {
                $r = $dati['esiti'][$e->id] ?? [];
                $esito = $r['esito_integrativo'] ?? null;
                $superato = isset($r['elaborato_superato']) ? (bool) $r['elaborato_superato'] : null;
                $voti = $scrutinio->voti()->with('materia')->where('alunno_id', $e->alunno_id)->get();
                $nome = $e->alunno->nominativo;
                if ($esito && $voti->contains(fn ($v) => $v->insufficiente() && $v->voto_recupero === null)) {
                    $errori[] = "$nome: inserisci tutti i voti dopo il recupero prima dell'esito.";
                    $esito = null;
                }
                if ($esito === 'ammesso' && $voti->contains(fn ($v) => $v->voto_recupero !== null && $v->voto_recupero < 6)) {
                    $errori[] = "$nome: restano discipline insufficienti, non può essere ammesso.";
                    $esito = null;
                }
                if ($esito === 'ammesso' && $e->comportamento === 6 && ! $superato) {
                    $errori[] = "$nome: l'elaborato di cittadinanza deve risultare superato (L. 150/2024).";
                    $esito = null;
                }
                $credito = null;
                $criteri = [];
                if ($esito === 'ammesso' && $scrutinio->classe->haCredito()) {
                    $media = $this->gestore->media($voti, $e);
                    $banda = CreditoScolastico::banda($scrutinio->classe->anno, $media);
                    $credito = $banda[0] ?? null;
                    if ($banda && ($r['credito'] ?? null) === 'massimo' && ! $this->criteri->regole()['sospesi_minimo']) {
                        $criteri = array_values($r['criteri'] ?? []);
                        if ($errore = $this->criteri->errore($scrutinio->classe->anno, $media, $e->comportamento, $banda[1], $criteri)) {
                            $errori[] = "$nome: credito impostato al minimo, $errore.";
                            $criteri = [];
                        } else {
                            $credito = $banda[1];
                        }
                    }
                }
                $e->update(['esito_integrativo' => $esito, 'elaborato_superato' => $superato, 'credito' => $credito, 'criteri_credito' => $criteri ?: null]);
            }
        });
        if ($request->input('azione') === 'chiudi' && ! $errori) {
            if ($scrutinio->esiti()->where('esito', 'sospeso')->whereNull('esito_integrativo')->exists()) {
                $errori[] = 'Dati salvati, ma non tutti gli studenti hanno un esito: lo scrutinio integrativo resta aperto.';
            } else {
                $scrutinio->update(['integrativo_chiuso_il' => now()]);
                $this->protocolla($scrutinio, $this->conRiunione($scrutinio, true) ? ['tabellone', 'pagella'] : ['tabellone', 'verbale_scrutinio', 'pagella']);
                if ($scrutinio->pubblicato_il) {
                    app(LettureScrutinio::class)->avvisa($sospesi->pluck('alunno'), 'Pagella aggiornata');
                }
            }
        }

        $risposta = $this->fatto('Scrutinio integrativo salvato.');

        return $errori ? $risposta->withErrors($errori) : $risposta;
    }

    /* ---------- Stampe ---------- */

    public function stampa(Request $request, Scrutinio $scrutinio, string $documento)
    {
        $this->consenti($request->user()->vedeScrutinio($scrutinio));
        // Il verbale della riunione è quello dello scrutinio: non ce ne sono due.
        if ($documento === 'verbale' && ($r = $scrutinio->riunione()) && $r->vedeVerbale($request->user())) {
            return redirect()->route('riunioni.pdf', [$r, 'verbale']);
        }
        if ($documento === 'esiti') {
            return $this->esiti($scrutinio);
        }
        $dati = $this->dati($scrutinio);
        $nome = "$documento-{$scrutinio->classe->anno}{$scrutinio->classe->sezione}.pdf";

        return match ($documento) {
            'tabellone' => $this->definitivo('tabellone', $scrutinio, $nome, fn () => Pdf::loadView('pdf.tabellone', $dati)->setPaper('a4', 'landscape')->download($nome)),
            'verbale' => $this->definitivo('verbale_scrutinio', $scrutinio, $nome, fn () => Pdf::loadView('pdf.verbale', $dati + ['consiglio' => $this->gestore->consiglio($scrutinio->load('presenze.sostitutoDa'))])->download($nome)),
            'pagelle' => $this->pagelle($scrutinio, $dati['alunni'], $nome),
            'recuperi' => Pdf::loadView('pdf.recuperi', $dati)->download($nome),
            default => abort(404),
        };
    }

    /**
     * Tabellone da affiggere a scuola: solo nome ed esito. Niente voti, credito, frequenza o altri motivi,
     * perché negli esiti pubblici non devono comparire dati non pertinenti o sulla salute.
     */
    private function esiti(Scrutinio $s)
    {
        abort_unless($s->periodo->finale && $s->chiuso(), 422, 'Il tabellone degli esiti si stampa quando lo scrutinio finale è chiuso.');
        $esame = $s->classe->terminale() ? ' all\'esame di Stato' : '';
        $esiti = $s->esiti()->get()->keyBy('alunno_id');
        $testo = function ($e) use ($s, $esame) {
            $esito = $e?->esito === 'sospeso' && $s->integrativo_chiuso_il ? $e->esito_integrativo : $e?->esito;

            return match ($esito) {
                'ammesso', 'ammesso_esame' => "Ammesso$esame", 'non_ammesso', 'non_ammesso_esame', 'non_validato' => "Non ammesso$esame",
                'sospeso' => 'Sospensione del giudizio', 'estero' => 'Valutazione al rientro', default => '',
            };
        };
        $righe = $this->gestore->alunni($s)->map(fn ($a) => ['nome' => $a->nominativo, 'esito' => $testo($esiti[$a->id] ?? null)]);

        // Una ristampa riporta il giorno in cui gli esiti sono usciti e il dirigente di allora.
        $quando = max($s->pubblicato_il, $s->integrativo_chiuso_il) ?? now();

        return Pdf::loadView('pdf.esiti', ['quando' => $quando, 'scrutinio' => $s, 'righe' => $righe])->download("esiti-{$s->classe->anno}{$s->classe->sezione}.pdf");
    }

    /** Durante lo scrutinio integrativo vale l'ultima versione protocollata, finché non è chiuso. */
    private function assegna(Scrutinio $s): bool
    {
        return ! $s->esiti()->where('esito', 'sospeso')->exists() || $s->integrativo_chiuso_il || ! $s->esiti()->whereNotNull('esito_integrativo')->exists();
    }

    private function definitivo(string $tipo, Scrutinio $s, string $nome, callable $bozza)
    {
        return $s->chiuso() ? app(CopieProtocollate::class)->scarica($tipo, $s->fresh(), $nome, $bozza, assegna: $this->assegna($s)) : $bozza();
    }

    private function pagelle(Scrutinio $s, Collection $alunni, string $nome)
    {
        $bozza = fn () => Pdf::loadView('pdf.pagella', app(Pagella::class)->dati($s, $alunni))->download($nome);

        return $s->chiuso() && $s->pubblicato_il ? app(CopieProtocollate::class)->insieme('pagella', $s->fresh(), $alunni->map(fn ($a) => "alunno:{$a->id}"), $nome, $bozza, $this->assegna($s)) : $bozza();
    }

    /** Tabellone in PDF da allegare al verbale; i permessi li controlla chi lo chiede. */
    public function tabellone(Scrutinio $scrutinio): string
    {
        return Pdf::loadView('pdf.tabellone', $this->dati($scrutinio))->setPaper('a4', 'landscape')->output();
    }

    /** Verbale in PDF per l'archivio e il protocollo; i permessi li controlla chi lo chiede. */
    public function verbale(Scrutinio $scrutinio): string
    {
        return Pdf::loadView('pdf.verbale', $this->dati($scrutinio) + ['consiglio' => $this->gestore->consiglio($scrutinio->load('presenze.sostitutoDa'))])->output();
    }

    public function pagella(Request $request, Scrutinio $scrutinio, Alunno $alunno)
    {
        $u = $request->user();
        $this->consenti($u->famiglia() ? ($scrutinio->pubblicato_il !== null && $u->vedeAlunno($alunno)) : $u->vedeScrutinio($scrutinio));
        $alunni = $this->gestore->alunni($scrutinio->loadMissing(['classe', 'periodo']))->where('id', $alunno->id);
        abort_if($alunni->isEmpty(), 404);
        app(LettureScrutinio::class)->aperto($u, $alunno, 'pagella', $scrutinio->id);

        return $this->pagelle($scrutinio, $alunni->values(), 'documento-valutazione-'.Str::slug($alunno->nominativo).'.pdf');
    }

    /** Comunicazione dei recuperi di uno studente: la famiglia la vede insieme alla pagella. */
    public function recuperi(Request $request, Scrutinio $scrutinio, Alunno $alunno, LettureScrutinio $letture)
    {
        $u = $request->user();
        $this->consenti($u->famiglia() ? ($scrutinio->pubblicato_il !== null && $u->vedeAlunno($alunno)) : $u->vedeScrutinio($scrutinio));
        abort_unless($letture->conCarenze($scrutinio)->contains($alunno->id), 404);
        $dati = $this->dati($scrutinio);
        $dati['alunni'] = $dati['alunni']->where('id', $alunno->id)->values();
        abort_if($dati['alunni']->isEmpty(), 404);
        $letture->aperto($u, $alunno, 'recuperi', $scrutinio->id);

        return Pdf::loadView('pdf.recuperi', $dati)->download('recuperi-'.Str::slug($alunno->nominativo).'.pdf');
    }

    /* ---------- Conferme di lettura ---------- */

    private function vedeLetture(Request $request, Scrutinio $s): void
    {
        $this->consenti($request->user()->gestione() || $request->user()->gestisceScrutinio($s));
        abort_unless($s->pubblicato_il, 422, 'I documenti di questo scrutinio non sono pubblicati.');
    }

    public function letture(Request $request, Scrutinio $scrutinio, LettureScrutinio $letture)
    {
        $this->vedeLetture($request, $scrutinio);

        return view('scrutini.letture', ['s' => $scrutinio, 'documenti' => $letture->delloScrutinio($scrutinio)]);
    }

    public function sollecita(Request $request, Scrutinio $scrutinio, LettureScrutinio $letture)
    {
        $this->vedeLetture($request, $scrutinio);
        $righe = collect($letture->delloScrutinio($scrutinio))->flatten(1);

        return $this->fatto('Persone avvisate: '.$letture->sollecita($righe, 'documenti dello scrutinio').'.');
    }

    public function esportaLetture(Request $request, Scrutinio $scrutinio, string $formato, LettureScrutinio $letture, EsportaTabella $esporta)
    {
        $this->vedeLetture($request, $scrutinio);
        $righe = collect($letture->delloScrutinio($scrutinio))->flatMap(fn ($r, $tipo) => $r->map(fn ($x) => [LettureScrutinio::TIPI[$tipo], $x['alunno']->nominativo, $x['nome'], $x['chi'],
            $x['accesso'] ? '' : 'Senza accesso', $x['lettura']?->aperta_il?->format('d/m/Y H:i'), $x['lettura']?->confermata_il?->format('d/m/Y H:i')]));

        return $esporta->risposta($formato, "Conferme di lettura {$scrutinio->classe->nome} {$scrutinio->periodo->nome}", ['Documento', 'Studente', 'Persona', 'Ruolo', 'Accesso', 'Aperto il', 'Confermato il'], $righe);
    }
}
