<?php

namespace App\Services\Azioni;

use App\Models\Classe;
use App\Models\Docente;
use App\Models\EventoPresenza;
use App\Models\Modulo;
use App\Models\OraLezione;
use App\Models\Richiesta;
use App\Models\User;
use App\Services\AssenzeDocenti;
use App\Services\IterRichieste;
use App\Services\ModuliFamiglie;
use App\Services\Notifiche;
use App\Support\Campi;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Richieste online: invio, decisione e uso nel registro di classe. Vale per le pagine e per le API. */
class Richieste extends Azione
{
    public function __construct(private ModuliFamiglie $moduli, private Notifiche $notifiche, private AssenzeDocenti $assenze, private IterRichieste $iter) {}

    public function index(Request $request): array
    {
        $u = $request->user();
        $gestisce = $u->personale() && ($u->gestione() || Richiesta::gestibiliDa($u)->exists() || $u->classiCoordinate()->isNotEmpty());
        $vista = $gestisce && ($request->query('vista', $u->gestione() ? 'gestione' : 'mie') === 'gestione') ? 'gestione' : 'mie';
        if ($vista === 'gestione') {
            return [
                'richieste' => $this->elenco($request)->paginate(30)->withQueryString(), 'moduli' => Modulo::orderBy('nome')->pluck('nome', 'id'),
                'classi' => $u->gestione() ? Classe::correnti()->get() : $u->classiCoordinate()->merge($u->cattedreAttive()->pluck('classe'))->unique('id')->values(), 'stato' => $this->stato($request),
            ];
        }

        return [
            'gestisce' => $gestisce, 'moduli' => Modulo::attivi()->get()->filter->inviabileDa($u)->values(),
            'richieste' => Richiesta::with(['alunno', 'classe', 'modulo', 'autore'])->where('anno_scolastico_id', anno_corrente()?->id)
                ->where(fn ($q) => $q->where('autore_id', $u->id)->when($u->famiglia(), fn ($w) => $w->orWhere(fn ($x) => $x->whereIn('codice', Modulo::ORARIO)->whereIn('alunno_id', $u->alunniSeguiti()->pluck('id'))))
                    ->when($u->docente, fn ($w, $d) => $w->orWhere(fn ($x) => $x->where('collega_id', $d->id)->where('stato', '!=', 'annullata'))))
                ->orderByDesc('id')->paginate(20),
        ];
    }

    private function stato(Request $request): string
    {
        return (string) $request->query('stato', 'inviata');
    }

    /** Richieste che l'utente gestisce, secondo i filtri. */
    public function elenco(Request $request)
    {
        $stato = $this->stato($request);

        return Richiesta::with(['alunno', 'classe', 'modulo', 'autore', 'decisore'])->withCount('allegati')->gestibiliDa($request->user())->where('anno_scolastico_id', anno_corrente()?->id)
            ->when($stato !== 'tutte', fn ($q) => $q->where('stato', $stato))
            ->when($request->integer('modulo'), fn ($q, $id) => $q->where('modulo_id', $id))
            ->when($request->integer('classe'), fn ($q, $id) => $q->where('classe_id', $id))
            ->when($request->date('giorno'), fn ($q, $g) => $q->where('dal', '<=', $g->format('Y-m-d'))->where('al', '>=', $g->format('Y-m-d')))
            ->when(trim((string) $request->query('q')), fn ($q, $t) => $q->where(fn ($w) => $w->whereHas('alunno', fn ($a) => $a->cerca($t))->orWhereHas('autore', fn ($a) => $a->where('cognome', 'like', "%$t%"))))
            ->orderByRaw("case stato when 'inviata' then 0 else 1 end")->orderByDesc('id');
    }

