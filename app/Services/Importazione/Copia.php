<?php

namespace App\Services\Importazione;

use App\Models\Alunno;
use App\Models\AnnoScolastico;
use App\Models\Classe;
use App\Models\Docente;
use App\Models\EventoPresenza;
use App\Models\Genitore;
use App\Models\ImportazioneLamp;
use App\Models\Indirizzo;
use App\Models\Iscrizione;
use App\Models\Lezione;
use App\Models\LogAttivita;
use App\Models\Nota;
use App\Models\OraLezione;
use App\Models\PresenzaOra;
use App\Models\Scrutinio;
use App\Models\Voto;
use App\Services\Credenziali;
use App\Services\ImportaAnagrafica;
use App\Support\CodiceFiscale;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * Porta nel registro l'anno scolastico letto da un altro registro.
 * Tutto avviene in un'unica operazione: se qualcosa non riesce, il registro resta com'era.
 */
abstract class Copia
{
    protected ?Archivio $a = null;

    protected array $analisi;

    protected array $scelte;

    protected string $fino;

    protected int $autore;

    protected AnnoScolastico $anno;

    /** @var array<int, Classe> */
    protected array $classi = [];

    /** @var array<int, int> */
    protected array $materie = [];

    /** @var array<int, Docente> */
    protected array $docenti = [];

    /** @var array<int, int> */
    protected array $alunni = [];

    /** @var array<int, list<array{0: int, 1: string, 2: ?string, 3?: ?int}>> classe, dal, al ed eventuale gruppo di ogni studente */
    protected array $percorsi = [];

    protected array $fatti = [];

    protected array $saltati = [];

    public function __construct(protected Credenziali $credenziali) {}

    abstract protected function archivio(string $percorso): Archivio;

    /** Copia ogni parte, dopo che l'anno è pronto e le registrazioni vecchie sono state tolte. */
    abstract protected function passi(): void;

    /** Il giorno della prima lezione scritta nell'altro registro. */
    abstract protected function primaLezione(): ?string;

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
                LogAttivita::scrivi('importazione', $i, ['da' => $i->nomeProvenienza(), 'anno' => $i->nome_anno, 'fino' => $i->fino->format('Y-m-d')] + $risultato['fatti'], $i->autore_id);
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
        $file = "$cartella/prima-di-{$i->provenienza}-{$i->id}-".now()->format('Ymd-His').'.sqlite';
        DB::statement('VACUUM INTO ?', [$file]);

