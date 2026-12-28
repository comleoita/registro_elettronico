<?php

namespace App\Services\Lamp;

use App\Models\Alunno;
use App\Models\AnnoScolastico;
use App\Models\Cattedra;
use App\Models\Classe;
use App\Models\Docente;
use App\Models\EventoPresenza;
use App\Models\Genitore;
use App\Models\ImportazioneLamp;
use App\Models\Indirizzo;
use App\Models\Iscrizione;
use App\Models\Lezione;
use App\Models\LogAttivita;
use App\Models\Materia;
use App\Models\Nota;
use App\Models\PresenzaOra;
use App\Models\Scrutinio;
use App\Models\Voto;
use App\Services\Credenziali;
use App\Support\CodiceFiscale;
use App\Support\Valutazione;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * Porta nel registro l'anno scolastico letto da LAMPSchool.
 * Tutto avviene in un'unica operazione: se qualcosa non riesce, il registro resta com'era.
 */
class Copia
{
    private ?Archivio $a = null;

    private array $analisi;

    private array $scelte;

    private string $fino;

    private int $autore;

    private AnnoScolastico $anno;

    /** @var array<int, Classe> */
    private array $classi = [];

    /** @var array<int, int> */
    private array $materie = [];

    /** @var array<int, Docente> */
    private array $docenti = [];

    /** @var array<int, int> */
    private array $alunni = [];

    /** @var array<int, list<array{0: int, 1: string, 2: ?string}>> classe, dal, al di ogni studente */
    private array $percorsi = [];

    private array $fatti = [];

    private array $saltati = [];

    public function __construct(private Credenziali $credenziali) {}

    /** Che cosa si toglie dal registro, per la conferma. @return array<string, int> */
    public static function daTogliere(ImportazioneLamp $i): array
    {
        $anno = AnnoScolastico::firstWhere('nome', $i->nome_anno);
        if (! $anno || ! $i->fino) {
            return [];
        }

        return array_filter(array_map(fn ($q) => $q->count(), self::vecchi($anno, $i->fino->format('Y-m-d'))));
    }

    /** Registrazioni dell'anno fino alla data scelta. */
    private static function vecchi(AnnoScolastico $anno, string $fino): array
    {
        $di = fn (string $m) => $m::whereIn('classe_id', Classe::where('anno_scolastico_id', $anno->id)->select('id'));

        return [
            'Ore di lezione' => $di(Lezione::class)->where('data', '<=', $fino), 'Voti' => $di(Voto::class)->where('data', '<=', $fino),
            'Assenze, ritardi e uscite' => $di(EventoPresenza::class)->where('data', '<=', $fino), 'Presenze nelle singole ore' => $di(PresenzaOra::class)->where('data', '<=', $fino),
            'Note' => $di(Nota::class)->where('data', '<=', $fino),
            'Scrutini' => $di(Scrutinio::class)->where(fn ($q) => $q->where('data', '<=', $fino)->orWhere(fn ($w) => $w->whereNull('data')->whereHas('periodo', fn ($p) => $p->where('fine', '<=', $fino)))),
        ];
    }

    /** Se un altro sta già lavorando a questa importazione non fa nulla e risponde no. */
    public function esegui(ImportazioneLamp $i): bool
    {
        $chiave = Cache::store('file')->lock("lampschool-{$i->id}", 3600);
        if (! $chiave->get()) {
            return false;
        }
        set_time_limit(3600);
        ignore_user_abort(true);
        try {
            $i->refresh();
            if ($i->stato !== 'copia') {
                return true;
            }
            $copia = $i->copia ?: self::copiaDiSicurezza($i);
            $i->update(['copia' => $copia]);
            DB::transaction(function () use ($i) {
                $risultato = $this->trasferisci($i);
                $i->update(['stato' => 'finita', 'risultato' => $risultato, 'messaggio' => null]);
                LogAttivita::scrivi('importazione', $i, ['da' => 'LAMPSchool', 'anno' => $i->nome_anno, 'fino' => $i->fino->format('Y-m-d')] + $risultato['fatti'], $i->autore_id);
            });
            // Il file si può togliere solo dopo averlo chiuso.
            $this->a = null;
            gc_collect_cycles();
            $i->pulisci();
        } catch (Throwable $e) {
            report($e);
            $this->a = null;
            $i->refresh()->update(['stato' => 'scelte', 'messaggio' => 'La copia non è riuscita e il registro è rimasto com\'era. Il dettaglio è nel file di log del server.']);
        } finally {
            $chiave->release();
        }

        return true;
    }