    /** Ciò che serve per compilare un modulo: studenti, classi, ore e colleghi fra cui scegliere. */
    public function modulo(Request $request, Modulo $modulo): array
    {
        $u = $request->user();
        $this->consenti($modulo->inviabileDa($u));
        $classi = $modulo->classiDi($u);

        return [
            'colleghi' => $modulo->codice === 'scambio' ? $this->colleghi($u)->mapWithKeys(fn ($d) => [$d->id => $d->nominativo]) : collect(),
            'modulo' => $modulo, 'studenti' => $modulo->studentiDi($u), 'ore' => OraLezione::orderBy('numero')->get(),
            // Per il verbale di evacuazione aiuta sapere quanti studenti sono in classe oggi.
            'classi' => $classi->mapWithKeys(fn ($c) => [$c->id => $c->nome.($modulo->evacuazione() ? $this->presenti($c) : '')]),
        ];
    }

    private function colleghi(User $u)
    {
        return Docente::where('attivo', true)->where('id', '!=', $u->docente?->id)->with('contratti')->orderBy('cognome')->orderBy('nome')->get()->filter->inServizio()->values();
    }

    private function presenti(Classe $c): string
    {
        $ids = $c->alunniIl()->pluck('id');
        $assenti = EventoPresenza::where(['classe_id' => $c->id, 'data' => today()->format('Y-m-d'), 'tipo' => 'assenza'])->whereIn('alunno_id', $ids)->count();

        return ' (oggi '.($ids->count() - $assenti)." presenti su {$ids->count()} secondo l'appello)";
    }

