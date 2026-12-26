<?php

namespace App\Http\Controllers;

use App\Models\Aula;
use App\Models\Cattedra;
use App\Models\Classe;
use App\Models\Disposizione;
use App\Models\Docente;
use App\Models\GruppoClasse;
use App\Models\Impostazione;
use App\Models\Indisponibilita;
use App\Models\OraLezione;
use App\Models\OrarioLezione;
use App\Models\OrarioVersione;
use App\Services\EsportaTabella;
use App\Services\OccupazioneAule;
use App\Services\Orario\Generatore;
use App\Services\Orario\Problema;
use App\Services\Sito;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Consultazione dell'orario (aperta a tutti), vincoli, generazione automatica e bozze. */
class OrarioController extends Controller
{
    private const CARICA = ['cattedra.docente', 'cattedra.classe', 'cattedra.materia', 'aulaAssegnata'];

    /** Senza accesso l'orario si vede solo se la scuola lo ha reso pubblico; non contiene dati di studenti. */
    private function visibile(Request $request): void
    {
        if (! $request->user() && impostazione('orario_pubblico', '1') !== '1') {
            abort(redirect()->guest(route('login')));
        }
    }

    /** Solo il personale vede le ore di sostegno: per tutti gli altri rivelerebbero la presenza di alunni seguiti. */
    private function interno(): bool
    {
        return (bool) auth()->user()?->personale();
    }

    private function lezioni(): Builder
    {
        return OrarioLezione::correnti()->when(! $this->interno(), fn ($q) => $q->whereHas('cattedra', fn ($c) => $c->senzaSostegno()));
    }

    /** @return array{classe: Collection, docente: Collection, aula: Collection} */
    private function soggetti(): array
    {
        $cattedre = Cattedra::whereIn('classe_id', Classe::correnti()->reorder()->select('id'))->when(! $this->interno(), fn ($q) => $q->senzaSostegno());

        return [
            'classe' => Classe::correnti()->get()->mapWithKeys(fn ($c) => [$c->id => $c->nome]),
            'docente' => Docente::where(fn ($q) => $q->whereIn('id', (clone $cattedre)->select('docente_id'))->orWhereHas('disposizioni'))->orderBy('cognome')->orderBy('nome')->get()->mapWithKeys(fn ($d) => [$d->id => $d->nominativo]),
            'aula' => Aula::where('attiva', true)->orderBy('nome')->pluck('nome', 'id'),
        ];
    }

    private function filtra(Builder $q, string $tipo, int $id): Builder
    {
        return match ($tipo) {
            'classe' => $q->whereRelation('cattedra', 'classe_id', $id),
            'docente' => $q->whereRelation('cattedra', 'docente_id', $id),
            default => $q->where('aula_id', $id),
        };
    }

    /** Ore a disposizione per docente, come "giorno-ora". */
    private function disposizioni(?int $docente = null): Collection
    {
        return Disposizione::when($docente, fn ($q) => $q->where('docente_id', $docente))->get()->groupBy('docente_id')->map(fn ($x) => $x->map(fn ($d) => "$d->giorno-$d->ora")->flip());
    }

    private function proprioGruppo(Request $request, Classe $classe): ?int
    {
        $alunno = $request->user()?->famiglia() && $classe->articolata() ? $request->user()->alunniSeguiti()->first(fn ($a) => $a->classe?->is($classe)) : null;

        return $alunno ? $classe->gruppoDi($alunno)?->id : null;
    }

    /** Lezioni di tutta la classe e del gruppo indicato, senza quelle degli altri gruppi. */
    private function delGruppo(Collection $lezioni, ?GruppoClasse $gruppo): Collection
    {
        return $gruppo ? $lezioni->filter(fn ($l) => in_array($l->cattedra->gruppo_id, [null, $gruppo->id], true))->values() : $lezioni;
    }

