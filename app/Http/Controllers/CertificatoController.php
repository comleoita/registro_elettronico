<?php

namespace App\Http\Controllers;

use App\Models\Alunno;
use App\Models\Certificato;
use App\Models\Classe;
use App\Models\Docente;
use App\Models\EsameStato;
use App\Models\Iscrizione;
use App\Models\User;
use App\Services\Certificati;
use App\Services\CopieProtocollate;
use App\Services\EsportaTabella;
use App\Services\Fascicoli;
use App\Services\PostaProtocollata;
use App\Support\TestoFormattato;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use RuntimeException;

/** Certificati rilasciati dalla segreteria, con il loro registro numerato. */
class CertificatoController extends Controller
{
    public function __construct(private Certificati $certificati) {}

    private function elenco(Request $request)
    {
        return Certificato::with(['autore', 'protocolli'])->cerca($request->query('q'))
            ->when(isset(Certificato::REGISTRI[$request->query('registro')]), fn ($q) => $q->where('registro', $request->query('registro')))
            ->when(isset(Certificato::TIPI[$request->query('tipo')]), fn ($q) => $q->where('tipo', $request->query('tipo')))
            ->when($request->integer('anno'), fn ($q, $a) => $q->where('anno', $a))->latest('id');
    }

    public function index(Request $request, PostaProtocollata $posta)
    {
        return view('certificati.index', ['certificati' => $this->elenco($request)->with(['alunno.genitori', 'docente', 'user'])->paginate(30)->withQueryString(), 'anni' => Certificato::distinct()->orderByDesc('anno')->pluck('anno', 'anno'), 'caselle' => $posta->caselle()]);
    }

    public function esporta(Request $request, string $formato, EsportaTabella $esporta)
    {
        return $esporta->risposta($formato, 'Registro dei certificati', ['Registro', 'Numero', 'Data', 'Certificato', 'Intestatario', 'Codice fiscale', 'Uso', 'Protocollo', 'Annullato'],
            $this->elenco($request)->get()->map(fn ($c) => [Certificato::REGISTRI[$c->registro], $c->numero_completo, $c->emesso_il->format('d/m/Y'), $c->titolo, $c->intestatario, $c->codice_fiscale, Certificato::USI[$c->uso] ?? 'Al posto del diploma', $c->protocolli->first()?->numero_completo, $c->annullato_il ? $c->annullato_il->format('d/m/Y').' - '.$c->annullamento_motivo : '']));
    }

    /** Studente, docente o altra persona della scuola; niente se si certifica per chi non è in anagrafica. */
    private function persona(Request $request): Alunno|Docente|User|null
    {
        return match (true) {
            $request->filled('alunno') => Alunno::findOrFail($request->integer('alunno')),
            $request->filled('docente') => Docente::findOrFail($request->integer('docente')),
            $request->filled('utente') => User::whereIn('ruolo', ['dsga', 'segreteria', 'ata'])->findOrFail($request->integer('utente')),
            default => null,
        };
    }

    private function tipi(Alunno|Docente|User|null $p): array
    {
        $si = match (true) {
            $p instanceof Alunno => ['iscrizione', 'frequenza', 'esito', 'esame', 'sostitutivo', 'altro'], $p !== null => ['servizio', 'altro'], default => ['frequenza', 'esame', 'sostitutivo', 'servizio', 'altro']
        };
        // Il duplicato del diploma del secondo ciclo lo rilascia l'Ufficio scolastico, non la scuola.
        if (! Classe::where('ordine', 'primo_grado')->exists()) {
            $si = array_diff($si, ['sostitutivo']);
        }

        return array_intersect_key(Certificato::TIPI, array_flip($si));
    }