    public function store(Request $request, Modulo $modulo): Esito
    {
        $u = $request->user();
        $this->consenti($modulo->inviabileDa($u));
        abort_if($modulo->codice === 'gita', 422, 'Le uscite si chiedono da Gite e autorizzazioni.');
        $studenti = $modulo->studentiDi($u);
        $classi = $modulo->classiDi($u);
        [$regole, $nomi] = Campi::validazione($modulo->campi);
        $ore = OraLezione::orderBy('numero')->pluck('numero')->all();
        $regole += [
            'alunno_id' => [$u->famiglia() ? 'required' : 'exclude', Rule::in($studenti->pluck('id'))],
            'classe_id' => [$u->famiglia() ? 'exclude' : ($modulo->classeObbligatoria() ? 'required' : 'nullable'), Rule::in($classi->pluck('id'))],
            'allegati' => ($modulo->allegati_obbligatori ? 'required' : 'nullable').'|array|max:10', 'allegati.*' => self::REGOLE_FILE,
        ];
        if ($modulo->orario()) {
            $regole += ['dal' => 'required|date_format:Y-m-d|after_or_equal:today', 'ora' => ['required', 'integer', Rule::in($ore)]];
        }
        if ($modulo->codice === 'deroga') {
            $regole += ['al' => 'required|date_format:Y-m-d|after:dal', 'verso' => 'required|in:entrata,uscita', 'giorni' => 'nullable|array', 'giorni.*' => 'integer|between:1,6'];
        } elseif ($modulo->evacuazione()) {
            $regole += ['dal' => 'required|date_format:Y-m-d|before_or_equal:today'];
        }
        if ($modulo->personale()) {
            $regole += $this->regoleDocente($request, $modulo, $u, $ore);
        }
        $dati = $request->validate($regole, ['ora_fine.gte' => 'L\'ultima ora non può precedere la prima.', 'al.after_or_equal' => 'La fine non può precedere l\'inizio.', 'al.before_or_equal' => 'La data supera la fine dell\'anno scolastico.', 'rende_il.after_or_equal' => 'Scegli una data da oggi in poi.', 'allegati.required' => 'Questo modulo richiede un allegato.', 'dal.after_or_equal' => 'Scegli una data da oggi in poi.', 'dal.before_or_equal' => 'La data non può essere futura.', 'al.after' => 'La fine deve essere successiva all\'inizio.', 'alunno_id.in' => 'Per questo studente non puoi inviare il modulo.', 'classe_id.in' => 'Per questa classe non puoi inviare il modulo.'],
            $nomi + ['alunno_id' => 'studente', 'classe_id' => 'classe', 'dal' => 'giorno', 'al' => 'ultimo giorno', 'ora' => 'ora', 'ora_fine' => 'ultima ora', 'collega_id' => 'collega', 'rende_il' => 'giorno dell\'ora restituita', 'rende_ora' => 'ora restituita']);

        $alunno = isset($dati['alunno_id']) ? $studenti->firstWhere('id', (int) $dati['alunno_id']) : null;
        $classe = $alunno?->classe ?? (isset($dati['classe_id']) ? $classi->firstWhere('id', (int) $dati['classe_id']) : null);
        $r = new Richiesta([
            'anno_scolastico_id' => anno_corrente()->id, 'modulo_id' => $modulo->id, 'autore_id' => $u->id, 'alunno_id' => $alunno?->id, 'classe_id' => $classe?->id,
            'titolo' => $modulo->nome, 'codice' => $modulo->codice, 'campi' => $modulo->campi, 'risposte' => Campi::risposte($modulo->campi, $dati['risposte'] ?? []),
            'dal' => $dati['dal'] ?? null, 'al' => $dati['al'] ?? $dati['dal'] ?? null, 'ora' => $dati['ora'] ?? null,
            'verso' => $modulo->orario() ? ($dati['verso'] ?? $modulo->codice) : null, 'giorni' => empty($dati['giorni']) ? null : collect($dati['giorni'])->map(fn ($g) => (int) $g)->unique()->sort()->values()->all(),
            'ora_fine' => isset($dati['ora']) && $modulo->personale() ? ($dati['ora_fine'] ?? $dati['ora']) : null,
            'regole' => $modulo->orario() ? $modulo->regoleOrario() : null,
            'collega_id' => $dati['collega_id'] ?? null, 'rende_il' => $dati['rende_il'] ?? null, 'rende_ora' => $dati['rende_ora'] ?? null,
        ]);
        if ($errore = $this->impedimento($r, $modulo, $ore) ?? $this->iter->tardi($r, $modulo)) {
            throw ValidationException::withMessages(['dal' => $errore]);
        }
        DB::transaction(function () use ($r, $request, $u) {
            $r->save();
            $r->passaggi()->create(['stato' => 'inviata', 'user_id' => $u->id]);
            $this->allega($request, $r);
            $this->iter->avvia($r);
        });
        $approvatori = $this->iter->approvatori($r);
        $this->notifiche->invia(($approvatori->isNotEmpty() ? $approvatori : $this->moduli->gestori($modulo, $classe))->where('id', '!=', $u->id), 'richiesta', $modulo->nome, trim(($alunno?->nominativo ?? $u->nominativo).' '.$classe?->nome), route('moduli.richieste.show', $r));
        $this->iter->avvisaCollega($r, 'ti propone uno scambio orario');
        $this->iter->protocolla($r);

        return $this->fatto($modulo->pratica ? 'Richiesta inviata: qui vedrai la risposta.' : 'Modulo inviato.', 'moduli.richieste.show', $r);
    }

    /** Le ore si indicano solo per un permesso o una gita di un giorno. */
    private function regoleDocente(Request $request, Modulo $m, User $u, array $ore): array
    {
        $regole = ['dal' => 'required|date_format:Y-m-d|after_or_equal:today'];
        if ($m->codice === 'scambio') {
            return $regole + ['ora' => ['required', 'integer', Rule::in($ore)], 'collega_id' => ['required', Rule::in($this->colleghi($u)->pluck('id'))],
                'rende_il' => 'nullable|required_with:rende_ora|date_format:Y-m-d|after_or_equal:today', 'rende_ora' => ['nullable', 'required_with:rende_il', 'integer', Rule::in($ore)]];
        }
        $regole['al'] = ['nullable', 'date_format:Y-m-d', 'after_or_equal:dal', 'before_or_equal:'.anno_corrente()->fine->format('Y').'-08-31'];
        if ($m->codice !== 'ferie' && (! $request->filled('al') || $request->input('al') === $request->input('dal'))) {
            $regole += ['ora' => ['nullable', 'required_with:ora_fine', 'integer', Rule::in($ore)], 'ora_fine' => ['nullable', 'integer', Rule::in($ore), ...($request->filled('ora') ? ['gte:ora'] : [])]];
        }

        return $regole;
    }

