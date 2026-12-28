<?php

namespace App\Services;

use App\Models\AnnoScolastico;
use App\Models\Classe;
use App\Models\ElencoLibri;
use App\Models\Indirizzo;
use App\Models\Libro;
use App\Models\Materia;
use App\Models\PuntoRiunione;
use App\Models\Riunione;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/** Libri di testo: elenchi delle classi, tetti di spesa, verbali, dati ufficiali. */
class LibriDiTesto
{
    // --- Anni ed elenchi

    /** Da marzo ad agosto si lavora sulle adozioni dell'anno dopo. */
    public function annoProposto(): int
    {
        $corrente = $this->annoCorrente();

        return in_array(now()->month, range(3, 8), true) && now()->year === $corrente + 1 ? $corrente + 1 : $corrente;
    }

    public function annoCorrente(): int
    {
        return (int) (anno_corrente()?->inizio->year ?? (now()->month >= 9 ? now()->year : now()->year - 1));
    }

    /** @return array<int, string> anni che si possono aprire */
    public function anni(): array
    {
        $c = $this->annoCorrente();

        return ElencoLibri::distinct()->pluck('anno_inizio')->push($c, $c + 1)->unique()->sortDesc()->mapWithKeys(fn ($a) => [$a => $a.'/'.($a + 1)])->all();
    }

    /**
     * Crea gli elenchi che mancano, uno per classe, riportando come conferme i libri usati l'anno prima nella stessa classe.
     * Se le classi dell'anno richiesto non esistono ancora, valgono quelle in corso.
     */
    public function prepara(int $anno): int
    {
        $scolastico = AnnoScolastico::get()->first(fn ($a) => $a->inizio->year === $anno);
        $classi = $scolastico ? Classe::with('gruppi')->where('anno_scolastico_id', $scolastico->id)->get() : collect();
        $classi = $classi->isNotEmpty() ? $classi : Classe::with('gruppi')->correnti()->get();
        $correnti = Classe::correnti()->get()->keyBy(fn ($c) => "{$c->ordine}-{$c->anno}-{$c->sezione}-{$c->sede}");
        $n = 0;
        DB::transaction(function () use ($classi, $correnti, $anno, &$n) {
            foreach ($classi as $c) {
                if (ElencoLibri::di($c, $anno)->exists()) {
                    continue;
                }
                $e = ElencoLibri::create([
                    'anno_inizio' => $anno, 'ordine' => $c->ordine, 'anno' => $c->anno, 'sezione' => $c->sezione, 'sede' => $c->sede, 'indirizzo_id' => $c->indirizzo_id, 'indirizzo' => $c->indirizzo,
                    'gruppi' => $c->articolata() ? $c->gruppi->map(fn ($g) => ['nome' => $g->nome, 'indirizzo_id' => $g->indirizzo_id])->values()->all() : null,
                    'consiglio_id' => ($correnti["{$c->ordine}-{$c->anno}-{$c->sezione}-{$c->sede}"] ?? $c)->id,
                ]);
                $this->conferma($e);
                $n++;
            }
        });

        return $n;
    }

    /** Riporta i libri dell'anno prima, con il prezzo aggiornato del catalogo. */
    public function conferma(ElencoLibri $e): int
    {
        $prima = ElencoLibri::where(['anno_inizio' => $e->anno_inizio - 1, 'ordine' => $e->ordine, 'anno' => $e->anno, 'sezione' => $e->sezione, 'sede' => $e->sede])->with('adozioni.libro')->first();
        $gruppi = array_column($e->gruppi ?? [], 'nome');
        $n = 0;
        foreach ($prima?->adozioni ?? [] as $a) {
            $dove = ['libro_id' => $a->libro_id, 'disciplina' => $a->disciplina, 'gruppo' => in_array($a->gruppo, $gruppi, true) ? $a->gruppo : null];
            if (! $e->adozioni()->where($dove)->exists()) {
                $e->adozioni()->create($dove + ['materia_id' => $a->materia_id, 'prezzo' => $a->libro->prezzo ?? $a->prezzo, 'da_acquistare' => $a->da_acquistare, 'consigliato' => $a->consigliato]);
                $n++;
            }
        }

        return $n;
    }

    // --- Tetti di spesa