    /** Copia dell'intero registro prima di cancellare. Con MySQL la fa chi amministra il server. */
    private static function copiaDiSicurezza(ImportazioneLamp $i): ?string
    {
        if (DB::getDriverName() !== 'sqlite' || DB::getDatabaseName() === ':memory:') {
            return null;
        }
        $cartella = storage_path('app/private/copie');
        if (! is_dir($cartella)) {
            mkdir($cartella, 0700, true);
        }
        $file = "$cartella/prima-di-lampschool-{$i->id}-".now()->format('Ymd-His').'.sqlite';
        DB::statement('VACUUM INTO ?', [$file]);

        return $file;
    }

    private function trasferisci(ImportazioneLamp $i): array
    {
        [$this->a, $this->analisi, $this->scelte, $this->fino, $this->autore] = [new Archivio($i->percorso()), $i->analisi, $i->scelte, $i->fino->format('Y-m-d'), (int) $i->autore_id];
        $this->fatti = $this->saltati = $this->classi = $this->materie = $this->docenti = $this->alunni = $this->percorsi = [];
        $this->anno($i->nome_anno);
        $tolti = [];
        foreach (self::vecchi($this->anno, $this->fino) as $nome => $q) {
            $tolti[$nome] = $q->delete();
        }
        $this->materie();
        $this->docenti();
        $this->classi();
        $this->alunni();
        $this->genitori();
        $this->cattedre();
        $this->lezioni();
        $this->voti();
        $this->presenze();
        $this->note();
        if ($this->analisi['scrutini']) {
            $this->scrutini();
        } else {
            $this->salta('Scrutini: il registro ha un numero di periodi diverso', $this->a->conta('scrutini'));
        }

        return ['fatti' => $this->fatti, 'tolti' => array_filter($tolti), 'saltati' => $this->saltati];
    }

    private function conta(string $cosa, int $n = 1): void
    {
        $this->fatti[$cosa] = ($this->fatti[$cosa] ?? 0) + $n;
    }

    private function salta(string $perche, int $n = 1): void
    {
        if ($n) {
            $this->saltati[$perche] = ($this->saltati[$perche] ?? 0) + $n;
        }
    }

    private function anno(string $nome): void
    {
        $d = $this->analisi;
        $this->anno = AnnoScolastico::with('periodi')->firstWhere('nome', $nome) ?? AnnoScolastico::create(['nome' => $nome, 'inizio' => $d['inizio'], 'fine' => max($d['fine'], $d['inizio']), 'corrente' => ! AnnoScolastico::where('corrente', true)->exists()]);
        if ($this->anno->periodi->isEmpty()) {
            $fini = $d['periodi'] === 3 ? [$d['fine_primo'], $d['fine_secondo'], $d['fine']] : [$d['fine_primo'], $d['fine']];
            $dal = $d['inizio'];
            foreach ($fini as $k => $fine) {
                $this->anno->periodi()->create(['nome' => ['Primo', 'Secondo', 'Terzo'][$k].($d['periodi'] === 3 ? ' trimestre' : ' quadrimestre'), 'inizio' => $dal, 'fine' => $fine, 'finale' => $k === count($fini) - 1]);
                $dal = Carbon::parse($fine)->addDay()->format('Y-m-d');
            }
            $this->anno->load('periodi');
        }
        // Lezioni cominciate prima della data segnata nel registro: l'anno parte da lì.
        $prima = $this->a->estremo('lezioni', 'datalezione', 'min');
        if ($prima && $prima >= $d['anno'].'-09-01' && $prima < $this->anno->inizio->format('Y-m-d')) {
            $this->anno->periodi->sortBy('inizio')->first()->update(['inizio' => $prima]);
            $this->anno->update(['inizio' => $prima]);
        }
    }

    private function valida(?string $data): bool
    {
        return $data !== null && $data <= $this->fino && $data >= $this->analisi['anno'].'-08-01' && preg_match('/^\d{4}-\d\d-\d\d$/', $data);
    }

    private function materie(): void
    {
        foreach ($this->a->righe('materie') as $m) {
            $id = (int) $m['idmateria'];
            if (! isset($this->analisi['materie'][$id])) {
                continue;
            }
            $scelta = $this->analisi['materie'][$id]['uguale'] ?? $this->scelte['materie'][$id] ?? null;
            if (! $scelta || ! Materia::whereKey($scelta)->exists()) {
                $nuova = Materia::firstOrCreate(['nome' => Str::limit($m['denominazione'], 80, '')], ['sigla' => Str::limit($m['sigla'] ?: Str::upper(Str::ascii($m['denominazione'])), 5, ''), 'fa_media' => $m['media'] !== '0', 'ordine' => 90]);
                $scelta = $nuova->id;
                $this->conta('Materie nuove', (int) $nuova->wasRecentlyCreated);
            }
            $this->materie[$id] = (int) $scelta;
        }
    }