    private function impedimentoDocente(Richiesta $r): ?string
    {
        $giorni = array_filter([$r->dal->eq($r->al) ? $r->dal : null, $r->rende_il]);
        foreach ($giorni as $g) {
            if ($errore = ModuliFamiglie::giornoSenzaLezioni($g)) {
                return $errore;
            }
        }
        $doppia = Richiesta::where('autore_id', $r->autore_id)->whereIn('codice', Modulo::PERSONALE)->where('stato', '!=', 'annullata')->where(fn ($q) => $q->whereNull('esito')->orWhere('esito', '!=', 'respinta'))
            ->where('dal', '<=', $r->al->format('Y-m-d'))->where('al', '>=', $r->dal->format('Y-m-d'))->get()
            ->first(fn ($x) => ! $x->ora || ! $r->ora || ($x->ora <= $r->ora_fine && ($x->ora_fine ?? $x->ora) >= $r->ora));

        return $doppia ? "Hai già una richiesta per questo periodo: {$doppia->titolo} n. {$doppia->id}." : $this->assenze->impedimento($r);
    }

    private function impedimento(Richiesta $r, Modulo $m, array $ore): ?string
    {
        if ($m->personale() && ($errore = $this->impedimentoDocente($r))) {
            return $errore;
        }
        $stesse = Richiesta::where('modulo_id', $m->id)->where('anno_scolastico_id', $r->anno_scolastico_id)->where('stato', '!=', 'annullata')->where(fn ($q) => $q->whereNull('esito')->orWhere('esito', '!=', 'respinta'))
            ->when($r->alunno_id, fn ($q, $id) => $q->where('alunno_id', $id), fn ($q) => $m->classeObbligatoria() ? $q->where('classe_id', $r->classe_id) : $q->where('autore_id', $r->autore_id));
        if (in_array($r->codice, ['uscita', 'entrata', Modulo::EVACUAZIONE], true)) {
            if ($errore = ModuliFamiglie::giornoSenzaLezioni($r->dal)) {
                return $errore;
            }
            if ((clone $stesse)->where('dal', $r->dal->format('Y-m-d'))->exists()) {
                return $m->evacuazione() ? 'Per questa classe c\'è già un verbale di questo giorno.' : 'C\'è già una richiesta per questo giorno.';
            }
        }

        return match (true) {
            $r->verso === 'entrata' && $r->ora <= min($ore) => 'Per l\'entrata posticipata scegli un\'ora successiva alla prima.',
            $r->verso === 'uscita' && $r->ora >= max($ore) => 'Per l\'uscita anticipata scegli un\'ora precedente all\'ultima.',
            $m->unica && $stesse->exists() => 'Questo modulo si può inviare una sola volta e risulta già inviato.',
            default => null,
        };
    }

    public function show(Request $request, Richiesta $richiesta): array
    {
        $u = $request->user();
        $this->consenti($richiesta->visibileA($u));

        return ['r' => $richiesta->load(['modulo', 'alunno', 'classe', 'autore', 'passaggi.user', 'allegati', 'approvazioni.user', 'approvazioni.decisore']), 'riservata' => $richiesta->riservataA($u), 'gestisce' => $richiesta->gestibileDa($u), 'decide' => $richiesta->decidibileDa($u), 'registrata' => $richiesta->registrata()];
    }

