<?php

namespace App\Services\Azioni;

use App\Models\Alunno;
use App\Models\AttivitaSostegno;
use App\Models\Chiusura;
use App\Models\Classe;
use App\Models\EventoAgenda;
use App\Models\EventoPresenza;
use App\Models\Lezione;
use App\Models\Materia;
use App\Models\Materiale;
use App\Models\Nota;
use App\Models\OraLezione;
use App\Models\OrarioLezione;
use App\Models\PeriodoEstero;
use App\Models\PresenzaOra;
use App\Models\Scrutinio;
use App\Models\User;
use App\Models\VariazioneOrario;
use App\Services\Frequenza;
use App\Services\ModuliFamiglie;
use App\Services\Protocollo;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Registro di classe: firme, appello, giustificazioni, note e argomenti. Vale per le pagine e per le API. */
class Registro extends Azione
{
    public function __construct(private ModuliFamiglie $moduli, private Frequenza $frequenza) {}

    public function index(Request $request): array
    {
        $u = $request->user();
        $classi = Classe::correnti()->with('coordinatore')->get();
        $mie = $classi->filter(fn ($c) => $u->insegnaIn($c) || $u->coordina($c));
        $libera = $u->insegnante() && impostazione('firma_sostituzione_libera', '1') === '1';

        return ['mie' => $mie, 'altre' => $u->gestione() || $libera ? $classi->diff($mie) : collect()];
    }

    /** Dati utili in classe: nascita, telefoni, entrate e uscite permanenti approvate. */
    public function studente(Request $request, Classe $classe, Alunno $alunno): array
    {
        $u = $request->user();
        $data = ($request->date('data') ?? today())->startOfDay();
        $this->consenti($u->vedeRegistro($classe, $data) && $u->alunniVisibili($classe, $data)->contains('id', $alunno->id));

        return ['classe' => $classe, 'a' => $alunno->load('genitori'), 'g' => $data->format('Y-m-d'), 'deroghe' => $this->moduli->deroghe($alunno)];
    }