    public function create(Request $request)
    {
        $persona = $this->persona($request);
        $q = trim((string) $request->query('q'));
        if (! $persona && ! $request->boolean('esterno')) {
            $trovati = $q === '' ? null : [
                'alunno' => Alunno::with('iscrizioneCorrente.classe')->cerca($q)->orderBy('cognome')->orderBy('nome')->limit(30)->get(),
                'docente' => Docente::cerca($q)->orderBy('cognome')->orderBy('nome')->limit(20)->get(),
                'utente' => User::whereIn('ruolo', ['dsga', 'segreteria', 'ata'])->where(fn ($w) => collect(explode(' ', $q))->filter()->each(fn ($p) => $w->where(fn ($x) => $x->where('cognome', 'like', "%$p%")->orWhere('nome', 'like', "%$p%"))))->orderBy('cognome')->limit(20)->get(),
            ];

            return view('certificati.cerca', compact('q', 'trovati'));
        }
        $tipi = $this->tipi($persona);
        $tipo = isset($tipi[$request->query('tipo')]) ? $request->query('tipo') : array_key_first($tipi);
        $iscrizioni = $persona instanceof Alunno ? $persona->iscrizioni()->with(['classe.annoScolastico', 'gruppo', 'alunno'])->orderByDesc('dal')->get() : collect();
        $iscrizione = $iscrizioni->firstWhere('id', $request->integer('iscrizione')) ?? $iscrizioni->first();
        $esami = $persona instanceof Alunno ? EsameStato::where('alunno_id', $persona->id)->get()->keyBy('ordine') : collect();
        $esame = match ($tipo) {
            'esame' => $esami['secondo_grado'] ?? $esami['primo_grado'] ?? null, 'sostitutivo' => $esami['primo_grado'] ?? null, default => null
        };
        $ordine = $tipo === 'sostitutivo' ? 'primo_grado' : ($esame->ordine ?? $iscrizione?->classe->ordine ?? 'secondo_grado');

        return view('certificati.nuovo', [
            'persona' => $persona, 'chi' => $this->chi($persona), 'tipi' => $tipi, 'tipo' => $tipo, 'iscrizioni' => $iscrizioni, 'iscrizione' => $iscrizione, 'esame' => $esame, 'ordine' => $ordine,
            'chiede' => $persona instanceof Alunno && in_array($tipo, ['esame', 'sostitutivo'], true), 'senzaScrutinio' => $tipo === 'esito' && ! $this->certificati->finale($iscrizione),
            'testo' => $this->certificati->bozza($tipo, $persona, $iscrizione, $esame, $request->integer('modello_id')), 'esenzione' => Certificati::esenzione($ordine), 'studio' => $this->registro($tipo, $persona) === 'studio', 'gettone' => (string) Str::uuid(),
            'gia' => $persona instanceof Alunno && $tipo === 'sostitutivo' ? Certificato::where('alunno_id', $persona->id)->where('tipo', $tipo)->whereNull('annullato_il')->latest('id')->first() : null,
        ]);
    }

    /** Parametro dell'indirizzo che indica la persona. */
    private function chi(Alunno|Docente|User|null $p): array
    {
        return match (true) {
            $p instanceof Alunno => ['alunno' => $p->id], $p instanceof Docente => ['docente' => $p->id], $p instanceof User => ['utente' => $p->id], default => ['esterno' => 1]
        };
    }

    private function registro(string $tipo, Alunno|Docente|User|null $p): string
    {
        return $tipo === 'servizio' || $p instanceof Docente || $p instanceof User ? 'servizio' : 'studio';
    }

    private function dati(Request $request): array
    {
        $p = $this->persona($request);
        $d = $request->validate([
            'tipo' => ['required', Rule::in(array_keys($this->tipi($p)))], 'titolo' => 'exclude_unless:tipo,altro|required|string|max:150', 'testo' => 'required|string|max:100000',
            'uso' => ['exclude_if:tipo,sostitutivo', 'required', Rule::in(array_keys(Certificato::USI))], 'bollo' => ['required', Rule::in(['esente', 'assolto'])], 'bollo_note' => ['required', 'string', 'max:200', $request->input('bollo') === 'assolto' ? 'regex:/^\d{14}$/' : 'min:5'],
            'intestatario' => [Rule::excludeIf($p !== null), 'required', 'string', 'max:170'], 'codice_fiscale' => [Rule::excludeIf($p !== null), 'nullable', 'string', 'size:16', 'alpha_num:ascii'], 'gettone' => 'required|uuid',
        ], ['bollo_note.required' => 'Scrivi il numero della marca da bollo oppure il motivo dell\'esenzione.', 'bollo_note.regex' => 'Il numero identificativo della marca da bollo ha 14 cifre.', 'codice_fiscale.size' => 'Il codice fiscale ha 16 caratteri.'], ['bollo_note' => 'bollo', 'codice_fiscale' => 'codice fiscale']);
        $testo = TestoFormattato::pulisci(preg_replace('#<img\b[^>]*>#i', '', $d['testo']));
        if (TestoFormattato::vuoto($testo)) {
            throw ValidationException::withMessages(['testo' => 'Scrivi il testo del certificato.']);
        }

        return ['testo' => $testo, 'uso' => $d['uso'] ?? 'sostitutivo', 'titolo' => $d['titolo'] ?? Certificato::TIPI[$d['tipo']], 'registro' => $this->registro($d['tipo'], $p), 'firma_a_mano' => $request->boolean('firma_a_mano'), 'visibile' => $request->boolean('visibile') && $p !== null,
            'intestatario' => $p->nominativo ?? $d['intestatario'], 'codice_fiscale' => $p ? Certificati::fiscale($p) : (($d['codice_fiscale'] ?? null) ? strtoupper($d['codice_fiscale']) : null),
            'alunno_id' => $p instanceof Alunno ? $p->id : null, 'docente_id' => $p instanceof Docente ? $p->id : null, 'user_id' => $p instanceof User ? $p->id : ($p instanceof Docente ? $p->user_id : null),
        ] + $d;
    }