    public function decidi(Request $request, Richiesta $richiesta): Esito
    {
        $u = $request->user();
        $this->consenti($richiesta->decidibileDa($u));
        $dati = $request->validate(['esito' => 'required|in:accolta,respinta', 'nota' => 'nullable|required_if:esito,respinta|string|max:1000'], ['nota.required_if' => 'Per respingere scrivi la motivazione.']);
        abort_unless(in_array($richiesta->stato, ['inviata', 'accolta', 'respinta'], true) && $richiesta->stato !== $dati['esito'], 422, 'La richiesta non si può più decidere.');
        if ($richiesta->stato === 'accolta' && $richiesta->registrata()) {
            $this->rifiuta($richiesta->personale() ? 'L\'assenza è già iniziata: per correggerla usa Assenze e supplenze.' : 'Il permesso è già stato usato nel registro di classe: la decisione non si può cambiare.');
        }
        if ($dati['esito'] === 'accolta' && $richiesta->personale() && ($errore = $this->assenze->impedimento($richiesta))) {
            $this->rifiuta("Non si può accogliere: $errore");
        }
        if ($richiesta->stato === 'inviata' && $richiesta->approvazioni->isNotEmpty()) {
            return $this->fatto(match ($this->iter->decidi($richiesta, $dati['esito'], $dati['nota'] ?? null, $u, $request->boolean('per_tutti'))) {
                'accolta' => 'Richiesta accolta.', 'respinta' => 'Richiesta respinta.', default => 'Approvazione registrata. Mancano ancora altre approvazioni.'
            });
        }
        $this->iter->applica($richiesta, $dati['esito'], $dati['nota'] ?? null, $u);

        return $this->fatto($dati['esito'] === 'accolta' ? 'Richiesta accolta.'.(! $richiesta->personale() ? '' : ($richiesta->codice === 'scambio' ? ' Lo scambio è già in Assenze e supplenze.' : ' Il docente risulta assente: le ore da coprire sono in Assenze e supplenze.')) : 'Richiesta respinta.');
    }

    public function annulla(Request $request, Richiesta $richiesta): Esito
    {
        $u = $request->user();
        $this->consenti($richiesta->autore_id === $u->id);
        abort_unless($richiesta->annullabile(), 422, 'La richiesta non si può più annullare.');
        DB::transaction(fn () => $richiesta->segna('annullata', null, $u));
        $this->notifiche->invia($this->moduli->gestori($richiesta->modulo, $richiesta->classe)->where('id', '!=', $u->id), 'richiesta', "{$richiesta->titolo}: annullata", $richiesta->alunno?->nominativo ?? '', route('moduli.richieste.show', $richiesta));
        $this->iter->avvisaCollega($richiesta, 'ha annullato lo scambio orario');

        return $this->fatto('Richiesta annullata.');
    }

    public function archiviabile(Richiesta $r): bool
    {
        return $r->stato !== 'archiviata' && ($r->stato !== 'inviata' || ! $r->modulo->pratica);
    }

    public function archivia(Request $request, Richiesta $richiesta): Esito
    {
        $this->consenti($richiesta->gestibileDa($request->user()));
        abort_unless($this->archiviabile($richiesta), 422, 'Prima di archiviare la richiesta serve una decisione.');
        DB::transaction(fn () => $richiesta->segna('archiviata', null, $request->user()));

        return $this->fatto('Richiesta archiviata.');
    }