    public function percorso(?Indirizzo $i, string $ordine): ?string
    {
        if ($ordine === 'primo_grado') {
            return 'primo_grado';
        }
        $nome = mb_strtolower($i?->gruppo.' '.$i?->nome);
        foreach ($i ? config('libri.percorsi') : [] as $cerca => $percorso) {
            if (preg_match("/$cerca/u", $nome)) {
                return $percorso;
            }
        }

        return null;
    }

    public function incremento(): float
    {
        return (float) impostazione('libri_incremento', (string) config('libri.incremento'));
    }

    /** Importi dell'anno: quelli scritti dalla scuola o, finché mancano, gli ultimi conosciuti. @return array{anno: int, importi: array<string, array<int, ?float>>} */
    public function tetti(int $anno): array
    {
        return once(function () use ($anno) {
            $base = config('libri.anno');
            $scelto = DB::table('libri_tetti')->where('anno_inizio', '<=', $anno)->max('anno_inizio');
            if ($anno >= $base && ($scelto === null || $scelto < $base)) {
                $scelto = null;
            }
            if ($scelto === null) {
                return ['anno' => $base, 'importi' => array_map(fn ($t) => array_combine(range(1, count($t[1])), $t[1]), config('libri.tetti'))];
            }
            $importi = [];
            foreach (DB::table('libri_tetti')->where('anno_inizio', $scelto)->get() as $r) {
                $importi[$r->percorso][$r->anno] = $r->importo === null ? null : (float) $r->importo;
            }

            return ['anno' => (int) $scelto, 'importi' => $importi];
        });
    }

    /** @param array<string, array<int, ?string>> $importi */
    public function salvaTetti(int $anno, array $importi): void
    {
        $righe = [];
        foreach (config('libri.tetti') as $k => [, $anni]) {
            foreach (array_keys($anni) as $i) {
                $v = $importi[$k][$i + 1] ?? null;
                $righe[] = ['anno_inizio' => $anno, 'percorso' => $k, 'anno' => $i + 1, 'importo' => $v === null || $v === '' ? null : round((float) $v, 2)];
            }
        }
        DB::table('libri_tetti')->upsert($righe, ['anno_inizio', 'percorso', 'anno'], ['importo']);
    }

    /**
     * Spesa di una classe, o di un suo gruppo, e confronto con il tetto. La riduzione (10% se tutti i testi sono di tipo b,
     * 30% se sono tutti digitali) si applica prima; l'incremento massimo si calcola sull'importo già ridotto.
     */
    public function conto(ElencoLibri $e, ?string $gruppo = null, ?int $indirizzo = null): object
    {
        $e->loadMissing('adozioni.libro');
        $righe = $e->adozioni->filter(fn ($a) => $a->gruppo === null || $a->gruppo === $gruppo);
        $testi = $righe->reject->consigliato;
        $spesa = round($righe->filter->conta()->sum('prezzo'), 2);
        $versioni = $testi->map(fn ($a) => $a->libro->versione);
        $riduzione = match (true) {
            $testi->isEmpty() || $versioni->contains(null) || $versioni->contains('carta') => 0, $versioni->every(fn ($v) => $v === 'digitale') => 30, default => 10
        };
        $percorso = $this->percorso($indirizzo ? Indirizzo::find($indirizzo) : null, $e->ordine);
        $tabella = $this->tetti($e->anno_inizio);
        $base = $e->ordine === 'primaria' ? null : ($e->tetto ?? $tabella['importi'][$percorso][$e->anno] ?? null);
        $tetto = $base === null ? null : round($base * (100 - $riduzione) / 100, 2);
        $massimo = $tetto === null ? null : round($tetto * (100 + $this->incremento()) / 100, 2);

        return (object) [
            'gruppo' => $gruppo, 'spesa' => $spesa, 'base' => $base, 'riduzione' => $riduzione, 'tetto' => $tetto, 'massimo' => $massimo,
            'provvisorio' => $base !== null && $e->tetto === null && $tabella['anno'] !== $e->anno_inizio ? $tabella['anno'] : null,
            'senzaPrezzo' => $righe->filter(fn ($a) => $a->conta() && $a->prezzo === null)->count(), 'senzaVersione' => $e->ordine === 'primaria' ? 0 : $versioni->filter(fn ($v) => $v === null)->count(),
            'ridotto' => $base === null ? null : round($base * .9, 2),
            'esito' => match (true) {
                $tetto === null => 'senza', $spesa <= $tetto => 'entro', $spesa <= $massimo => 'motivare', default => 'oltre'
            },
        ];
    }

    // --- Verbali