    private function giorni(Collection $lezioni): array
    {
        $attivi = array_unique([...array_map('intval', Problema::regole()['giorni']), ...$lezioni->pluck('giorno')->all()]);

        return array_intersect_key(config('registro.giorni'), array_flip($attivi));
    }

    public function index(Request $request)
    {
        $this->visibile($request);
        $soggetti = $this->soggetti();
        $cerca = trim((string) $request->query('q'));
        $tipo = in_array($request->query('tipo'), ['classe', 'docente', 'aula'], true) ? $request->query('tipo') : null;
        $id = (int) $request->query('id');
        $trovati = [];
        if ($cerca !== '') {
            $chiave = Str::lower(Str::ascii(str_replace(['ª', 'º', '°', ' '], '', $cerca)));
            foreach ($soggetti as $t => $lista) {
                foreach ($lista as $k => $n) {
                    if (str_contains(Str::lower(Str::ascii(str_replace(['ª', ' '], '', $n))), $chiave)) {
                        $trovati[] = ['tipo' => $t, 'id' => $k, 'nome' => $n];
                    }
                }
            }
            if (count($trovati) === 1) {
                return redirect()->route('orari', array_diff_key($trovati[0], ['nome' => 1]));
            }
        } elseif (! $tipo || ! isset($soggetti[$tipo][$id])) {
            // Ognuno parte dal proprio orario.
            $u = $request->user();
            $mia = $u?->famiglia() ? $u->alunniSeguiti()->first()?->classe?->id : null;
            [$tipo, $id] = $mia ? ['classe', $mia] : ($u?->docente && isset($soggetti['docente'][$u->docente->id]) ? ['docente', $u->docente->id] : ['classe', (int) $soggetti['classe']->keys()->first()]);
        }
        // Chi ha figli o studia in una classe articolata parte dall'orario del proprio gruppo.
        $classe = $tipo === 'classe' && $cerca === '' ? Classe::with('gruppi')->find($id) : null;
        $gruppo = $classe?->gruppi->firstWhere('id', $request->query('gruppo') ?? $this->proprioGruppo($request, $classe));
        $lezioni = $cerca === '' && $id ? $this->filtra($this->lezioni()->with([...self::CARICA, 'cattedra.sostituzioni' => fn ($q) => $q->valideIl()->with('supplente')]), $tipo, $id)->get() : collect();
        $lezioni = $this->delGruppo($lezioni, $gruppo);
        $ore = OraLezione::orderBy('numero')->get();
        $adesso = now()->format('H:i');
        $ora = $ore->first(fn ($o) => $o->inizio <= $adesso && $adesso < $o->fine);

        // Chi non ha fatto l'accesso resta nelle pagine del sito della scuola, se è attivo.
        return view(! $request->user() && app(Sito::class)->attivo() ? 'sito.orario' : 'orario.index', [
            'soggetti' => $soggetti, 'tipo' => $tipo, 'id' => $id, 'cerca' => $cerca, 'trovati' => $trovati, 'nome' => $soggetti[$tipo][$id] ?? null, 'gruppi' => $classe?->gruppi ?? collect(), 'gruppo' => $gruppo,
            'lezioni' => $lezioni, 'ore' => $ore, 'giorni' => $this->giorni($lezioni), 'disposizioni' => $tipo === 'docente' && $cerca === '' && $id ? $this->disposizioni($id)->first() : null,
            'impegni' => $tipo === 'aula' && $id && $cerca === '' && $request->user()?->personale() ? app(OccupazioneAule::class)->prossimi($id) : collect(),
            'adesso' => $ora ? $lezioni->where('giorno', today()->dayOfWeekIso)->where('ora', $ora->numero) : collect(), 'oraAdesso' => $ora,
        ]);
    }