    /** Persona già presente secondo l'analisi o la scelta fatta, altrimenti null. */
    private function nota(string $tipo, int $id): ?int
    {
        $p = $this->analisi[$tipo][$id] ?? null;
        $scelta = $p['uguale'] ?? $this->scelte[$tipo][$id] ?? null;

        return $p && $scelta && ($p['uguale'] || isset($p['possibili'][$scelta])) ? (int) $scelta : null;
    }

    /** Aggiunge solo ciò che nel registro manca. */
    private function completa($persona, array $dati): void
    {
        $persona->fill(array_filter($dati, fn ($v, $k) => $v !== null && blank($persona->$k), ARRAY_FILTER_USE_BOTH));
        if ($persona->isDirty()) {
            $persona->save();
        }
    }

    private static function email(?string $e): ?string
    {
        return $e && filter_var($e, FILTER_VALIDATE_EMAIL) ? $e : null;
    }

    private static function testo(?string $s, int $max): ?string
    {
        return $s === null ? null : Str::limit($s, $max, '');
    }

    private function docenti(): void
    {
        $tipi = array_column(iterator_to_array($this->a->righe('utenti'), false), 'tipo', 'idutente');
        $usati = array_flip(array_column(iterator_to_array($this->a->righe('lezioni'), false), 'iddocente'));
        foreach ($this->a->righe('docenti') as $d) {
            $id = (int) $d['iddocente'];
            // Il dirigente in LAMPSchool è fra i docenti: qui ha già la sua utenza.
            if (! $d['cognome'] || (($tipi[$d['idutente']] ?? '') === 'P' && ! isset($usati[$id]))) {
                continue;
            }
            $dati = ['data_nascita' => $d['datanascita'], 'email' => self::email($d['email']), 'telefono' => self::testo($d['telcel'] ?? $d['telefono'], 30)];
            $nostro = ($n = $this->nota('docenti', $id)) ? Docente::find($n) : null;
            if ($nostro) {
                $this->completa($nostro, $dati);
                $this->conta('Docenti già presenti');
            } else {
                $nostro = Docente::create(['cognome' => $d['cognome'], 'nome' => $d['nome'] ?? '-', 'attivo' => true] + $dati);
                $this->conta('Docenti nuovi');
            }
            if (! $nostro->user_id) {
                $this->credenziali->genera($nostro, senzaCodice: true);
            }
            $this->docenti[$id] = $nostro;
        }
    }

    private function classi(): void
    {
        $d = $this->analisi;
        $nostre = Classe::where('anno_scolastico_id', $this->anno->id)->get();
        $prese = [];
        foreach ($this->a->righe('classi', 'cast(anno as integer), sezione') as $c) {
            [$ordine, $anno] = Analisi::ordine($d['livello'], (int) $c['anno']);
            if ($anno < 1 || $anno > 5) {
                $this->salta('Classi con un anno di corso non valido');

                continue;
            }
            $sezione = mb_strtoupper($c['sezione'] ?? '') ?: 'U';
            $sede = $d['plesso'] ? self::testo($c['specializzazione'], 80) : null;
            $chiave = $ordine.'|'.($d['plesso'] ? '' : $c['specializzazione']);
            $indirizzo = $ordine === 'primaria' ? Indirizzo::firstWhere('codice', 'SP') : Indirizzo::where('ordine', $ordine)->find($this->scelte['indirizzi'][$chiave] ?? 0);
            $nome = $indirizzo?->nome ?? ($d['plesso'] ? null : self::testo($c['specializzazione'], 120));
            $simili = $nostre->filter(fn ($x) => ! isset($prese[$x->id]) && $x->ordine === $ordine && $x->anno === $anno && mb_strtoupper($x->sezione) === $sezione);
            $nostra = $simili->first(fn ($x) => $x->sede === $sede && $x->indirizzo === $nome) ?? ($simili->count() === 1 && (! $sede || ! $simili->first()->sede || $simili->first()->sede === $sede) ? $simili->first() : null);
            if ($nostra) {
                $this->conta('Classi già presenti');
            } else {
                // LAMPSchool permette la stessa sezione in indirizzi diversi: qui la sezione prende la sigla dell'indirizzo.
                $libera = $sezione;
                for ($k = 0; Classe::where(['anno_scolastico_id' => $this->anno->id, 'ordine' => $ordine, 'anno' => $anno, 'sezione' => $libera, 'sede' => $sede])->exists(); $k++) {
                    $libera = Str::limit($sezione, 1, '').Str::limit(Str::upper(Str::slug((string) $c['specializzazione'], '')), 3, '').($k ?: '');
                }
                $nostra = Classe::create(['anno_scolastico_id' => $this->anno->id, 'anno' => $anno, 'sezione' => $libera, 'ordine' => $ordine, 'sede' => $sede, 'indirizzo_id' => $indirizzo?->id, 'indirizzo' => $nome,
                    'ore_settimanali' => ($o = (int) $c['oresett']) >= 10 && $o <= 50 ? $o : 30, 'coordinatore_id' => ($this->docenti[(int) $c['idcoordinatore']] ?? null)?->id]);
                $this->conta('Classi nuove');
            }
            $prese[$nostra->id] = true;
            $this->classi[(int) $c['idclasse']] = $nostra;
        }
    }