    public static function riguarda(PuntoRiunione $p): bool
    {
        return (bool) preg_match('/libr[oi] di testo|adozion/iu', $p->titolo);
    }

    /** Elenchi di cui parla la riunione: quelli della classe per il suo consiglio, tutti per il collegio, solo gli sforamenti per il consiglio di istituto. */
    public function elenchi(Riunione $r): Collection
    {
        if (! modulo('libri') || ! $r->punti->contains(self::riguarda(...))) {
            return collect();
        }
        $q = ElencoLibri::with(['adozioni.libro', 'indirizzoStudio'])->ordinati();
        if ($r->classe_id) {
            return $q->where('consiglio_id', $r->classe_id)->where(fn ($w) => $w->where('stato', 'proposta')->orWhere('riunione_id', $r->id))->orderByDesc('anno_inizio')->get()
                ->filter(fn ($e) => $e->riunione_id === $r->id || $e->adozioni->isNotEmpty())->pipe(fn ($t) => $t->where('anno_inizio', $t->max('anno_inizio')))->values();
        }
        $tipo = mb_strtolower((string) $r->tipo?->nome);
        if (! str_contains($tipo, 'collegio') && ! str_contains($tipo, 'istituto')) {
            return collect();
        }
        $tutti = $q->where('anno_inizio', $this->annoDella($r))->has('adozioni')->get();

        return str_contains($tipo, 'istituto') ? $tutti->filter->sfora()->values() : $tutti;
    }

    /** Una riunione da marzo in poi parla dell'anno successivo. */
    private function annoDella(Riunione $r): int
    {
        return $r->data->month >= 3 ? $r->data->year : $r->data->year - 1;
    }

    /** Tabella da aggiungere al punto dell'ordine del giorno che parla dei libri di testo. */
    public function perVerbale(Riunione $r): string
    {
        $elenchi = $this->elenchi($r);
        if ($elenchi->isEmpty()) {
            return '';
        }

        return view('libri.verbale', ['r' => $r, 'elenchi' => $elenchi, 'libri' => $this])->render();
    }

    /** Il verbale del consiglio di classe è chiuso: la proposta è acquisita e non si modifica più. */
    public function verbaleChiuso(Riunione $r): void
    {
        if ($r->classe_id) {
            $r->loadMissing('punti');
            $this->elenchi($r)->each(fn ($e) => $e->stato === 'proposta' ? $e->update(['stato' => 'parere', 'riunione_id' => $r->id]) : null);
        }
    }

    public function verbaleRiaperto(Riunione $r): void
    {
        ElencoLibri::where('riunione_id', $r->id)->where('stato', 'parere')->get()->each->update(['stato' => 'proposta']);
    }

    // --- Ricerca di un libro

    /** @return Collection<int, array> prima i libri della scuola, poi quelli adottati nella regione */
    public function cerca(string $testo, bool $ovunque = false): Collection
    {
        $campi = ['isbn', 'titolo', 'sottotitolo', 'autori', 'volume', 'editore', 'prezzo'];
        $nostri = Libro::cerca($testo)->orderBy('titolo')->limit(15)->get();
        $q = DB::table('libri_repertorio')->whereNotIn('isbn', $nostri->pluck('isbn')->filter());
        foreach (array_filter(explode(' ', trim($testo))) as $p) {
            $q->where(fn ($w) => $w->where('titolo', 'like', "%$p%")->orWhere('autori', 'like', "%$p%")->orWhere('editore', 'like', "%$p%")->orWhere('isbn', 'like', str_replace('-', '', $p).'%'));
        }
        $altri = $q->orderByDesc('adozioni')->limit(max(5, 20 - $nostri->count()))->get();
        $esito = $nostri->map(fn ($l) => $l->only([...$campi, 'versione']) + ['da' => 'catalogo'])->toBase()
            ->concat($altri->map(fn ($l) => ['prezzo' => $l->prezzo === null ? null : (float) $l->prezzo] + array_intersect_key((array) $l, array_flip($campi)) + ['versione' => null, 'da' => 'repertorio']));
        // Fuori dagli elenchi del Ministero si cerca solo se lì il libro manca, o se chi scrive lo chiede.
        if (($esito->isEmpty() || $ovunque) && $this->serviziEsterni()) {
            $esito = $ovunque ? collect() : $esito;
            $esito = $esito->concat(app(MetadatiLibri::class)->cerca($testo));
        }

        return $esito->values();
    }

    public function serviziEsterni(): bool
    {
        return impostazione('libri_copertine', '1') === '1';
    }