    public function show(Request $request, Classe $classe): array
    {
        $u = $request->user();
        $data = ($request->date('data') ?? today())->startOfDay();
        $this->consenti($u->vedeRegistro($classe, $data) || $u->puoFirmareOre($classe, $data));
        $g = $data->format('Y-m-d');
        $gruppo = $classe->gruppi->firstWhere('id', $request->integer('gruppo'));
        $alunni = $u->alunniVisibili($classe, $data)->when($gruppo, fn ($l) => $l->filter(fn ($a) => $classe->gruppoDi($a)?->is($gruppo))->values());
        $lezioni = Lezione::with(['docente', 'materia'])->where('classe_id', $classe->id)->where('data', $g)->orderBy('ora')->get()->groupBy('ora');
        $previste = OrarioLezione::with(['cattedra.materia', 'cattedra.docente'])->where('giorno', $data->dayOfWeekIso)->whereHas('cattedra', fn ($q) => $q->where('classe_id', $classe->id))->get()->groupBy('ora')->map->pluck('cattedra');
        $cattedre = $u->cattedreAttive($data)->where('classe_id', $classe->id);
        $personale = $this->frequenza->orarioPersonale($classe, $alunni);
        $eventi = EventoPresenza::where('classe_id', $classe->id)->where('data', $g)->get()->groupBy('alunno_id');
        $estero = PeriodoEstero::nelGiorno($alunni->modelKeys(), $data);

        return [
            'classe' => $classe,
            'data' => $data,
            'ore' => $classe->ore(),
            // Le ore del pomeriggio non servono alle classi che escono prima.
            'ultima' => max((int) OrarioLezione::whereHas('cattedra', fn ($q) => $q->where('classe_id', $classe->id))->max('ora'), (int) $lezioni->keys()->max()) ?: 99,
            'lezioni' => $lezioni,
            // In un'ora già firmata restano attese le lezioni degli altri gruppi e, per il docente di sostegno, la propria firma.
            'previste' => $previste->except(VariazioneOrario::oreTolte($classe->id)[$g] ?? [])->map(fn ($attese, $ora) => $attese->filter(fn ($c) => match (true) {
                ! isset($lezioni[$ora]) => true,
                $c->sostegno() => $cattedre->contains($c) && ! $lezioni[$ora]->contains('docente_id', $u->docente?->id),
                default => $lezioni[$ora]->every(fn ($l) => $l->separataDa($c)),
            })->values())->filter->isNotEmpty(),
            'variazioni' => VariazioneOrario::where('classe_id', $classe->id)->where('data', $g)->get(),
            'gruppo' => $gruppo,
            'fuori' => array_filter(array_map(fn ($p) => $p['fuori'][$data->dayOfWeekIso] ?? [], $personale)),
            'sostegno' => AttivitaSostegno::with('alunno')->where('classe_id', $classe->id)->where('data', $g)->get()->filter(fn ($s) => $u->vedeSostegno($s->alunno))->groupBy(fn ($s) => $s->docente_id.'-'.$s->ora),
            'alunni' => $alunni,
            'estero' => $estero,
            'eventi' => $eventi,
            'oreSingole' => PresenzaOra::where('classe_id', $classe->id)->where('data', $g)->get()->groupBy('alunno_id')->map->pluck('stato', 'ora'),
            // Chi copre una sola ora vede l'elenco solo dopo la firma o l'assegnazione della supplenza.
            'dettagli' => $u->vedeRegistro($classe, $data),
            'daGiustificare' => EventoPresenza::with('alunno')->whereIn('classe_id', $classe->dellAnno())->whereNull('giustificata_il')->where('data', '<=', $g)->whereIn('alunno_id', $alunni->pluck('id'))->orderBy('data')->get(),
            'agenda' => EventoAgenda::with(['materia', 'autore'])->where('classe_id', $classe->id)->where('data', $g)->orderBy('ora')->get(),
            'note' => Nota::with(['alunno', 'autore', 'gruppo', 'protocolli'])->where('classe_id', $classe->id)->where('data', $g)->where(fn ($q) => $q->whereNull('alunno_id')->orWhereIn('alunno_id', $u->alunniVisibili($classe, $data)->pluck('id'))->orWhere('autore_id', $u->id))->get(),
            'materiali' => Materiale::with(['allegati', 'docente'])->whereIn('lezione_id', $lezioni->flatten(1)->pluck('id'))->when(! $u->dirigenza(), fn ($q) => $q->where(fn ($w) => $w->where('docente_id', $u->docente?->id)->orWhereRelation('materia', 'tipo', '!=', 'sostegno')))->get()->groupBy('lezione_id'),
            'cattedre' => $cattedre,
            'scrive' => $u->scriveRegistro($classe, $data),
            'bloccato' => ! $u->dirigente() && Scrutinio::chiusoPer($classe->id, $data),
            'firma' => $u->puoFirmareOre($classe, $data),
            'materie' => Materia::orderBy('nome')->get(),
            'chiusura' => Chiusura::where('dal', '<=', $g)->where('al', '>=', $g)->first(),
        ];
    }

    private function giornoValido(Carbon $data): void
    {
        $g = $data->format('Y-m-d');
        $anno = anno_corrente();
        $errore = match (true) {
            $data->isFuture() => 'Non si può compilare il registro per una data futura.',
            $data->isSunday() => 'La domenica non è un giorno di lezione.',
            ! $anno || $g < $anno->inizio->format('Y-m-d') || $g > $anno->fine->format('Y-m-d') => 'La data è fuori dall\'anno scolastico corrente.',
            Chiusura::sospesa($data) => 'In questa data le lezioni sono sospese.',
            default => null,
        };
        if ($errore) {
            throw ValidationException::withMessages(['data' => $errore]);
        }
    }