    /** PDF di un orario, di tutte le classi, docenti o aule, oppure il quadro generale dei docenti. */
    public function stampa(Request $request, string $tipo, ?int $id = null)
    {
        $this->visibile($request);
        $versione = $request->query('versione') ? OrarioVersione::findOrFail($request->query('versione')) : null;
        $this->consenti(! $versione || (bool) $request->user()?->gestione());
        $lezioni = ($versione ? $versione->lezioni()->getQuery() : $this->lezioni())->with(self::CARICA)->get();
        $ore = OraLezione::orderBy('numero')->get();
        $disposizioni = $versione ? collect() : $this->disposizioni();
        $comune = ['disposizioni' => $disposizioni, 'ore' => $ore, 'giorni' => $this->giorni($lezioni), 'bozza' => $versione && ! $versione->pubblicata_il];
        if ($tipo === 'quadro') {
            return Pdf::loadView('pdf.quadro-orario', $comune + ['docenti' => $lezioni->groupBy('cattedra.docente_id')->sortBy(fn ($l) => $l[0]->cattedra->docente->nominativo), 'soloDisposizione' => Docente::whereIn('id', $disposizioni->keys()->diff($lezioni->pluck('cattedra.docente_id')))->orderBy('cognome')->orderBy('nome')->get()])->setPaper('a3', 'landscape')->download('quadro-orario-docenti.pdf');
        }
        if ($tipo === 'classe') {
            // L'orario della classe si affigge e si distribuisce: il sostegno non vi compare mai.
            $lezioni = $lezioni->reject(fn ($l) => $l->cattedra->sostegno());
        }
        $soggetti = $this->soggetti()[$tipo];
        if ($tipo === 'classe' && $id && ($gruppo = GruppoClasse::where('classe_id', $id)->find($request->query('gruppo')))) {
            $lezioni = $this->delGruppo($lezioni, $gruppo);
            $soggetti[$id] = $gruppo->nome_completo;
        }
        abort_if($id && ! isset($soggetti[$id]), 404);
        $gruppi = $lezioni->groupBy(fn ($l) => match ($tipo) {
            'classe' => $l->cattedra->classe_id, 'docente' => $l->cattedra->docente_id, default => $l->aula_id
        });
        $pagine = ($id ? collect([$id => $soggetti[$id]]) : $soggetti)->map(fn ($n, $k) => ['nome' => $n, 'lezioni' => $gruppi[$k] ?? collect(), 'disposizioni' => $tipo === 'docente' ? $disposizioni[$k] ?? null : null])->filter(fn ($p) => $id || $p['lezioni']->isNotEmpty() || $p['disposizioni']);
        abort_if($pagine->isEmpty(), 404, 'Nessuna lezione in orario.');

        return Pdf::loadView('pdf.orario', $comune + ['pagine' => $pagine, 'tipo' => $tipo])->setPaper('a4', 'landscape')->download('orario-'.Str::slug($id ? $soggetti[$id] : ['classe' => 'classi', 'docente' => 'docenti', 'aula' => 'aule'][$tipo]).'.pdf');
    }

    public function esporta(string $formato, EsportaTabella $esporta)
    {
        $giorni = config('registro.giorni');

        return $esporta->risposta($formato, 'Orario delle lezioni', ['Classe', 'Giorno', 'Ora', 'Materia', 'Docente', 'Aula'],
            OrarioLezione::correnti()->with(self::CARICA)->get()->sortBy(fn ($l) => sprintf('%s-%d-%02d', $l->cattedra->classe->nome, $l->giorno, $l->ora))
                ->map(fn ($l) => [$l->cattedra->classe->nome, $giorni[$l->giorno], $l->ora, $l->cattedra->materia_gruppo, $l->cattedra->docente->nominativo, $l->locale])
                ->concat(Disposizione::with('docente')->orderBy('giorno')->orderBy('ora')->get()->map(fn ($d) => ['', $giorni[$d->giorno], $d->ora, Disposizione::NOME, $d->docente->nominativo, ''])));
    }

    // --- Generazione