    // --- Dati ufficiali

    /** Scarica l'elenco della regione dal portale dei dati aperti del Ministero in un file temporaneo. */
    public function scarica(string $regione): string
    {
        abort_unless(isset(config('libri.regioni')[$regione]), 422);
        try {
            $pagina = Http::connectTimeout(10)->timeout(40)->get(config('libri.catalogo').$regione);
            $sigla = Str::after($regione, 'ALT');
            if (! $pagina->successful() || ! preg_match_all('#/opendata/ALT'.$sigla.'\d+\.csv#', $pagina->body(), $m)) {
                throw new RuntimeException('Il portale del Ministero non risponde o ha cambiato indirizzo: scarica il file dal sito e caricalo qui.');
            }
            $file = tempnam(sys_get_temp_dir(), 'libri');
            $r = Http::connectTimeout(10)->timeout(400)->sink($file)->get('https://dati.istruzione.it'.collect($m[0])->sort()->last());
            if (! $r->successful()) {
                throw new RuntimeException('Il file del Ministero non è disponibile: riprova più tardi.');
            }

            return $file;
        } catch (RuntimeException $e) {
            throw $e;
        } catch (Throwable) {
            throw new RuntimeException('Lo scaricamento dal portale del Ministero si è interrotto: riprova.');
        }
    }

    /**
     * Legge un file nel formato del Ministero: riempie il repertorio e, per i codici indicati, gli elenchi ancora vuoti delle classi.
     *
     * @param  list<string>  $codici  codici meccanografici dei plessi
     * @return array{repertorio: int, elenchi: int, libri: int, mancanti: list<string>, piene: int}
     */
    public function importa(string $file, array $codici, int $anno): array
    {
        $f = fopen($file, 'r');
        $testa = array_map(fn ($c) => strtoupper(trim((string) $c, " \t\"\u{FEFF}")), fgetcsv($f, null, ',', '"', '') ?: []);
        if (array_diff(['CODICESCUOLA', 'ANNOCORSO', 'SEZIONEANNO', 'TIPOGRADOSCUOLA', 'COMBINAZIONE', 'DISCIPLINA', 'CODICEISBN', 'TITOLO', 'PREZZO'], $testa)) {
            fclose($f);
            throw new RuntimeException('Il file non ha le colonne degli elenchi pubblicati dal Ministero.');
        }
        $codici = array_map('strtoupper', $codici);
        $repertorio = $classi = [];
        while (($r = fgetcsv($f, null, ',', '"', '')) !== false) {
            if (count($r) !== count($testa)) {
                continue;
            }
            $r = array_map(fn ($v) => trim(mb_check_encoding($v, 'UTF-8') ? $v : mb_convert_encoding($v, 'UTF-8', 'Windows-1252')), array_combine($testa, $r));
            $isbn = $r['CODICEISBN'];
            if (! preg_match('/^\d{13}$/', $isbn)) {
                continue;
            }
            if (isset($repertorio[$isbn])) {
                $repertorio[$isbn]['adozioni']++;
            } else {
                $repertorio[$isbn] = ['isbn' => $isbn] + $this->libro($r) + ['adozioni' => 1];
            }
            if (in_array(strtoupper($r['CODICESCUOLA']), $codici, true)) {
                $classi[$this->grado($r['TIPOGRADOSCUOLA']).'-'.(int) $r['ANNOCORSO'].'-'.mb_strtoupper($r['SEZIONEANNO'])][$r['COMBINAZIONE']][] = $r;
            }
        }
        fclose($f);

        return DB::transaction(function () use ($repertorio, $classi, $anno) {
            foreach (array_chunk($repertorio, 500) as $gruppo) {
                DB::table('libri_repertorio')->upsert($gruppo, ['isbn'], ['titolo', 'sottotitolo', 'autori', 'volume', 'editore', 'prezzo', 'adozioni']);
            }

            return ['repertorio' => count($repertorio)] + $this->riempi($classi, $repertorio, $anno);
        });
    }