    /** Accoglie o archivia più richieste insieme, saltando quelle che non si possono trattare. */
    public function insieme(Request $request): Esito
    {
        $u = $request->user();
        $dati = $request->validate(['azione' => 'required|in:accolta,archiviata', 'richieste' => 'required|array|max:100', 'richieste.*' => 'integer'], ['richieste.required' => 'Scegli almeno una richiesta.']);
        $n = 0;
        $saltate = [];
        foreach (Richiesta::with(['modulo', 'classe', 'autore', 'alunno', 'approvazioni'])->whereIn('id', $dati['richieste'])->get() as $r) {
            if ($dati['azione'] === 'accolta' && $r->stato === 'inviata' && $r->approvazioni->isNotEmpty()) {
                // Vale solo come propria approvazione: gli altri decidono per conto loro.
                if ($r->approvazioni->contains(fn ($a) => $a->spettaA($u))) {
                    $this->iter->decidi($r, 'accolta', null, $u);
                    $n++;
                }

                continue;
            }
            if ($dati['azione'] === 'accolta' ? $r->stato === 'inviata' && $r->decidibileDa($u) : $r->gestibileDa($u) && $this->archiviabile($r)) {
                if ($dati['azione'] === 'accolta' && $r->personale() && ($errore = $this->assenze->impedimento($r))) {
                    $saltate[] = "Richiesta n. {$r->id} non accolta: $errore";

                    continue;
                }
                $dati['azione'] === 'accolta' ? $this->iter->applica($r, 'accolta', null, $u) : DB::transaction(fn () => $r->segna('archiviata', null, $u));
                $n++;
            }
        }

        return $this->fatto(($n === 1 ? 'Una richiesta ' : "$n richieste ").($dati['azione'] === 'accolta' ? ($n === 1 ? 'accolta.' : 'accolte.') : ($n === 1 ? 'archiviata.' : 'archiviate.')))->conAvvisi($saltate);
    }

    /** Dal registro di classe: segna l'uscita o l'entrata già autorizzata, giustificata da chi l'ha chiesta. */
    public function registra(Request $request, Richiesta $richiesta, Classe $classe): Esito
    {
        $u = $request->user();
        $data = Carbon::parse($request->validate(['data' => 'required|date_format:Y-m-d'])['data'])->startOfDay();
        $this->consenti($u->scriveRegistro($classe, $data));
        $this->primaDelloScrutinio($u, $classe->id, $data);
        $g = $data->format('Y-m-d');
        abort_unless($classe->alunniIl($data)->contains('id', $richiesta->alunno_id) && Richiesta::whereKey($richiesta->id)->valideIl($data)->exists() && $richiesta->valeNelGiorno($data), 422, 'Il permesso non vale per questa classe in questo giorno.');
        $errore = $data->isFuture() ? 'Non si può compilare il registro per una data futura.' : ModuliFamiglie::giornoSenzaLezioni($data);
        $eventi = EventoPresenza::where('alunno_id', $richiesta->alunno_id)->where('data', $g)->get();
        if ($errore ??= $eventi->whereIn('tipo', ['assenza', 'gita'])->isNotEmpty() ? 'Lo studente risulta assente o in gita: correggi prima l\'appello.' : null) {
            $this->rifiuta($errore);
        }
        $giustifica = ['motivazione' => mb_substr("{$richiesta->titolo}, richiesta online n. {$richiesta->id}", 0, 255), 'giustificata_da' => $richiesta->autore_id, 'giustificata_il' => now()];
        // Un ritardo breve lascia il posto all'entrata posticipata.
        if ($richiesta->tipoEvento() === 'ritardo') {
            $eventi->where('tipo', 'breve')->each->delete();
        }
        $evento = $eventi->firstWhere('tipo', $richiesta->tipoEvento());
        if ($evento) {
            // L'ora segnata dal docente è quella effettiva: si aggiunge solo la giustificazione.
            $evento->giustificata() || $evento->update($giustifica);
        } else {
            EventoPresenza::create($giustifica + ['alunno_id' => $richiesta->alunno_id, 'classe_id' => $classe->id, 'data' => $g, 'tipo' => $richiesta->tipoEvento(), 'ora' => $richiesta->ora, 'registrata_da' => $u->id]);
        }

        return $this->fatto($richiesta->tipoEvento() === 'uscita' ? 'Uscita registrata e giustificata.' : 'Entrata registrata e giustificata.');
    }
}