    public function firma(Request $request, Classe $classe): Esito
    {
        $dati = $request->validate([
            'data' => 'required|date',
            'ora' => 'required|exists:ore_lezione,numero',
            'ore' => 'required|integer|between:1,3',
            'materia_id' => 'nullable|exists:materie,id',
            'tipo' => 'required|in:ordinaria,compresenza,sostituzione,sostegno',
            'gruppo_id' => ['nullable', Rule::exists('gruppi_classe', 'id')->where('classe_id', $classe->id)],
            'argomento' => 'nullable|string|max:3000',
            'attivita' => 'nullable|array',
            'attivita.*' => 'nullable|string|max:3000',
        ]);
        $data = Carbon::parse($dati['data'])->startOfDay();
        $u = $request->user();
        $this->consenti($u->puoFirmareOre($classe, $data));
        $this->giornoValido($data);
        $this->primaDelloScrutinio($u, $classe->id, $data);
        $gruppo = isset($dati['gruppo_id']) ? (int) $dati['gruppo_id'] : null;
        $seguiti = collect();
        $civica = false;
        if ($dati['tipo'] !== 'sostituzione') {
            $proprie = $u->cattedreAttive($data)->where('classe_id', $classe->id)->where('materia_id', (int) ($dati['materia_id'] ?? 0));
            if ($proprie->isEmpty()) {
                $this->rifiuta('Puoi firmare come ordinaria o in compresenza solo una materia della tua cattedra. Per coprire un\'altra ora scegli "In sostituzione".');
            }
            if ($gruppo !== null) {
                $proprie = $proprie->filter(fn ($c) => in_array($c->gruppo_id, [null, $gruppo], true));
            }
            if ($proprie->isEmpty() || $proprie->pluck('gruppo_id')->unique()->count() > 1) {
                $this->rifiuta(['gruppo_id' => $proprie->isEmpty() ? 'Non insegni questa materia al gruppo scelto.' : 'Scegli a quale gruppo hai fatto lezione.']);
            }
            // La cattedra dice a chi si fa lezione: solo la firma di sostegno affianca il docente della materia.
            $civica = $proprie->first()->civica();
            $gruppo = $civica ? ($u->gruppoCivica($classe) ?? $gruppo) : $proprie->first()->gruppo_id;
            $sostegno = $proprie->first()->sostegno();
            if ($dati['tipo'] === 'sostegno' && ! $sostegno) {
                $this->rifiuta(['tipo' => 'La firma di sostegno richiede una cattedra di sostegno.']);
            }
            $dati['tipo'] = $sostegno ? 'sostegno' : $dati['tipo'];
            $seguiti = $sostegno ? $proprie->first()->alunniSeguiti : collect();
        }
        $ultima = (int) OraLezione::max('numero');
        $ore = range((int) $dati['ora'], min($ultima, $dati['ora'] + $dati['ore'] - 1));
        $altrove = Lezione::with('classe')->where('docente_id', $u->docente->id)->where('data', $data->format('Y-m-d'))->whereIn('ora', $ore)->where('classe_id', '!=', $classe->id)->first();
        if ($altrove) {
            $this->rifiuta("Hai già firmato la {$altrove->ora}ª ora in {$altrove->classe->nome}.");
        }
        if ($dati['tipo'] === 'ordinaria') {
            $nuova = (new Lezione(['classe_id' => $classe->id, 'materia_id' => $dati['materia_id'], 'gruppo_id' => $gruppo]))->setRelation('classe', $classe);
            $altro = Lezione::with(['docente', 'materia'])->where('classe_id', $classe->id)->where('data', $data->format('Y-m-d'))->whereIn('ora', $ore)->where('tipo', 'ordinaria')->where('docente_id', '!=', $u->docente->id)->get()
                ->first(fn ($l) => ! $l->separataDa($nuova));
            if ($altro) {
                $this->rifiuta("La {$altro->ora}ª ora è già firmata da {$altro->docente->nominativo}: firma in compresenza.");
            }
        }
        foreach ($ore as $ora) {
            Lezione::updateOrCreate(['classe_id' => $classe->id, 'data' => $data->format('Y-m-d'), 'ora' => $ora, 'docente_id' => $u->docente->id], [
                'materia_id' => $dati['materia_id'] ?? null, 'gruppo_id' => $gruppo, 'tipo' => $dati['tipo'], 'argomento' => $dati['argomento'] ?? null,
                'educazione_civica' => $civica || $request->boolean('educazione_civica'), 'orientamento' => $request->boolean('orientamento'),
            ]);
        }

        foreach ($seguiti as $a) {
            if (trim((string) ($dati['attivita'][$a->id] ?? '')) !== '') {
                AttivitaSostegno::updateOrCreate(['alunno_id' => $a->id, 'docente_id' => $u->docente->id, 'data' => $data->format('Y-m-d'), 'ora' => $ore[0]], [
                    'classe_id' => $classe->id, 'testo' => $dati['attivita'][$a->id], 'visibile_famiglia' => $request->boolean("visibile.{$a->id}"),
                ]);
            }
        }

        return $this->fatto('Lezione firmata.');
    }

    /** Corregge argomento e spunte senza firmare di nuovo. */
    public function correggiLezione(Request $request, Lezione $lezione): Esito
    {
        $u = $request->user();
        $this->consenti($u->dirigenza() || ($u->insegnante() && $lezione->docente_id === $u->docente->id));
        $this->primaDelloScrutinio($u, $lezione->classe_id, $lezione->data);
        $dati = $request->validate(['argomento' => 'nullable|string|max:3000']);
        $lezione->update([
            'argomento' => $dati['argomento'] ?? null, 'orientamento' => $request->boolean('orientamento'),
            // Nelle ore della materia educazione civica la spunta è sempre accesa.
            'educazione_civica' => $lezione->materia?->tipo === 'civica' || $request->boolean('educazione_civica'),
        ]);

        return $this->fatto('Lezione aggiornata.');
    }