    private function alunni(): void
    {
        $comuni = array_column(iterator_to_array($this->a->righe('comuni'), false), 'denominazione', 'idcomune');
        $cambi = [];
        foreach ($this->a->righe('cambiamenticlasse', 'datafine, cast(idcambiamentoclasse as integer)') as $c) {
            $cambi[$c['idalunno']][] = $c;
        }
        $inizio = $this->anno->inizio->format('Y-m-d');
        $certificati = 0;
        foreach ($this->a->righe('alunni') as $r) {
            $id = (int) $r['idalunno'];
            $percorso = [];
            $dal = $inizio;
            foreach ($cambi[$id] ?? [] as $c) {
                if ($c['datafine'] && $c['datafine'] >= $dal) {
                    if (isset($this->classi[(int) $c['idclasse']])) {
                        $percorso[] = [$this->classi[(int) $c['idclasse']]->id, $dal, $c['datafine']];
                    }
                    $dal = Carbon::parse($c['datafine'])->addDay()->format('Y-m-d');
                }
            }
            if (isset($this->classi[(int) $r['idclasse']])) {
                $percorso[] = [$this->classi[(int) $r['idclasse']]->id, $dal, null];
            }
            if (! $percorso || ! $r['cognome']) {
                $this->salta('Studenti senza classe in quest\'anno');

                continue;
            }
            $cf = strtoupper((string) $r['codfiscale']);
            if ($cf !== '' && ! CodiceFiscale::valido($cf)) {
                $this->salta('Codici fiscali non validi, lasciati vuoti');
            }
            $cf = CodiceFiscale::valido($cf) ? $cf : null;
            $dati = [
                'codice_fiscale' => $cf, 'sesso' => in_array($s = strtoupper((string) $r['sesso']), ['M', 'F'], true) ? $s : null, 'data_nascita' => $r['datanascita'], 'luogo_nascita' => $comuni[$r['idcomnasc']] ?? null,
                'indirizzo' => $r['indirizzo'], 'comune' => $comuni[$r['idcomres']] ?? null, 'email' => self::email($r['email']), 'telefono' => self::testo($r['telcel'] ?? $r['telefono'], 30),
                'note_riservate' => collect(['Entrata' => $r['autentrata'], 'Uscita' => $r['autuscita']])->filter()->map(fn ($t, $k) => "$k (da LAMPSchool): $t")->join("\n") ?: null,
            ];
            $nostro = ($n = $this->nota('alunni', $id)) ? Alunno::find($n) : ($cf ? Alunno::firstWhere('codice_fiscale', $cf) : null);
            if ($nostro) {
                $this->completa($nostro, $dati);
                $this->conta('Studenti già presenti');
            } else {
                $nostro = Alunno::create(['cognome' => $r['cognome'], 'nome' => $r['nome'] ?? '-'] + $dati);
                $this->conta('Studenti nuovi');
            }
            $certificati += (int) ($r['certificato'] === '1' && ! $nostro->bes);
            $this->alunni[$id] = $nostro->id;
            $this->percorsi[$id] = $percorso;
            $this->iscrivi($nostro, $percorso);
        }
        $this->salta('Studenti con certificazione: indica il tipo nella loro scheda', $certificati);
    }

    private function iscrivi(Alunno $alunno, array $percorso): void
    {
        $sue = Iscrizione::where('alunno_id', $alunno->id)->whereHas('classe', fn ($q) => $q->where('anno_scolastico_id', $this->anno->id))->get();
        if ($sue->isNotEmpty()) {
            // Il registro sa già dov'è lo studente: vale la sua iscrizione.
            if (! $sue->contains('classe_id', end($percorso)[0])) {
                $this->salta('Studenti già iscritti qui in un\'altra classe: resta quella del registro');
            }

            return;
        }
        // Chi torna in una classe già lasciata ha una sola iscrizione, dalla prima entrata all'ultima uscita.
        foreach (collect($percorso)->groupBy(0) as $classe => $tratti) {
            $al = $tratti->last()[2];
            Iscrizione::create(['alunno_id' => $alunno->id, 'classe_id' => $classe, 'dal' => $tratti->first()[1], 'al' => $al, 'motivo_uscita' => $al ? 'Cambio di classe o trasferimento' : null]);
        }
    }