    public function generatore()
    {
        abort_unless(anno_corrente(), 422, 'Definire l\'anno scolastico corrente.');
        $p = new Problema(OrarioLezione::correnti()->where('bloccata', true)->get());

        return view('orario.generatore', [
            'versioni' => OrarioVersione::with('autore')->where('anno_scolastico_id', anno_corrente()->id)->latest('id')->get(), 'regole' => $p->regole, 'controlli' => $p->controlli(),
            'numeri' => ['Classi' => $p->classi->count(), 'Docenti' => $p->cattedre->pluck('docente_id')->unique()->count(), 'Ore di lezione' => array_sum(array_column($p->attivita, 'durata')) + $p->affiancate->sum('ore_settimanali'), 'Locali' => $p->aule->count()],
            'bloccate' => OrarioLezione::correnti()->where('bloccata', true)->count(), 'pubblicate' => OrarioLezione::correnti()->count(),
        ]);
    }

    public function salvaRegole(Request $request)
    {
        $dati = $request->validate([
            'giorni' => 'required|array|min:1', 'giorni.*' => 'integer|between:1,6', 'max_giorno' => 'required|integer|between:1,12', 'max_consecutive' => 'required|integer|between:1,12', 'max_buche' => 'required|integer|between:0,20',
        ]);
        sort($dati['giorni']);
        Problema::salvaRegole(['giorni' => array_map('intval', $dati['giorni']), 'max_giorno' => (int) $dati['max_giorno'], 'max_consecutive' => (int) $dati['max_consecutive'], 'max_buche' => (int) $dati['max_buche'], 'cambio_sede' => $request->boolean('cambio_sede')]);
        Impostazione::scrivi('orario_pubblico', $request->boolean('orario_pubblico') ? '1' : '0');

        return $this->fatto('Regole salvate.');
    }

    public function genera(Request $request, Generatore $generatore)
    {
        $dati = $request->validate(['nome' => 'nullable|string|max:80', 'secondi' => ['required', Rule::in([10, 30, 60, 120])], 'versione' => 'nullable|exists:orario_versioni,id']);
        abort_unless(anno_corrente(), 422);
        $v = isset($dati['versione']) ? OrarioVersione::findOrFail($dati['versione']) : null;
        abort_if($v?->pubblicata_il, 422, 'Questa bozza è pubblicata: creane una nuova.');
        $fisse = OrarioLezione::correnti()->where('bloccata', true)->get();
        if ($errori = array_filter((new Problema($fisse))->controlli(), fn ($c) => $c[0] === 'errore')) {
            return back()->withErrors(array_column($errori, 1));
        }
        $blocco = Cache::lock('genera-orario', 200);
        if (! $blocco->get()) {
            return back()->withErrors('È già in corso un calcolo: attendi che finisca.');
        }
        set_time_limit($dati['secondi'] + 60);
        try {
            $v = $generatore->genera($dati['nome'] ?? 'Bozza del '.now()->format('d/m/Y H:i'), (float) $dati['secondi'], $request->user()->id, $fisse, $v);
        } finally {
            $blocco->release();
        }
        $n = count($v->esito['mancanti']);

        return $this->fatto($n ? "Restano $n attività da collocare: puoi continuare il calcolo o allentare i vincoli." : 'Orario completo: controllalo e poi pubblicalo.', 'orario.versione', $v);
    }

    public function copia(Request $request, Generatore $generatore)
    {
        return $this->fatto('Bozza creata dall\'orario in uso.', 'orario.versione', $generatore->copiaCorrente('Copia del '.now()->format('d/m/Y H:i'), $request->user()->id));
    }

    public function versione(Request $request, OrarioVersione $versione)
    {
        $soggetti = $this->soggetti();
        $tipo = in_array($request->query('tipo'), ['docente', 'aula'], true) ? $request->query('tipo') : 'classe';
        $id = (int) $request->query('id', $soggetti[$tipo]->keys()->first());
        $lezioni = $this->filtra($versione->lezioni()->getQuery()->with(self::CARICA), $tipo, $id)->get();

        return view('orario.versione', ['versione' => $versione, 'soggetti' => $soggetti, 'tipo' => $tipo, 'id' => $id, 'nome' => $soggetti[$tipo][$id] ?? '', 'lezioni' => $lezioni, 'ore' => OraLezione::orderBy('numero')->get(), 'giorni' => $this->giorni($lezioni)]);
    }