    public function anteprima(Request $request)
    {
        return CopieProtocollate::risposta($this->certificati->pdf(new Certificato($this->dati($request))), 'anteprima-certificato.pdf');
    }

    public function store(Request $request)
    {
        $d = $this->dati($request);
        if (str_contains(html_entity_decode($d['testo']), Certificati::MANCA) || preg_match('/\[[a-z_]+\]/', $d['testo'])) {
            throw ValidationException::withMessages(['testo' => 'Mancano dei dati: completa o togli i punti segnati con "…".']);
        }
        set_time_limit(120);
        $c = $this->certificati->emetti($d, $request->user());
        $prot = $c->protocolli()->first();

        return $this->fatto("{$c->titolo} n. {$c->numero_completo} emesso".($prot ? ", protocollo {$prot->numero_completo}." : '.'), 'certificati.index');
    }

    public function pdf(Request $request, Certificato $certificato)
    {
        $this->consenti($certificato->visibileA($request->user()));

        return $this->certificati->scarica($certificato);
    }

    public function annulla(Request $request, Certificato $certificato)
    {
        abort_if($certificato->annullato_il, 422, 'Il certificato è già annullato.');
        $this->certificati->annulla($certificato, $request->validate(['motivo' => 'required|string|min:3|max:300'])['motivo'], $request->user());

        return $this->fatto('Certificato annullato: il suo numero non si riusa.');
    }

    /** Email protocollata con il certificato allegato. */
    public function invia(Request $request, Certificato $certificato, PostaProtocollata $posta)
    {
        abort_if($certificato->annullato_il, 422, 'Il certificato è annullato.');
        $d = $request->validate(['a' => 'required|email:rfc|max:190', 'casella' => ['required', Rule::in(array_keys($posta->caselle()))], 'messaggio' => 'required|string|max:5000'], ['casella.*' => 'Prima configura l\'invio in Impostazioni, Posta elettronica.'], ['a' => 'indirizzo']);
        $f = app(Fascicoli::class);
        $file = $this->certificati->allegato($certificato);
        try {
            $r = $posta->scrivi($d['casella'], [$d['a']], "{$certificato->titolo} - {$certificato->intestatario}", '<p>'.nl2br(e($d['messaggio']), false).'</p>', [$file], null,
                ['fascicoli' => array_filter([$certificato->alunno ? $f->studente($certificato->alunno) : ($certificato->user ? $f->personale($certificato->user) : null)])]);
        } catch (InvalidArgumentException|RuntimeException $e) {
            return back()->withErrors($e->getMessage());
        } finally {
            @unlink($file->getPathname());
        }

        return $this->fatto("Email registrata con protocollo n. {$r->numero_completo}. Qui sotto vedi se è partita.", 'protocollo.posta.show', $r);
    }

