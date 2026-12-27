<?php

namespace App\Http\Controllers\Corsi;

use App\Http\Controllers\Controller;
use App\Models\Corsi\Domanda;
use App\Models\Corsi\Elemento;
use App\Models\Corsi\Tentativo;
use App\Models\Materia;
use App\Models\User;
use App\Services\CorrezioneQuiz;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Domande dei quiz e dell'archivio, e svolgimento da parte dello studente. */
class QuizController extends Controller
{
    public function __construct(private CorrezioneQuiz $quiz) {}

    // --- Domande del quiz

    private function docente(Request $request, Elemento $elemento, bool $scrive = true): void
    {
        abort_unless($elemento->tipo === 'quiz', 404);
        $this->consenti($elemento->corso->gestisce($request->user()));
        abort_if($scrive && $elemento->tentativi()->exists(), 422, 'Qualcuno ha già iniziato il quiz: le domande non si possono più cambiare. Puoi correggere i punti dalla pagina di ogni studente, oppure copiare il quiz.');
    }

    public function domande(Request $request, Elemento $elemento)
    {
        $this->docente($request, $elemento, false);
        $corso = $elemento->corso;

        return view('corsi.domande', ['elemento' => $elemento, 'corso' => $corso, 'domande' => $elemento->domande, 'quiz' => $this->quiz, 'bloccato' => $elemento->tentativi()->exists(),
            'archivio' => Domanda::archivio($request->user())->with(['materia', 'user'])->when($corso->materia_id, fn ($q) => $q->where(fn ($w) => $w->where('materia_id', $corso->materia_id)->orWhereNull('materia_id')))->orderByDesc('id')->limit(200)->get()]);
    }

    public function crea(Request $request, Elemento $elemento)
    {
        $this->docente($request, $elemento);

        return view('corsi.domanda', ['domanda' => new Domanda(['tipo' => $this->tipo($request), 'punti' => 1, 'dati' => []]), 'elemento' => $elemento, 'materie' => collect()]);
    }

    public function salva(Request $request, Elemento $elemento)
    {
        $this->docente($request, $elemento);
        $u = $request->user();
        $dati = $this->valida($request) + ['user_id' => $u->id, 'materia_id' => $elemento->corso->materia_id];
        $elemento->domande()->create($dati + ['ordine' => 1 + (int) $elemento->domande()->max('ordine')]);
        if ($request->boolean('in_archivio')) {
            Domanda::create($dati);
        }

        return $this->fatto('Domanda aggiunta.', 'corsi.domande', $elemento);
    }

    /** Copia nel quiz domande dell'archivio. */
    public function daArchivio(Request $request, Elemento $elemento)
    {
        $this->docente($request, $elemento);
        $scelte = $request->validate(['domande' => 'required|array', 'domande.*' => 'integer'], ['domande.required' => 'Scegli almeno una domanda.'])['domande'];
        $ordine = (int) $elemento->domande()->max('ordine');
        $trovate = Domanda::archivio($request->user())->whereIn('id', $scelte)->orderBy('id')->get();
        foreach ($trovate as $d) {
            $elemento->domande()->create($d->only(['tipo', 'testo', 'dati', 'punti', 'spiegazione', 'materia_id']) + ['user_id' => $request->user()->id, 'ordine' => ++$ordine]);
        }

        return $this->fatto($trovate->count() === 1 ? 'Domanda aggiunta.' : $trovate->count().' domande aggiunte.', 'corsi.domande', $elemento);
    }

    /** Una domanda del quiz si cambia finché nessuno ha iniziato; una dell'archivio la cambia chi l'ha scritta. */
    private function puoModificare(Request $request, Domanda $domanda): void
    {
        $domanda->elemento ? $this->docente($request, $domanda->elemento) : $this->consenti($request->user()->insegnante() && $domanda->user_id === $request->user()->id);
    }

    public function modifica(Request $request, Domanda $domanda)
    {
        $this->puoModificare($request, $domanda);

        return view('corsi.domanda', ['domanda' => $domanda, 'elemento' => $domanda->elemento, 'materie' => $this->materie($request->user())]);
    }

    public function aggiorna(Request $request, Domanda $domanda)
    {
        $this->puoModificare($request, $domanda);
        $domanda->update($this->valida($request, $domanda->tipo) + ($domanda->elemento ? [] : $this->perArchivio($request)));

        return $domanda->elemento ? $this->fatto('Domanda modificata.', 'corsi.domande', $domanda->elemento) : $this->fatto('Domanda modificata.', 'corsi.archivio');
    }

    public function elimina(Request $request, Domanda $domanda)
    {
        $this->puoModificare($request, $domanda);
        $domanda->delete();

        return $this->fatto('Domanda eliminata.');
    }