    public function scambia(Request $request, OrarioVersione $versione, Generatore $generatore)
    {
        $dati = $request->validate(['classe' => 'required|exists:classi,id', 'da' => ['required', 'regex:/^[1-6]-\d{1,2}$/'], 'a' => ['required', 'different:da', 'regex:/^[1-6]-\d{1,2}$/']]);
        abort_if($versione->pubblicata_il, 422, 'Una versione pubblicata non si modifica: creane una copia.');
        $coppia = fn ($v) => array_map('intval', explode('-', $v));
        $errori = $generatore->scambia($versione, (int) $dati['classe'], $coppia($dati['da']), $coppia($dati['a']));

        return $errori ? back()->withErrors($errori) : $this->fatto('Ore scambiate.');
    }

    public function pubblica(OrarioVersione $versione, Generatore $generatore)
    {
        abort_unless($versione->anno_scolastico_id === anno_corrente()?->id, 422);
        $generatore->pubblica($versione);

        return $this->fatto('Orario pubblicato: ora lo usano registro, supplenze e consultazione.', 'orari');
    }

    public function elimina(OrarioVersione $versione)
    {
        $versione->delete();

        return $this->fatto('Bozza eliminata. L\'orario pubblicato non cambia.', 'orario.generatore');
    }

    /** Un'ora bloccata resta dov'è quando si rigenera l'orario. */
    public function blocca(OrarioLezione $orario)
    {
        $orario->update(['bloccata' => ! $orario->bloccata]);

        return $this->fatto($orario->bloccata ? 'Ora bloccata: la generazione non la sposterà.' : 'Ora sbloccata.');
    }

    // --- Vincoli

    public function vincoli(Request $request)
    {
        $soggetti = $this->soggetti();
        $tipo = in_array($request->query('tipo'), ['classe', 'aula'], true) ? $request->query('tipo') : 'docente';
        $id = (int) $request->query('id', $soggetti[$tipo]->keys()->first());
        abort_if($soggetti[$tipo]->isNotEmpty() && ! isset($soggetti[$tipo][$id]), 404);

        return view('orario.vincoli', [
            'soggetti' => $soggetti, 'tipo' => $tipo, 'id' => $id, 'docente' => $tipo === 'docente' ? Docente::find($id) : null, 'classe' => $tipo === 'classe' ? Classe::find($id) : null, 'regole' => Problema::regole(),
            'celle' => Indisponibilita::where('tipo', $tipo)->where('soggetto_id', $id)->get()->mapWithKeys(fn ($i) => ["$i->giorno-$i->ora" => $i->livello]),
            'ore' => OraLezione::orderBy('numero')->get(), 'giorni' => $this->giorni(collect()),
        ]);
    }