    /** Risultati degli esami di Stato di una classe terminale. */
    public function esami(Request $request)
    {
        $classi = Classe::with('annoScolastico')->where(fn ($q) => $q->where(fn ($w) => $w->where('ordine', 'secondo_grado')->where('anno', 5))->orWhere(fn ($w) => $w->where('ordine', 'primo_grado')->where('anno', 3)))
            ->get()->sortBy([fn ($a, $b) => $b->annoScolastico->nome <=> $a->annoScolastico->nome, fn ($a, $b) => $a->nome <=> $b->nome])->values();
        $classe = $classi->firstWhere('id', $request->integer('classe')) ?? $classi->first();
        $iscrizioni = $classe ? $this->finali($classe) : collect();

        return view('certificati.esami', ['classi' => $classi, 'classe' => $classe, 'iscrizioni' => $iscrizioni, 'esami' => EsameStato::where('ordine', $classe?->ordine)->where('anno_scolastico', $classe?->annoScolastico->nome)->whereIn('alunno_id', $iscrizioni->pluck('alunno_id'))->get()->keyBy('alunno_id')]);
    }

    /** Studenti rimasti in classe fino alla fine. */
    private function finali(Classe $c)
    {
        return Iscrizione::with(['alunno', 'gruppo'])->where('classe_id', $c->id)->where(fn ($q) => $q->whereNull('al')->orWhere('al', '>=', $c->annoScolastico->fine->copy()->subMonths(3)->format('Y-m-d')))->get()->sortBy('alunno.nominativo')->values();
    }

    private function regole(string $ordine): array
    {
        [$min, $max] = EsameStato::VOTI[$ordine];

        return ["nullable|integer|between:$min,$max", "Il voto va da $min a $max.", $max];
    }

    public function salvaEsami(Request $request, Classe $classe)
    {
        abort_unless($classe->terminale(), 404);
        [$regola, $messaggio, $max] = $this->regole($classe->ordine);
        $d = $request->validate(['data' => 'nullable|date', 'commissione' => 'nullable|string|max:60', 'esami' => 'required|array', 'esami.*.voto' => $regola, 'esami.*.diploma' => 'nullable|string|max:60', 'esami.*.lode' => 'nullable|boolean'], ['esami.*.voto.*' => $messaggio]);
        $n = 0;
        DB::transaction(function () use ($d, $classe, $max, &$n) {
            foreach ($this->finali($classe) as $i) {
                $x = $d['esami'][$i->alunno_id] ?? null;
                if ($x === null) {
                    continue;
                }
                $chiave = ['alunno_id' => $i->alunno_id, 'ordine' => $classe->ordine];
                if (($x['voto'] ?? null) === null) {
                    EsameStato::where($chiave)->where('anno_scolastico', $classe->annoScolastico->nome)->first()?->delete();

                    continue;
                }
                EsameStato::updateOrCreate($chiave, ['anno_scolastico' => $classe->annoScolastico->nome, 'indirizzo' => mb_substr((string) ($i->gruppo?->denominazione ?? $classe->indirizzo), 0, 160) ?: null, 'voto' => $x['voto'], 'lode' => ($x['lode'] ?? false) && (int) $x['voto'] === $max, 'diploma' => $x['diploma'] ?? null, 'commissione' => $d['commissione'] ?? null, 'data' => $d['data'] ?? null]);
                $n++;
            }
        });

        return $this->fatto("Risultati salvati: $n studenti.");
    }

    /** Esame di un solo studente, anche di anni che il registro non ha. */
    public function salvaEsame(Request $request, Alunno $alunno)
    {
        $ordine = $request->validate(['ordine' => ['required', Rule::in(array_keys(EsameStato::VOTI))]])['ordine'];
        [$regola, $messaggio, $max] = $this->regole($ordine);
        $d = $request->validate(['anno_scolastico' => ['required', 'regex:#^\d{4}/\d{4}$#'], 'indirizzo' => 'nullable|string|max:160', 'voto' => str_replace('nullable', 'required', $regola), 'commissione' => 'nullable|string|max:60', 'data' => 'nullable|date', 'diploma' => 'nullable|string|max:60'], ['voto.*' => $messaggio, 'anno_scolastico.regex' => 'Scrivi l\'anno scolastico come 2025/2026.']);
        EsameStato::updateOrCreate(['alunno_id' => $alunno->id, 'ordine' => $ordine], ['lode' => $request->boolean('lode') && (int) $d['voto'] === $max] + $d);

        return $this->fatto('Dati dell\'esame salvati: il testo è aggiornato.');
    }
}