    public function sposta(Request $request, Domanda $domanda)
    {
        abort_unless($domanda->elemento !== null, 404);
        $this->puoModificare($request, $domanda);
        $request->validate(['verso' => 'required|in:su,giu']);
        $voci = $domanda->elemento->domande()->get()->values()->all();
        $i = array_search($domanda->id, array_column($voci, 'id'), true);
        $j = $i + ($request->input('verso') === 'su' ? -1 : 1);
        if (isset($voci[$j])) {
            [$voci[$i], $voci[$j]] = [$voci[$j], $voci[$i]];
        }
        foreach ($voci as $n => $d) {
            Domanda::whereKey($d->id)->update(['ordine' => $n + 1]);
        }

        return redirect(route('corsi.domande', $domanda->elemento)."#domanda-$domanda->id");
    }

    // --- Archivio

    private function materie(User $u)
    {
        return $u->cattedreAttive()->pluck('materia')->filter(fn ($m) => $m->tipo !== 'sostegno')->unique('id')->sortBy('nome')->pluck('nome', 'id');
    }

    private function perArchivio(Request $request): array
    {
        return $request->validate(['materia_id' => ['nullable', Rule::in($this->materie($request->user())->keys())]]) + ['condivisa' => $request->boolean('condivisa')];
    }

    public function archivio(Request $request)
    {
        $u = $request->user();
        $materia = $request->integer('materia');
        $domande = Domanda::archivio($u)->with(['materia', 'user'])->when($materia, fn ($q) => $q->where('materia_id', $materia))->orderByDesc('id')->paginate(40)->withQueryString();

        return view('corsi.archivio', ['domande' => $domande, 'materie' => Materia::whereIn('id', Domanda::archivio($u)->select('materia_id'))->orderBy('nome')->pluck('nome', 'id')->union($this->materie($u)), 'quiz' => $this->quiz]);
    }

    public function creaInArchivio(Request $request)
    {
        return view('corsi.domanda', ['domanda' => new Domanda(['tipo' => $this->tipo($request), 'punti' => 1, 'dati' => []]), 'elemento' => null, 'materie' => $this->materie($request->user())]);
    }

    public function salvaInArchivio(Request $request)
    {
        Domanda::create($this->valida($request) + $this->perArchivio($request) + ['user_id' => $request->user()->id]);

        return $this->fatto('Domanda salvata nell\'archivio.', 'corsi.archivio');
    }

    private function tipo(Request $request): string
    {
        return isset(Domanda::TIPI[$request->query('tipo')]) ? $request->query('tipo') : 'scelta';
    }

    /** Controlla la domanda e prepara risposte e soluzione. Le opzioni hanno un codice casuale: l'ordine non dice nulla. */
    private function valida(Request $request, ?string $tipo = null): array
    {
        $tipo ??= $request->validate(['tipo' => ['required', Rule::in(array_keys(Domanda::TIPI))]])['tipo'];
        $dati = $request->validate([
            'testo' => 'required|string|max:20000', 'punti' => 'required|numeric|between:0.25,100', 'spiegazione' => 'nullable|string|max:2000',
            'opzioni' => 'nullable|array|max:20', 'opzioni.*.testo' => 'nullable|string|max:500', 'opzioni.*.giusta' => 'nullable',
            'giusta' => 'nullable|in:v,f', 'accettate' => 'nullable|string|max:2000', 'valore' => 'nullable|string|max:30', 'tolleranza' => 'nullable|string|max:30',
            'coppie' => 'nullable|array|max:20', 'coppie.*.sinistra' => 'nullable|string|max:300', 'coppie.*.destra' => 'nullable|string|max:300',
        ]);
        $no = fn (string $m) => throw ValidationException::withMessages(['domanda' => $m]);
        $domanda = new Domanda(['testo' => $dati['testo']]);
        if ($domanda->testo === null) {
            $no('Scrivi il testo della domanda.');
        }
        $soluzione = match ($tipo) {
            'scelta', 'multipla' => (function () use ($dati, $tipo, $no) {
                $o = collect($dati['opzioni'] ?? [])->filter(fn ($x) => filled($x['testo'] ?? null))->map(fn ($x) => ['id' => Str::lower(Str::random(8)), 'testo' => trim($x['testo']), 'giusta' => ! empty($x['giusta'])])->values();
                $giuste = $o->where('giusta', true)->pluck('id')->all();
                if ($o->count() < 2) {
                    $no('Scrivi almeno due risposte.');
                }
                if ($o->pluck('testo')->map(fn ($t) => mb_strtolower($t))->unique()->count() < $o->count()) {
                    $no('Ci sono due risposte uguali.');
                }
                if (! $giuste || ($tipo === 'scelta' && count($giuste) > 1)) {
                    $no($tipo === 'scelta' ? 'Segna una sola risposta giusta.' : 'Segna almeno una risposta giusta.');
                }

                return ['opzioni' => $o->map(fn ($x) => ['id' => $x['id'], 'testo' => $x['testo']])->all(), 'giuste' => $giuste];
            })(),
            'vf' => ['giusta' => $dati['giusta'] ?? $no('Indica se è vero o falso.')],
            'breve' => ['accettate' => array_values(array_filter(array_map(trim(...), preg_split('/\R/', $dati['accettate'] ?? '')), fn ($x) => $x !== '')) ?: $no('Scrivi almeno una risposta accettata.')],
            'numerica' => ['valore' => CorrezioneQuiz::numero($dati['valore'] ?? '') ?? $no('Scrivi il numero giusto.'), 'tolleranza' => abs(filled($dati['tolleranza'] ?? null) ? CorrezioneQuiz::numero($dati['tolleranza']) ?? $no('La tolleranza deve essere un numero.') : 0)],
            'abbina' => (function () use ($dati, $no) {
                $c = collect($dati['coppie'] ?? [])->filter(fn ($x) => filled($x['sinistra'] ?? null) && filled($x['destra'] ?? null))->values();
                if ($c->count() < 2) {
                    $no('Scrivi almeno due coppie.');
                }
                // Due voci di destra uguali valgono come una sola.
                $destra = $c->pluck('destra')->map(trim(...))->unique()->mapWithKeys(fn ($t) => [$t => Str::lower(Str::random(8))]);
                $sinistra = $c->map(fn ($x) => ['id' => Str::lower(Str::random(8)), 'testo' => trim($x['sinistra']), 'destra' => $destra[trim($x['destra'])]]);

                return ['sinistra' => $sinistra->map(fn ($x) => ['id' => $x['id'], 'testo' => $x['testo']])->all(), 'destra' => $destra->map(fn ($id, $t) => ['id' => $id, 'testo' => (string) $t])->values()->all(), 'giuste' => $sinistra->pluck('destra', 'id')->all()];
            })(),
            default => [],
        };

        return ['tipo' => $tipo, 'testo' => $domanda->testo, 'punti' => $dati['punti'], 'spiegazione' => $dati['spiegazione'] ?? null, 'dati' => $soluzione];
    }