    private function genitori(): void
    {
        $figli = [];
        foreach ($this->a->righe('alunni') as $r) {
            if (isset($this->alunni[(int) $r['idalunno']]) && (int) $r['idtutore']) {
                $figli[$r['idtutore']][] = $this->alunni[(int) $r['idalunno']];
            }
        }
        $visti = [];
        foreach ($this->a->righe('tutori') as $t) {
            $suoi = array_unique([...($figli[$t['idtutore']] ?? []), ...(isset($this->alunni[(int) $t['idalunno']]) ? [$this->alunni[(int) $t['idalunno']]] : [])]);
            if (! $suoi) {
                continue;
            }
            if (! $t['cognome'] || ! $t['nome']) {
                $this->salta('Genitori senza nome in LAMPSchool');

                continue;
            }
            $k = Analisi::chiave("{$t['cognome']} {$t['nome']}");
            $dati = ['email' => self::email($t['email']), 'telefono' => self::testo($t['telcel'] ?? $t['telefono'], 30)];
            // Lo stesso genitore di due fratelli ha due schede: si uniscono solo se coincide anche un altro dato.
            $prove = array_filter([$t['datanascita'], $dati['email'], $dati['telefono']]);
            $nostro = Genitore::whereHas('alunni', fn ($q) => $q->whereIn('alunni.id', $suoi))->get()->first(fn ($g) => Analisi::chiave("{$g->cognome} {$g->nome}") === $k);
            foreach ($nostro ? [] : $prove as $p) {
                $nostro ??= $visti["$k|$p"] ?? null;
            }
            if ($nostro) {
                $this->completa($nostro, $dati);
            } else {
                $nostro = Genitore::create(['cognome' => $t['cognome'], 'nome' => $t['nome']] + $dati);
                $this->conta('Genitori nuovi');
            }
            foreach ($prove as $p) {
                $visti["$k|$p"] = $nostro;
            }
            $nostro->alunni()->syncWithoutDetaching(array_fill_keys($suoi, ['parentela' => ['P' => 'padre', 'M' => 'madre', 'T' => 'tutore'][strtoupper((string) $t['tipo'])] ?? 'genitore']));
        }
    }

    private function cattedre(): void
    {
        $sostegno = Materia::where('tipo', 'sostegno')->value('id');
        foreach ($this->a->righe('cattnosupp') as $c) {
            $materia = $this->materie[(int) $c['idmateria']] ?? null;
            $tipo = 'titolare';
            if ((int) $c['idalunno'] && $sostegno) {
                [$materia, $tipo] = [$sostegno, 'sostegno'];
            }
            [$docente, $classe] = [$this->docenti[(int) $c['iddocente']] ?? null, $this->classi[(int) $c['idclasse']] ?? null];
            if ($materia && $docente && $classe) {
                $this->conta('Cattedre nuove', (int) Cattedra::firstOrCreate(['docente_id' => $docente->id, 'classe_id' => $classe->id, 'materia_id' => $materia], ['tipo' => $tipo, 'ore_settimanali' => 1])->wasRecentlyCreated);
            }
        }
    }

    /** Inserisce a blocchi, saltando le righe che il registro ha già. */
    private function scrivi(string $tabella, string $cosa, iterable $righe): void
    {
        $adesso = now()->format('Y-m-d H:i:s');
        $blocco = [];
        $via = function () use (&$blocco, $tabella, $cosa) {
            if ($blocco) {
                $this->conta($cosa, DB::table($tabella)->insertOrIgnore($blocco));
                $blocco = [];
            }
        };
        foreach ($righe as $r) {
            $blocco[] = $r + ['created_at' => $adesso, 'updated_at' => $adesso];
            if (count($blocco) === 300) {
                $via();
            }
        }
        $via();
    }