    private function riempi(array $classi, array $repertorio, int $anno): array
    {
        $esito = ['elenchi' => 0, 'libri' => 0, 'mancanti' => [], 'piene' => 0];
        if (! $classi) {
            return $esito;
        }
        $this->prepara($anno);
        $elenchi = ElencoLibri::where('anno_inizio', $anno)->withCount('adozioni')->get()->keyBy(fn ($e) => "{$e->ordine}-{$e->anno}-".mb_strtoupper($e->sezione));
        $materie = Materia::all();
        foreach ($classi as $chiave => $combinazioni) {
            if (! $e = $elenchi->get($chiave)) {
                $esito['mancanti'][] = str_replace('-', 'ª ', Str::after($chiave, '-'));

                continue;
            }
            if ($e->adozioni_count) {
                $esito['piene']++;

                continue;
            }
            // Due percorsi possono avere la stessa sezione: vale quello con il nome più vicino all'indirizzo della classe.
            $righe = collect($combinazioni)->sortByDesc(function ($x, $nome) use ($e) {
                similar_text(mb_strtolower((string) $nome), mb_strtolower((string) $e->indirizzo), $p);

                return $p;
            })->first();
            foreach ($righe as $r) {
                $isbn = $r['CODICEISBN'];
                $libro = Libro::firstOrCreate(['isbn' => $isbn], array_diff_key($repertorio[$isbn], ['isbn' => 1, 'adozioni' => 1]));
                $materia = $this->materia($r['DISCIPLINA'], $materie);
                $e->adozioni()->create([
                    'libro_id' => $libro->id, 'materia_id' => $materia?->id, 'disciplina' => mb_substr($materia->nome ?? Str::ucfirst(mb_strtolower($r['DISCIPLINA'])), 0, 150), 'prezzo' => $this->prezzo($r['PREZZO']),
                    'nuova' => strtoupper($r['NUOVAADOZ'] ?? '') === 'SI', 'da_acquistare' => strtoupper($r['DAACQUIST'] ?? 'SI') !== 'NO', 'consigliato' => ! in_array(strtoupper($r['CONSIGLIATO'] ?? 'NO'), ['NO', ''], true),
                ]);
                $esito['libri']++;
            }
            $e->update(['stato' => 'deliberata', 'origine' => 'ministero']);
            $esito['elenchi']++;
        }

        return $esito;
    }

    private function grado(string $v): string
    {
        return ['EE' => 'primaria', 'MM' => 'primo_grado'][strtoupper($v)] ?? 'secondo_grado';
    }

    private function materia(string $nome, Collection $materie): ?Materia
    {
        $n = Str::ascii(mb_strtolower($nome));

        return str_contains($n, 'religione') && ! str_contains($n, 'alternativ') ? $materie->firstWhere('tipo', 'irc') : $materie->first(fn ($m) => Str::ascii(mb_strtolower($m->nome)) === $n);
    }

    private function prezzo(string $v): ?float
    {
        $v = str_replace(',', '.', $v);

        return is_numeric($v) && $v >= 0 && $v < 10000 ? round((float) $v, 2) : null;
    }

    private function libro(array $r): array
    {
        $testo = fn (string $k, int $n) => ($v = preg_replace('/\s+/u', ' ', $r[$k] ?? '')) === '' || strtoupper($v) === 'ND' ? null : mb_substr($v, 0, $n);

        return ['titolo' => $testo('TITOLO', 300) ?? 'Senza titolo', 'sottotitolo' => $testo('SOTTOTITOLO', 300), 'autori' => ($a = $testo('AUTORI', 300)) ? mb_convert_case($a, MB_CASE_TITLE) : null, 'volume' => $testo('VOLUME', 20), 'editore' => ($e = $testo('EDITORE', 150)) ? mb_convert_case($e, MB_CASE_TITLE) : null, 'prezzo' => $this->prezzo($r['PREZZO'])];
    }

    /** Libri dell'anno e, se già pubblici, di quello successivo, per ogni studente seguito. */
    public function perFamiglia(User $u): Collection
    {
        $anno = $this->annoCorrente();

        return $u->alunniSeguiti()->map(function ($a) use ($anno) {
            $c = $a->classe;
            if (! $c) {
                return null;
            }
            $gruppo = $c->gruppoDi($a)?->nome;
            $prossimo = ElencoLibri::with('adozioni.libro')->where(['anno_inizio' => $anno + 1, 'ordine' => $c->ordine, 'anno' => $c->anno + 1, 'sezione' => $c->sezione, 'sede' => $c->sede])->first();

            return ['alunno' => $a, 'gruppo' => $gruppo, 'elenchi' => collect([ElencoLibri::with('adozioni.libro')->di($c, $anno)->first(), $prossimo])->filter(fn ($e) => $e?->pubblico())->sortByDesc('anno_inizio')->values()];
        })->filter()->values();
    }
}