    // --- Svolgimento

    private function suo(Request $request, Tentativo $tentativo): void
    {
        $a = $request->user()->alunno;
        $this->consenti($request->user()->famiglia() && $a !== null && $tentativo->alunno_id === $a->id && $tentativo->elemento->assegnatoA($a) && $tentativo->elemento->corso->scrivibile());
    }

    public function inizia(Request $request, Elemento $elemento)
    {
        $a = $request->user()->alunno;
        $this->consenti($request->user()->famiglia() && $a !== null && $elemento->tipo === 'quiz' && $elemento->assegnatoA($a));

        return redirect()->route('corsi.tentativi.show', $this->quiz->inizia($elemento, $a));
    }

    public function svolgi(Request $request, Tentativo $tentativo)
    {
        $this->suo($request, $tentativo);
        if ($tentativo->aperto() && $tentativo->tempoFinito()) {
            $this->quiz->chiudi($tentativo);

            return $this->fatto('Il tempo è finito: sono state consegnate le risposte salvate.', 'corsi.elementi.show', $tentativo->elemento);
        }
        if (! $tentativo->aperto()) {
            return redirect()->route('corsi.elementi.show', $tentativo->elemento);
        }

        return response()->view('corsi.svolgi', ['tentativo' => $tentativo, 'elemento' => $tentativo->elemento, 'domande' => $this->quiz->domande($tentativo), 'quiz' => $this->quiz])->header('Cache-Control', 'no-store');
    }

    /** Salvataggio automatico delle risposte. */
    public function risposte(Request $request, Tentativo $tentativo)
    {
        $this->suo($request, $tentativo);
        $salvato = $this->quiz->salva($tentativo, (array) $request->input('risposte', []));

        return response()->json(['salvato' => $salvato, 'secondi' => $tentativo->scade_il ? max(0, (int) now()->diffInSeconds($tentativo->scade_il, false)) : null], $salvato ? 200 : 409);
    }

    public function consegna(Request $request, Tentativo $tentativo)
    {
        $this->suo($request, $tentativo);
        if (! $tentativo->aperto()) {
            return redirect()->route('corsi.elementi.show', $tentativo->elemento);
        }
        // Fuori tempo valgono solo le risposte già salvate.
        $intempo = $this->quiz->salva($tentativo, (array) $request->input('risposte', []));
        $this->quiz->chiudi($tentativo);

        return $this->fatto($intempo ? 'Quiz consegnato.' : 'Il tempo era finito: sono state consegnate le risposte salvate.', 'corsi.elementi.show', $tentativo->elemento);
    }
}