    private function lezioni(): void
    {
        $firme = [];
        foreach ($this->a->righe('firme') as $f) {
            $firme[$f['idlezione']][(int) $f['iddocente']] = true;
        }
        $civica = array_flip(Materia::where('tipo', 'civica')->pluck('id')->all());
        $this->scrivi('lezioni', 'Ore di lezione', (function () use ($firme, $civica) {
            foreach ($this->a->righe('lezioni') as $l) {
                $classe = $this->classi[(int) $l['idclasse']] ?? null;
                if (! $this->valida($l['datalezione']) || ! $classe) {
                    continue;
                }
                $supplenza = (int) $l['idmateria'] === 0;
                $materia = $this->materie[(int) $l['idmateria']] ?? null;
                $docenti = array_intersect_key($this->docenti, ($firme[$l['idlezione']] ?? []) + ((int) $l['iddocente'] ? [(int) $l['iddocente'] => true] : []));
                if (! $docenti || (! $materia && ! $supplenza)) {
                    $this->salta('Lezioni senza docente o materia riconosciuti');

                    continue;
                }
                $argomento = implode("\n", array_unique(array_filter([$l['argomenti'], $l['attivita']]))) ?: null;
                $prima = (int) $l['orainizio'];
                for ($ora = $prima; $ora < $prima + max(1, min(10, (int) $l['numeroore'])); $ora++) {
                    if ($ora < 1 || $ora > 12) {
                        $this->salta('Lezioni senza un\'ora valida');

                        continue;
                    }
                    foreach ($docenti as $d) {
                        yield ['classe_id' => $classe->id, 'docente_id' => $d->id, 'materia_id' => $materia, 'data' => $l['datalezione'], 'ora' => $ora, 'tipo' => $supplenza ? 'supplenza' : 'ordinaria', 'argomento' => $argomento, 'educazione_civica' => isset($civica[$materia])];
                    }
                }
            }
        })());
    }

    private function voti(): void
    {
        $periodi = $this->anno->periodi->map(fn ($p) => [$p->inizio->format('Y-m-d'), $p->fine->format('Y-m-d')])->all();
        $periodo = fn (string $data) => array_find_key($periodi, fn ($p) => $data >= $p[0] && $data <= $p[1]) ?? 'x';
        $griglia = $ultima = [];
        // I voti rimasti dopo la data scelta tengono la loro colonna.
        foreach (DB::table('voti')->whereIn('classe_id', array_map(fn ($c) => $c->id, $this->classi))->get(['classe_id', 'materia_id', 'tipo', 'data', 'colonna']) as $v) {
            $g = "{$v->classe_id}|{$v->materia_id}|{$v->tipo}|".$periodo($v->data);
            $ultima[$g] = max($ultima[$g] ?? 0, (int) $v->colonna);
        }
        $this->scrivi('voti', 'Voti', (function () use ($periodo, &$griglia, &$ultima) {
            foreach ($this->a->righe('valutazioniintermedie', 'data, cast(idvalint as integer)') as $v) {
                if (! $this->valida($v['data'])) {
                    continue;
                }
                [$alunno, $materia, $docente] = [$this->alunni[(int) $v['idalunno']] ?? null, $this->materie[(int) $v['idmateria']] ?? null, $this->docenti[(int) $v['iddocente']] ?? null];
                $classe = ($this->classi[(int) $v['idclasse']] ?? null)?->id ?? $this->classeIl((int) $v['idalunno'], $v['data']);
                if (! $alunno || ! $materia || ! $docente || ! $classe) {
                    $this->salta('Voti senza studente, materia o docente riconosciuti');

                    continue;
                }
                $voto = (float) $v['voto'];
                $numero = $voto >= 1 && $voto <= 10;
                if (! $numero && ! $v['giudizio']) {
                    $this->salta('Voti vuoti, senza numero né giudizio');

                    continue;
                }
                $tipo = ['S' => 'scritto', 'P' => 'pratico'][strtoupper((string) $v['tipo'])] ?? 'orale';
                $g = "$classe|$materia|$tipo|".$periodo($v['data']);
                // Stessa prova, stessa colonna: chi ha già un voto in quel giorno ne apre un'altra.
                for ($k = 0; isset($griglia[$g][$v['data']][$k]['chi'][$alunno]); $k++);
                $griglia[$g][$v['data']][$k]['n'] ??= $ultima[$g] = min(255, ($ultima[$g] ?? 0) + 1);
                $griglia[$g][$v['data']][$k]['chi'][$alunno] = true;
                yield ['alunno_id' => $alunno, 'classe_id' => $classe, 'materia_id' => $materia, 'docente_id' => $docente->id, 'data' => $v['data'], 'tipo' => $tipo, 'valore' => $numero ? $voto : null, 'codice' => $numero ? null : 'NV', 'peso' => 100, 'commento' => $v['giudizio'], 'colonna' => $griglia[$g][$v['data']][$k]['n']];
            }
        })());
    }

    private function classeIl(int $alunno, string $data): ?int
    {
        foreach ($this->percorsi[$alunno] ?? [] as [$classe, $dal, $al]) {
            if ($data <= ($al ?? '9999')) {
                return $classe;
            }
        }

        return null;
    }