    public function eliminaLezione(Request $request, Lezione $lezione): Esito
    {
        $this->consenti($request->user()->dirigenza() || ($request->user()->insegnante() && $lezione->docente_id === $request->user()->docente->id));
        $this->primaDelloScrutinio($request->user(), $lezione->classe_id, $lezione->data);
        $lezione->delete();
        // Senza più firme in quell'ora, gli stati della singola ora non hanno valore.
        $ora = ['classe_id' => $lezione->classe_id, 'data' => $lezione->data->format('Y-m-d'), 'ora' => $lezione->ora];
        if (! Lezione::where($ora)->exists()) {
            PresenzaOra::where($ora)->get()->each->delete();
        }

        return $this->fatto('Firma annullata.');
    }

    /** Presenza di uno o più studenti nella giornata. */
    public function presenza(Request $request, Classe $classe): Esito
    {
        $dati = $request->validate([
            'data' => 'required|date',
            'alunni' => 'required|array|max:60',
            'alunni.*' => 'integer',
            'stato' => 'required|in:presente,assente,gita,breve,ritardo,uscita',
            'ora' => ['nullable', 'required_if:stato,breve,ritardo,uscita', 'exists:ore_lezione,numero'],
            'orario' => 'nullable|date_format:H:i',
            'motivazione' => 'nullable|required_if_accepted:giustifica|string|max:255',
        ], ['alunni.required' => 'Scegli almeno uno studente.', 'ora.required_if' => 'Indica l\'ora di lezione.', 'motivazione.required_if_accepted' => 'Per giustificare scrivi il motivo.']);
        $u = $request->user();
        $data = Carbon::parse($dati['data'])->startOfDay();
        $this->consenti($u->scriveRegistro($classe, $data));
        $this->giornoValido($data);
        $this->primaDelloScrutinio($u, $classe->id, $data);
        $g = $data->format('Y-m-d');
        $alunni = $u->alunniVisibili($classe, $data)->whereIn('id', $dati['alunni']);
        $this->consenti($alunni->count() === count(array_unique($dati['alunni'])));
        if ($via = PeriodoEstero::nelGiorno($alunni->pluck('id'), $data)->keys()->first()) {
            $this->rifiuta($alunni->firstWhere('id', $via)->nominativo.' in questo giorno studia all\'estero: vale come frequenza, non serve l\'appello.');
        }
        $personale = app(Frequenza::class)->orarioPersonale($classe, $alunni);
        $giorno = $data->dayOfWeekIso;
        $stato = $dati['stato'];
        $dettagli = ['orario' => in_array($stato, ['breve', 'ritardo', 'uscita'], true) ? ($dati['orario'] ?? null) : null];
        if (! empty($dati['motivazione'])) {
            $dettagli['motivazione'] = $dati['motivazione'];
        }
        if ($request->boolean('giustifica') || in_array($stato, ['gita', 'breve'], true)) {
            // Una gita non è un'assenza e un ritardo breve non toglie ore: non c'è nulla da giustificare.
            $dettagli += ['motivazione' => $stato === 'breve' ? 'Ritardo breve, senza giustificazione' : 'Attività della scuola', 'giustificata_da' => $u->id, 'giustificata_il' => now()];
        }
        DB::transaction(function () use ($alunni, $classe, $g, $u, $personale, $giorno, $stato, $dati, $dettagli) {
            $esistenti = EventoPresenza::whereIn('alunno_id', $alunni->pluck('id'))->where('data', $g)->get()->groupBy('alunno_id');
            foreach ($alunni as $a) {
                $eventi = ($esistenti[$a->id] ?? collect())->toBase()->keyBy('tipo');
                // Entrata in ritardo e uscita possono valere nello stesso giorno; gli altri stati sono alternativi.
                $voluti = match ($stato) {
                    'presente' => [],
                    'assente' => ['assenza' => null],
                    'gita' => ['gita' => null],
                    default => [$stato => (int) $dati['ora']] + $eventi->only(['uscita', ...($stato === 'uscita' ? ['breve', 'ritardo'] : [])])->map->ora->all(),
                };
                if (isset($voluti['uscita']) && $voluti['uscita'] < ($voluti['ritardo'] ?? $voluti['breve'] ?? 0)) {
                    throw ValidationException::withMessages(['ora' => "{$a->nominativo} uscirebbe prima di entrare: controlla le ore."]);
                }
                // Chi non è a scuola per scelta durante religione non è in ritardo né in uscita anticipata.
                $sue = $personale[$a->id]['ore'][$giorno];
                if (isset($personale[$a->id]['fuori'][$giorno]) && $sue) {
                    $voluti = array_filter($voluti, fn ($ora, $tipo) => ! (in_array($tipo, ['breve', 'ritardo'], true) && $ora < $sue[0]) && ! ($tipo === 'uscita' && $ora >= end($sue)), ARRAY_FILTER_USE_BOTH);
                }
                $eventi->diffKeys($voluti)->each->delete();
                foreach ($voluti as $tipo => $ora) {
                    $suo = in_array($tipo, [$stato, $stato === 'assente' ? 'assenza' : $stato], true) ? $dettagli : [];
                    if ($e = $eventi->get($tipo)) {
                        $e->update(['ora' => $ora] + $suo);
                    } else {
                        EventoPresenza::create($suo + ['alunno_id' => $a->id, 'classe_id' => $classe->id, 'data' => $g, 'tipo' => $tipo, 'ora' => $ora, 'registrata_da' => $u->id]);
                    }
                }
            }
        });

        return $this->fatto($alunni->count() === 1 ? $alunni->first()->nominativo.': registro aggiornato.' : $alunni->count().' studenti aggiornati.');
    }