        return $file;
    }

    private function trasferisci(ImportazioneLamp $i): array
    {
        [$this->a, $this->analisi, $this->scelte, $this->fino, $this->autore] = [$this->archivio($i->percorso()), $i->analisi, $i->scelte, $i->fino->format('Y-m-d'), (int) $i->autore_id];
        $this->fatti = $this->saltati = $this->classi = $this->materie = $this->docenti = $this->alunni = $this->percorsi = [];
        $this->azzera();
        $this->anno($i->nome_anno);
        $tolti = [];
        foreach (self::vecchi($this->anno, $this->fino) as $nome => $q) {
            $tolti[$nome] = $q->delete();
        }
        $this->passi();

        return ['fatti' => $this->fatti, 'tolti' => array_filter($tolti), 'saltati' => $this->saltati];
    }

    /** Ciò che una copia precedente può aver lasciato in memoria. */
    protected function azzera(): void {}

    protected function conta(string $cosa, int $n = 1): void
    {
        $this->fatti[$cosa] = ($this->fatti[$cosa] ?? 0) + $n;
    }

    protected function salta(string $perche, int $n = 1): void
    {
        if ($n) {
            $this->saltati[$perche] = ($this->saltati[$perche] ?? 0) + $n;
        }
    }

    protected function anno(string $nome): void
    {
        $d = $this->analisi;
        $this->anno = AnnoScolastico::with('periodi')->firstWhere('nome', $nome) ?? AnnoScolastico::create(['nome' => $nome, 'inizio' => $d['inizio'], 'fine' => max($d['fine'], $d['inizio']), 'corrente' => ! AnnoScolastico::where('corrente', true)->exists()]);
        if ($this->anno->periodi->isEmpty()) {
            $fini = $d['periodi'] === 3 ? [$d['fine_primo'], $d['fine_secondo'], $d['fine']] : [$d['fine_primo'], $d['fine']];
            $dal = $d['inizio'];
            foreach ($fini as $k => $fine) {
                $this->anno->periodi()->create(['nome' => $d['nomi_periodi'][$k] ?? ['Primo', 'Secondo', 'Terzo'][$k].($d['periodi'] === 3 ? ' trimestre' : ' quadrimestre'), 'inizio' => $dal, 'fine' => $fine, 'finale' => $k === count($fini) - 1]);
                $dal = Carbon::parse($fine)->addDay()->format('Y-m-d');
            }
            $this->anno->load('periodi');
        }
        // Lezioni cominciate prima della data segnata nel registro: l'anno parte da lì.
        $prima = $this->primaLezione();
        if ($prima && $prima >= $d['anno'].'-09-01' && $prima < $this->anno->inizio->format('Y-m-d')) {
            $this->anno->periodi->sortBy('inizio')->first()->update(['inizio' => $prima]);
            $this->anno->update(['inizio' => $prima]);
        }
    }

    protected function valida(?string $data): bool
    {
        return $data !== null && $data <= $this->fino && $data >= $this->analisi['anno'].'-08-01' && preg_match('/^\d{4}-\d\d-\d\d$/', $data);
    }

    /** Persona già presente secondo l'analisi o la scelta fatta, altrimenti null. */
    protected function nota(string $tipo, int $id): ?int
    {
        $p = $this->analisi[$tipo][$id] ?? null;
        $scelta = $p['uguale'] ?? $this->scelte[$tipo][$id] ?? null;

        return $p && $scelta && ($p['uguale'] || isset($p['possibili'][$scelta])) ? (int) $scelta : null;
    }

    /** Aggiunge solo ciò che nel registro manca. */
    protected function completa($persona, array $dati): void
    {
        if (! empty($dati['codice_fiscale']) && ImportaAnagrafica::ostacolo($persona, $dati['codice_fiscale'])) {
            unset($dati['codice_fiscale']);
            $this->salta('Codici fiscali non aggiunti a schede già presenti, da controllare a mano');
        }
        $persona->fill(array_filter($dati, fn ($v, $k) => $v !== null && blank($persona->$k), ARRAY_FILTER_USE_BOTH));
        if ($persona->isDirty()) {
            $persona->save();
        }
    }

    protected static function email(?string $e): ?string
    {
        return $e && filter_var($e, FILTER_VALIDATE_EMAIL) ? $e : null;
    }

    protected static function testo(?string $s, int $max): ?string
    {
        return $s === null ? null : Str::limit($s, $max, '');
    }

    protected function iscrivi(Alunno $alunno, array $percorso): void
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
            Iscrizione::create(['alunno_id' => $alunno->id, 'classe_id' => $classe, 'gruppo_id' => $tratti->last()[3] ?? null, 'dal' => $tratti->first()[1], 'al' => $al, 'motivo_uscita' => $al ? 'Cambio di classe o trasferimento' : null]);
        }
    }

    /** Inserisce a blocchi, saltando le righe che il registro ha già. */
    protected function scrivi(string $tabella, string $cosa, iterable $righe): void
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

    protected function classeIl(int $alunno, string $data): ?int
    {
        foreach ($this->percorsi[$alunno] ?? [] as [$classe, $dal, $al]) {
            if ($data <= ($al ?? '9999')) {
                return $classe;
            }
        }

        return null;
    }

    /** Codice fiscale scritto nell'altro registro, o null se manca o non è valido: non si inventa. */
    protected function codice(?string $cf): ?string
    {
        $cf = strtoupper((string) $cf);
        if ($cf !== '' && ! CodiceFiscale::valido($cf)) {
            $this->salta('Codici fiscali non validi, lasciati vuoti');
        }

        return CodiceFiscale::valido($cf) ? $cf : null;
    }

    /**
     * La classe del registro che corrisponde, o una nuova.
     *
     * @param  Collection<int, Classe>  $nostre  classi che l'anno aveva già
     * @param  array<int, true>  $prese  classi già abbinate
     * @param  array<string, mixed>  $nuova  valori per la classe da creare
     */
    protected function classeNostra(Collection $nostre, array &$prese, string $ordine, int $anno, string $sezione, ?string $sede, ?string $nome, ?string $distingue, array $nuova): Classe
    {
        $simili = $nostre->filter(fn ($x) => ! isset($prese[$x->id]) && $x->ordine === $ordine && $x->anno === $anno && mb_strtoupper($x->sezione) === $sezione);
        $nostra = $simili->first(fn ($x) => $x->sede === $sede && $x->indirizzo === $nome) ?? ($simili->count() === 1 && (! $sede || ! $simili->first()->sede || $simili->first()->sede === $sede) ? $simili->first() : null);
        if ($nostra) {
            $this->conta('Classi già presenti');
        } else {
            // La stessa sezione in indirizzi diversi qui prende anche la sigla dell'indirizzo.
            $libera = $sezione;
            for ($k = 0; Classe::where(['anno_scolastico_id' => $this->anno->id, 'ordine' => $ordine, 'anno' => $anno, 'sezione' => $libera, 'sede' => $sede])->exists(); $k++) {
                $libera = Str::limit($sezione, 1, '').Str::limit(Str::upper(Str::slug((string) $distingue, '')), 3, '').($k ?: '');
            }
            $nostra = Classe::create(['anno_scolastico_id' => $this->anno->id, 'anno' => $anno, 'sezione' => $libera, 'ordine' => $ordine, 'sede' => $sede, 'indirizzo' => $nome] + $nuova);
            $this->conta('Classi nuove');
        }
        $prese[$nostra->id] = true;

        return $nostra;
    }

    /**
     * Aggiunge un genitore o collega quello già presente. Lo stesso genitore di due fratelli ha due schede:
     * si uniscono per codice fiscale oppure se, oltre al nome, coincide un altro dato.
     *
     * @param  list<int>  $figli
     * @param  array<string, mixed>  $dati  anagrafica, oltre a cognome e nome
     * @param  array<string, Genitore>  $visti
     */
    protected function genitore(string $cognome, string $nome, array $dati, ?string $nascita, array $figli, string $parentela, array &$visti): void
    {
        $k = Analisi::chiave("$cognome $nome");
        $cf = $dati['codice_fiscale'] ?? null;
        $prove = array_filter([$nascita, $dati['email'] ?? null, $dati['telefono'] ?? null]);
        $nostro = $cf ? Genitore::firstWhere('codice_fiscale', $cf) : null;
        // Due codici fiscali diversi sono due persone, anche con lo stesso nome.
        $compatibile = fn (?Genitore $g) => $g && (! $cf || ! $g->codice_fiscale || $g->codice_fiscale === $cf) ? $g : null;
        $nostro ??= Genitore::whereHas('alunni', fn ($q) => $q->whereIn('alunni.id', $figli))->get()->first(fn ($g) => Analisi::chiave("{$g->cognome} {$g->nome}") === $k && $compatibile($g));
        foreach ($nostro ? [] : $prove as $p) {
            $nostro ??= $compatibile($visti["$k|$p"] ?? null);
        }
        if ($nostro) {
            $this->completa($nostro, $dati);
        } else {
            $nostro = Genitore::create(['cognome' => $cognome, 'nome' => $nome] + $dati);
            $this->conta('Genitori nuovi');
        }
        foreach ($prove as $p) {
            $visti["$k|$p"] = $nostro;
        }
        $nostro->alunni()->syncWithoutDetaching(array_fill_keys($figli, ['parentela' => $parentela]));
    }

    /**
     * Voti in ordine di data. Stessa prova, stessa colonna: chi ha già un voto in quel giorno ne apre un'altra.
     *
     * @param  iterable<array<string, mixed>>  $voti  righe della tabella dei voti, senza la colonna
     */
    protected function scriviVoti(iterable $voti): void
    {
        $periodi = $this->anno->periodi->map(fn ($p) => [$p->inizio->format('Y-m-d'), $p->fine->format('Y-m-d')])->all();
        $periodo = fn (string $data) => array_find_key($periodi, fn ($p) => $data >= $p[0] && $data <= $p[1]) ?? 'x';
        $griglia = $ultima = [];
        // I voti rimasti dopo la data scelta tengono la loro colonna.
        foreach (DB::table('voti')->whereIn('classe_id', array_map(fn ($c) => $c->id, $this->classi))->get(['classe_id', 'materia_id', 'tipo', 'data', 'colonna']) as $v) {
            $g = "{$v->classe_id}|{$v->materia_id}|{$v->tipo}|".$periodo($v->data);
            $ultima[$g] = max($ultima[$g] ?? 0, (int) $v->colonna);
        }
        $this->scrivi('voti', 'Voti', (function () use ($voti, $periodo, &$griglia, &$ultima) {
            foreach ($voti as $v) {
                [$alunno, $data] = [$v['alunno_id'], $v['data']];
                $g = "{$v['classe_id']}|{$v['materia_id']}|{$v['tipo']}|".$periodo($data);
                for ($k = 0; isset($griglia[$g][$data][$k]['chi'][$alunno]); $k++);
                $griglia[$g][$data][$k]['n'] ??= $ultima[$g] = min(255, ($ultima[$g] ?? 0) + 1);
                $griglia[$g][$data][$k]['chi'][$alunno] = true;
                yield $v + ['colonna' => $griglia[$g][$data][$k]['n']];
            }
        })());
    }

    /**
     * Ora di un ritardo o di un'uscita secondo la scansione della classe.
     *
     * @param  Collection<int, OraLezione>  $ore
     * @param  int  $perse  ore di lezione perse, se l'orario non c'è
     */
    protected static function oraDi(string $tipo, Collection $ore, ?string $alle, int $perse = 0): ?int
    {
        return match ($tipo) {
            'assenza' => null,
            'ritardo' => $alle ? ($ore->first(fn ($o) => $o->fine > $alle)?->numero ?? $ore->last()?->numero) : $perse + 1,
            // Senza orario si conta all'indietro dall'ultima ora.
            'uscita' => $alle ? ($ore->last(fn ($o) => $o->inizio < $alle)?->numero ?? 1) : max(1, (int) $ore->last()?->numero - $perse),
        };
    }

    /** "08:15:00" diventa "08:15"; mezzanotte significa che l'orario non c'è. */
    protected static function orario(?string $o): ?string
    {
        return $o && preg_match('/^\d\d:\d\d/', $o) && ! str_starts_with($o, '00:00') ? substr($o, 0, 5) : null;
    }
}