    private function presenze(): void
    {
        $classi = collect($this->classi)->keyBy('id');
        $ore = [];
        $orario = fn (?string $o) => $o && preg_match('/^\d\d:\d\d/', $o) && ! str_starts_with($o, '00:00') ? substr($o, 0, 5) : null;
        foreach (['assenze' => 'assenza', 'ritardi' => 'ritardo', 'usciteanticipate' => 'uscita'] as $tabella => $tipo) {
            $this->scrivi('eventi_presenza', ['assenza' => 'Assenze', 'ritardo' => 'Ritardi', 'uscita' => 'Uscite anticipate'][$tipo], (function () use ($tabella, $tipo, $classi, &$ore, $orario) {
                foreach ($this->a->righe($tabella) as $e) {
                    $id = (int) $e['idalunno'];
                    if (! $this->valida($e['data']) || ! isset($this->alunni[$id]) || ! $classe = $this->classeIl($id, $e['data'])) {
                        continue;
                    }
                    $sue = $ore[$classe] ??= $classi[$classe]->ore();
                    $alle = $orario($e['oraentrata'] ?? $e['orauscita'] ?? null);
                    $perse = (int) ($e['numeroore'] ?? 0);
                    $ora = match ($tipo) {
                        'assenza' => null,
                        'ritardo' => $alle ? ($sue->first(fn ($o) => $o->fine > $alle)?->numero ?? $sue->last()?->numero) : $perse + 1,
                        // Senza orario si conta all'indietro dall'ultima ora.
                        'uscita' => $alle ? ($sue->last(fn ($o) => $o->inizio < $alle)?->numero ?? 1) : max(1, (int) $sue->last()?->numero - $perse),
                    };
                    $si = $e['giustifica'] === '1';
                    yield ['alunno_id' => $this->alunni[$id], 'classe_id' => $classe, 'data' => $e['data'], 'tipo' => $tipo, 'ora' => $ora, 'orario' => $alle, 'giustificata_il' => $si ? ($e['datagiustifica'] ?? $e['data']).' 00:00:00' : null, 'motivazione' => $si ? 'Giustificata in LAMPSchool' : null];
                }
            })());
        }
    }

    private function note(): void
    {
        $chi = [];
        foreach ($this->a->righe('noteindalu') as $n) {
            $chi[$n['idnotaalunno']][] = (int) $n['idalunno'];
        }
        $riga = fn (array $n, ?int $alunno) => ['classe_id' => $this->classi[(int) $n['idclasse']]->id, 'alunno_id' => $alunno, 'autore_id' => ($this->docenti[(int) $n['iddocente']] ?? null)?->user_id ?? $this->autore, 'data' => $n['data'], 'tipo' => 'disciplinare', 'testo' => $n['testo'], 'provvedimento' => self::testo($n['provvedimenti'], 255)];
        $this->scrivi('note', 'Note', (function () use ($chi, $riga) {
            foreach (['notealunno', 'noteclasse'] as $tabella) {
                foreach ($this->a->righe($tabella) as $n) {
                    if (! $this->valida($n['data']) || ! $n['testo'] || ! isset($this->classi[(int) $n['idclasse']])) {
                        continue;
                    }
                    foreach ($tabella === 'noteclasse' ? [null] : array_intersect_key($this->alunni, array_flip($chi[$n['idnotaalunno']] ?? [])) as $alunno) {
                        yield $riga($n, $alunno);
                    }
                }
            }
        })());
    }