    /** Stato di uno studente in una sola ora già firmata. */
    public function presenzaOra(Request $request, Classe $classe): Esito
    {
        $dati = $request->validate([
            'data' => 'required|date', 'ora' => 'required|integer', 'alunno_id' => 'required|integer',
            'stato_ora' => ['required', Rule::in([...array_keys(config('registro.stati_ora')), 'giornata'])],
        ], ['stato_ora.required' => 'Scegli lo stato.']);
        $u = $request->user();
        $data = Carbon::parse($dati['data'])->startOfDay();
        $g = $data->format('Y-m-d');
        $ora = (int) $dati['ora'];
        $lezioni = Lezione::with('materia')->where('classe_id', $classe->id)->where('data', $g)->where('ora', $ora)->get();
        $alunno = $u->alunniVisibili($classe, $data)->firstWhere('id', $dati['alunno_id']);
        $this->consenti($alunno && $u->cambiaPresenzaOra($classe, $lezioni->filter(fn ($l) => $l->riguarda($alunno, $classe))));
        $this->giornoValido($data);
        $this->primaDelloScrutinio($u, $classe->id, $data);
        $attuale = PresenzaOra::where(['alunno_id' => $alunno->id, 'data' => $g, 'ora' => $ora])->first();
        $giornata = Frequenza::stato(EventoPresenza::where('alunno_id', $alunno->id)->where('data', $g)->get(), $ora);
        if (in_array($dati['stato_ora'], ['giornata', $giornata], true)) {
            $attuale?->delete();
        } elseif ($attuale) {
            $attuale->update(['stato' => $dati['stato_ora'], 'autore_id' => $u->id]);
        } else {
            PresenzaOra::create(['alunno_id' => $alunno->id, 'classe_id' => $classe->id, 'data' => $g, 'ora' => $ora, 'stato' => $dati['stato_ora'], 'autore_id' => $u->id]);
        }

        return $this->fatto("{$alunno->nominativo}, {$ora}ª ora: registro aggiornato.");
    }

    /** Chi insegna solo a una parte della classe non opera sugli altri alunni. */
    private function puoSu(User $u, Classe $classe, array $alunni, mixed $data): bool
    {
        $esclusi = $classe->alunniIl($data)->pluck('id')->diff($u->alunniVisibili($classe, $data)->pluck('id'));

        return $esclusi->intersect($alunni)->isEmpty();
    }

    /** Giustificazione da parte della scuola (libretto cartaceo, telefonata) ed eventuale deroga al limite di assenze. */
    public function giustifica(Request $request, EventoPresenza $evento): Esito
    {
        $u = $request->user();
        // Dopo un cambio di classe giustificano i docenti della classe attuale.
        $classe = $evento->alunno->classe ?? $evento->classe;
        $this->consenti($u->segreteria() || ($u->scriveRegistro($classe, today()) && $this->puoSu($u, $classe, [$evento->alunno_id], today())));
        $dati = $request->validate(['motivazione' => 'required|string|max:255']);
        $deroga = $request->boolean('deroga') && ($request->user()->gestione() || $request->user()->coordina($classe));
        // Giustificare si può sempre; la deroga cambia le ore contate, quindi dopo lo scrutinio resta com'era.
        if (! $u->dirigente() && Scrutinio::chiusoPer($evento->classe_id, $evento->data)) {
            $deroga = $evento->deroga;
        }
        $evento->update($dati + ['deroga' => $deroga, 'giustificata_da' => $request->user()->id, 'giustificata_il' => now()]);

        return $this->fatto('Giustificazione registrata.');
    }