    public function salvaVincoli(Request $request)
    {
        $dati = $request->validate([
            'tipo' => 'required|in:docente,classe,aula', 'id' => 'required|integer', 'celle' => 'nullable|array', 'celle.*' => 'nullable|in:no,evita',
            'giorno_libero' => 'nullable|integer|between:1,6', 'max_giorno' => 'nullable|integer|between:1,12', 'max_consecutive' => 'nullable|integer|between:1,12', 'max_buche' => 'nullable|integer|between:0,20',
            'ore_giorni' => 'nullable|array', 'ore_giorni.*' => 'nullable|integer|between:0,12', 'estendi' => 'nullable|in:indirizzo,anno',
        ]);
        abort_unless(isset($this->soggetti()[$dati['tipo']][$dati['id']]), 404);
        DB::transaction(function () use ($dati, $request) {
            Indisponibilita::where('tipo', $dati['tipo'])->where('soggetto_id', $dati['id'])->delete();
            foreach (array_filter($dati['celle'] ?? []) as $cella => $livello) {
                if (preg_match('/^([1-6])-(\d{1,2})$/', $cella, $m)) {
                    Indisponibilita::create(['tipo' => $dati['tipo'], 'soggetto_id' => $dati['id'], 'giorno' => $m[1], 'ora' => $m[2], 'livello' => $livello]);
                }
            }
            if ($dati['tipo'] === 'classe') {
                $classe = Classe::find($dati['id']);
                $ore = array_map('intval', array_filter(array_intersect_key($dati['ore_giorni'] ?? [], config('registro.giorni')), fn ($x) => $x !== null));
                // Di solito la durata vale per tutto un indirizzo, o per le classi dello stesso anno.
                $simili = ($dati['estendi'] ?? null) ? Classe::correnti()->where('ordine', $classe->ordine)->where('indirizzo_id', $classe->indirizzo_id)->when($classe->indirizzo_id === null, fn ($q) => $q->where('indirizzo', $classe->indirizzo))
                    ->when($dati['estendi'] === 'anno', fn ($q) => $q->where('anno', $classe->anno))->get() : collect();
                $simili->push($classe)->unique('id')->each->update(['ore_giorni' => $ore ?: null]);
            }
            if ($dati['tipo'] === 'docente') {
                $v = array_filter(array_map(fn ($x) => $x === null ? null : (int) $x, array_intersect_key($dati, array_flip(['giorno_libero', 'max_giorno', 'max_consecutive', 'max_buche']))), fn ($x) => $x !== null);
                Docente::find($dati['id'])->update(['vincoli_orario' => ($v + ($request->boolean('libero_tassativo') ? ['libero_tassativo' => true] : [])) ?: null]);
            }
        });

        return $this->fatto('Vincoli salvati.');
    }

    /** Come suddividere le ore di ogni cattedra: blocchi, ore in laboratorio, gruppi in parallelo. */
    public function attivita(Request $request)
    {
        $classi = Classe::correnti()->get();
        $classe = $classi->firstWhere('id', (int) $request->query('classe')) ?? $classi->first();

        return view('orario.attivita', ['classi' => $classi, 'classe' => $classe, 'problema' => new Problema,
            'cattedre' => $classe ? $classe->cattedre()->with(['docente', 'materia'])->get()->sortBy('materia.ordine') : collect()]);
    }

    public function salvaAttivita(Request $request, Classe $classe)
    {
        $dati = $request->validate(['righe' => 'required|array', 'righe.*.blocchi' => ['nullable', 'string', 'max:40', 'regex:/^\d{1,2}([\s,+\-]+\d{1,2})*$/'], 'righe.*.ore_speciali' => 'nullable|integer|between:0,24', 'righe.*.gruppo_parallelo' => 'nullable|string|max:20'],
            ['righe.*.blocchi.regex' => 'Scrivi la suddivisione come 2+1+1.']);
        $cattedre = $classe->cattedre()->with('materia')->get()->keyBy('id');
        foreach ($dati['righe'] as $id => $r) {
            if (! ($c = $cattedre[$id] ?? null)) {
                continue;
            }
            $blocchi = ($r['blocchi'] ?? null) ? implode('+', array_filter(array_map('intval', preg_split('/\D+/', $r['blocchi'])))) : null;
            if ($blocchi && array_sum(explode('+', $blocchi)) !== $c->ore_settimanali) {
                throw ValidationException::withMessages(["righe.$id.blocchi" => "{$c->materia->nome}: la somma di $blocchi non fa {$c->ore_settimanali} ore."]);
            }
            $c->update(['blocchi' => $blocchi, 'ore_speciali' => $r['ore_speciali'] ?? null, 'gruppo_parallelo' => $r['gruppo_parallelo'] ?? null]);
        }

        return $this->fatto('Suddivisione salvata.');
    }
}