    private function scrutini(): void
    {
        $periodi = $this->anno->periodi->sortBy('inizio')->values();
        $aperti = $diClasse = [];
        foreach ($this->a->righe('scrutini') as $s) {
            $classe = $this->classi[(int) $s['idclasse']] ?? null;
            $periodo = $periodi[(int) $s['periodo'] - 1] ?? null;
            if (! $classe || ! $periodo || ! $this->valida($s['datascrutinio'])) {
                $this->salta('Scrutini senza data o successivi alla data scelta');

                continue;
            }
            $chiuso = strtoupper((string) $s['stato']) === 'C';
            $ora = fn (?string $o) => $o && ! str_starts_with($o, '00:00') ? substr($o, 0, 5) : null;
            $nostro = Scrutinio::firstOrCreate(['classe_id' => $classe->id, 'periodo_id' => $periodo->id], ['stato' => $chiuso ? 'chiuso' : 'aperto', 'data' => $s['datascrutinio'], 'ora_inizio' => $ora($s['orainizioscrutinio']), 'ora_fine' => $ora($s['orafinescrutinio']),
                'luogo' => self::testo($s['luogoscrutinio'], 80), 'chiuso_il' => $chiuso ? $s['datascrutinio'].' 00:00:00' : null, 'civica_discussa' => $chiuso]);
            if (! $nostro->wasRecentlyCreated) {
                $this->salta('Scrutini già presenti nel registro dopo la data scelta');

                continue;
            }
            $this->conta('Scrutini');
            $aperti[$classe->id][(int) $s['periodo']] = $nostro->id;
            $diClasse[$nostro->id] = $classe;
        }
        $del = fn (int $alunno, int $periodo) => collect($this->percorsi[$alunno] ?? [])->reverse()->map(fn ($p) => $aperti[$p[0]][$periodo] ?? null)->first(fn ($x) => $x !== null);

        $giudizi = [];
        foreach ($this->a->righe('giudizi') as $g) {
            $giudizi[(int) $g['idalunno']][(int) $g['periodo']] = $g['giudizio'];
        }
        $condotta = [];
        $this->scrivi('scrutinio_voti', 'Voti di scrutinio', (function () use ($del, &$condotta) {
            foreach ($this->a->righe('valutazionifinali') as $v) {
                $id = (int) $v['idalunno'];
                if (! $s = $del($id, (int) $v['periodo'])) {
                    continue;
                }
                [$voto, $nc, $testo] = $this->finale($v);
                if ((int) $v['idmateria'] === -1) {
                    $condotta[$s][$id] = [$voto, $testo];
                } elseif (isset($this->materie[(int) $v['idmateria']]) && ($voto !== null || $nc)) {
                    yield ['scrutinio_id' => $s, 'alunno_id' => $this->alunni[$id], 'materia_id' => $this->materie[(int) $v['idmateria']], 'proposto' => $voto, 'definitivo' => $voto, 'non_classificato' => $nc, 'ore_assenza' => max(0, (int) $v['assenze'])];
                }
            }
        })());

        $esiti = [];
        foreach ($this->a->righe('esiti') as $e) {
            $esiti[(int) $e['idalunno']] = $e;
        }
        $finale = $periodi->count();
        $this->scrivi('scrutinio_esiti', 'Esiti', (function () use ($del, $condotta, $giudizi, $esiti, $finale, $diClasse) {
            foreach ($this->alunni as $id => $nostro) {
                for ($p = 1; $p <= $finale; $p++) {
                    if (! $s = $del($id, $p)) {
                        continue;
                    }
                    [$voto, $testo] = $condotta[$s][$id] ?? [null, null];
                    $e = $p === $finale ? $esiti[$id] ?? null : null;
                    $esito = $e ? $this->scelte['esiti'][$e['esito']] ?? null : null;
                    $dopo = $e && (int) $e['integrativo'] ? $this->scelte['esiti'][$e['integrativo']] ?? null : null;
                    // Il credito esiste solo nel triennio delle superiori.
                    $credito = $e && (int) $e['credito'] && $diClasse[$s]->ordine === 'secondo_grado' && $diClasse[$s]->anno >= 3 ? (int) $e['credito'] : null;
                    yield ['scrutinio_id' => $s, 'alunno_id' => $nostro, 'comportamento' => $voto, 'giudizio_comportamento' => $testo, 'giudizio' => $giudizi[$id][$p] ?? null, 'esito' => $esito, 'esito_integrativo' => $esito === 'sospeso' && in_array($dopo, ['ammesso', 'non_ammesso'], true) ? $dopo : null, 'credito' => $credito];
                }
            }
        })());
    }

    /** Codici di LAMPSchool: 1-10 voto, 11 non classificato, 12-20 giudizio equivalente a 2-10, 21-30 giudizio di comportamento. @return array{0: ?int, 1: bool, 2: ?string} */
    private function finale(array $v): array
    {
        $codice = fn (?string $c) => is_numeric($c) && $c >= 1 && $c <= 30 ? (int) $c : null;
        $c = $codice($v['votounico']);
        if ($c === null) {
            // Scritto, orale e pratico separati: il registro ha un voto solo, la media arrotondata.
            $altri = array_filter(array_map(fn ($k) => ($n = $codice($v[$k])) !== null && $n !== 11 && $n <= 20 ? ($n > 11 ? $n - 10 : $n) : null, ['votoscritto', 'votoorale', 'votopratico']));
            if ($altri) {
                $this->conta('Voti separati uniti in uno', (int) (count($altri) > 1));

                return [Valutazione::arrotonda(array_sum($altri) / count($altri)), false, null];
            }
            $c = in_array('11', [$v['votoscritto'], $v['votoorale'], $v['votopratico']], true) ? 11 : null;
        }

        return match (true) {
            $c === null => [null, false, null],
            $c <= 10 => [$c, false, null],
            $c === 11 => [null, true, null],
            $c <= 20 => [$c - 10, false, null],
            default => [null, false, $this->analisi['giudizi'][sprintf('giudcomp%02d', $c - 20)] ?? null],
        };
    }
}