    public function nota(Request $request, Classe $classe): Esito
    {
        $dati = $request->validate([
            'data' => 'required|date|before_or_equal:today',
            'tipo' => ['required', Rule::in(array_keys(config('registro.tipi_nota')))],
            'testo' => 'required|string|max:3000',
            'alunni' => 'nullable|array',
            'alunni.*' => Rule::exists('iscrizioni', 'alunno_id')->where('classe_id', $classe->id),
            'provvedimento' => 'nullable|string|max:255',
            'solo_docenti' => 'boolean',
            'gruppo_id' => ['nullable', Rule::exists('gruppi_classe', 'id')->where('classe_id', $classe->id)],
        ]);
        $u = $request->user();
        $this->consenti($u->scriveRegistro($classe, $dati['data']) && $this->puoSu($u, $classe, $dati['alunni'] ?? [], $dati['data']));
        $this->primaDelloScrutinio($u, $classe->id, $dati['data']);
        if (! $u->dirigenza()) {
            unset($dati['provvedimento']);
        }
        if (! empty($dati['solo_docenti']) && ($dati['tipo'] === 'disciplinare' || ! empty($dati['provvedimento']))) {
            $this->rifiuta(['solo_docenti' => 'Una nota disciplinare o un provvedimento devono essere visibili alla famiglia.']);
        }
        $alunni = $dati['alunni'] ?? [null];
        unset($dati['alunni']);
        // Senza studenti indicati, chi insegna a un solo gruppo scrive a quello e non al resto della classe.
        $miei = $classe->articolata() && $alunni === [null] ? $u->alunniVisibili($classe, $dati['data'])->map(fn ($a) => $classe->gruppoDi($a)?->id)->unique() : collect();
        $gruppo = $dati['gruppo_id'] ?? null;
        unset($dati['gruppo_id']);
        if ($alunni !== [null]) {
            $gruppo = null;
        } elseif ($gruppo) {
            $this->consenti($miei->contains((int) $gruppo));
        } elseif ($miei->count() === 1) {
            $gruppo = $miei->first();
        }
        foreach ($alunni as $id) {
            $nota = Nota::create($dati + ['alunno_id' => $id, 'classe_id' => $classe->id, 'gruppo_id' => $gruppo, 'autore_id' => $u->id]);
            if ($id && $nota->tipo === 'disciplinare') {
                app(Protocollo::class)->evento($nota->provvedimento ? 'provvedimento' : 'nota', $nota);
            }
        }

        return $this->fatto('Nota registrata.');
    }

    /** Le note non si cancellano: restano in archivio come annullate e non sono più visibili alle famiglie. */
    public function annullaNota(Request $request, Nota $nota): Esito
    {
        $this->consenti($request->user()->dirigenza() || $nota->autore_id === $request->user()->id);
        $this->primaDelloScrutinio($request->user(), $nota->classe_id, $nota->data);
        $nota->update(['annullata_il' => now()]);

        return $this->fatto('Nota annullata.');
    }

    public function argomenti(Request $request, Classe $classe): array
    {
        $u = $request->user();
        $this->consenti($u->gestione() || $u->insegnaIn($classe) || $u->coordina($classe));
        $lezioni = Lezione::with(['materia', 'docente'])->where('classe_id', $classe->id)
            ->when($request->integer('materia'), fn ($q, $id) => $q->where('materia_id', $id))
            ->when($classe->gruppi->firstWhere('id', $request->integer('gruppo')), fn ($q, $g) => $q->where(fn ($w) => $w->whereNull('gruppo_id')->orWhere('gruppo_id', $g->id)));

        return [
            'classe' => $classe,
            'materie' => $classe->materie(),
            'civica' => (clone $lezioni)->where('educazione_civica', true)->count(),
            'orientamento' => (clone $lezioni)->where('orientamento', true)->count(),
            'lezioni' => $lezioni->orderByDesc('data')->orderBy('ora')->paginate(40)->withQueryString(),
        ];
    }
}
