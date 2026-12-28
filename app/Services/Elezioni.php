<?php

namespace App\Services;

use App\Enums\Ruolo;
use App\Models\Avviso;
use App\Models\Classe;
use App\Models\Docente;
use App\Models\Elezioni\Candidato;
use App\Models\Elezioni\Collegio;
use App\Models\Elezioni\Elettore;
use App\Models\Elezioni\Elezione;
use App\Models\Elezioni\Nomina;
use App\Models\Impostazione;
use App\Models\Incarico;
use App\Models\Iscrizione;
use App\Models\LogAttivita;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;
use LogicException;

/**
 * Elezioni degli organi collegiali, dall'indizione alle nomine.
 *
 * Segretezza: l'elenco dice solo se un elettore ha votato, senza data; la scheda finisce in un'altra tabella, chiusa con la chiave
 * dell'elezione, con un identificativo casuale e senza data. Niente viene scritto nel registro delle attività quando si vota.
 */
class Elezioni
{
    /** Ruoli degli utenti di ogni componente. */
    private const RUOLI = ['docenti' => [Ruolo::Docente, Ruolo::Vicedirigente], 'ata' => [Ruolo::Segreteria, Ruolo::Ata], 'genitori' => [Ruolo::Genitore], 'studenti' => [Ruolo::Studente]];

    /** Tutte le schede chiuse hanno la stessa lunghezza: quella bianca non si distingue. */
    private const LUNGHEZZA = 256;

    public function __construct(private SpoglioElezioni $spoglio, private StampeElezioni $stampe) {}

    public static function attiva(string $tipo): bool
    {
        return ! isset(config('elezioni.da_attivare')[$tipo]) || impostazione("elezioni_$tipo", '0') === '1';
    }

    public static function attivaTipo(string $tipo, bool $si): void
    {
        Impostazione::scrivi("elezioni_$tipo", $si ? '1' : '0');
    }

    /** "secondo" se la scuola ha classi di secondo grado, altrimenti "primo". */
    public static function grado(): string
    {
        return Classe::correnti()->where('ordine', 'secondo_grado')->exists() ? 'secondo' : 'primo';
    }

    private static function iscritti()
    {
        $g = today()->format('Y-m-d');

        return Iscrizione::whereIn('classe_id', Classe::correnti()->reorder()->select('id'))->where('dal', '<=', $g)->where(fn ($q) => $q->whereNull('al')->orWhere('al', '>=', $g));
    }

    /** Posti proposti dalle norme per ogni componente (non per i consigli di classe, che dipendono dalla classe). @return array<string, int> */
    public static function postiPrevisti(string $tipo): array
    {
        $grado = self::grado();

        return match ($tipo) {
            'istituto' => array_map(fn ($n) => $n[self::iscritti()->count() > 500 ? 1 : 0], config("elezioni.istituto.$grado")),
            'consulta' => ['studenti' => 2],
            'garanzia' => config("elezioni.garanzia.$grado"),
            default => [],
        };
    }

    /**
     * @param  array{tipo: string, titolo: string, apre: Carbon|string, chiude: Carbon|string, liste_dal?: mixed, liste_fino?: mixed, suppletiva?: bool, regolamento?: ?string}  $dati
     * @param  array<string, int>  $posti  componente => posti; per i consigli di classe bastano le componenti
     * @param  list<int>|null  $classi  solo per i consigli di classe
     */
    public function crea(array $dati, array $posti, ?array $classi, ?User $autore): Elezione
    {
        return DB::transaction(function () use ($dati, $posti, $classi, $autore) {
            $e = Elezione::create($dati + ['anno_scolastico_id' => anno_corrente()->id, 'autore_id' => $autore?->id]);
            $this->collegi($e, $posti, $classi);
            // La commissione dura due anni: si ripropone quella dell'ultima elezione.
            $ultima = Elezione::where('id', '!=', $e->id)->where('created_at', '>=', now()->subYears(2))->whereHas('commissione')->latest('id')->first();
            foreach ($ultima?->commissione->where('attivo', true) ?? [] as $u) {
                $e->commissione()->attach($u->id, ['ruolo' => $u->pivot->ruolo]);
            }

            return $e;
        });
    }

    /** Collegi di una bozza, creati da capo. */
    public function collegi(Elezione $e, array $posti, ?array $classi): void
    {
        $e->collegi()->delete();
        $modo = config("elezioni.tipi.{$e->tipo}.modo");
        if ($e->tipo !== 'classe') {
            foreach (array_filter($posti) as $componente => $n) {
                $e->collegi()->create(['componente' => $componente, 'modo' => $modo, 'seggi' => $n, 'preferenze' => Collegio::preferenzePreviste($n, $modo)]);
            }

            return;
        }
        foreach (Classe::correnti()->whereIn('id', $classi ?? [])->get() as $c) {
            foreach (array_intersect_key(config("elezioni.classe.{$c->ordine}", ['genitori' => 1]), $posti) as $componente => $n) {
                // Nelle suppletive si eleggono solo i posti rimasti liberi.
                $n -= $e->suppletiva ? Incarico::attivi()->where('classe_id', $c->id)->where('tipo', $componente === 'studenti' ? 'rappresentante_studenti' : 'rappresentante_genitori')->count() : 0;
                if ($n < 1) {
                    continue;
                }
                $e->collegi()->create(['componente' => $componente, 'classe_id' => $c->id, 'modo' => $modo, 'seggi' => $n, 'preferenze' => Collegio::preferenzePreviste($n, $modo)]);
            }
        }
    }

    // --- Elenco degli elettori

    /**
     * Elettori di ogni collegio secondo le anagrafiche: ciascuno una volta sola per collegio, anche con più figli.
     *
     * @return array<int, array<string, array{user_id: ?int, nome: string, nota: ?string}>>
     */
    public function calcola(Elezione $e): array
    {
        $e->load('collegi');
        $elenchi = [];
        $iscrizioni = $e->collegi->whereIn('componente', ['genitori', 'studenti'])->isEmpty() ? collect()
            : self::iscritti()->with(['alunno.genitori', 'classe'])->when($e->tipo === 'classe', fn ($q) => $q->whereIn('classe_id', $e->collegi->pluck('classe_id')))->get();
        $perClasse = $iscrizioni->groupBy('classe_id');
        foreach ($e->collegi as $c) {
            $sue = $c->classe_id ? $perClasse->get($c->classe_id, collect()) : $iscrizioni;
            $elenchi[$c->id] = match ($c->componente) {
                'studenti' => $sue->where('classe.ordine', 'secondo_grado')->mapWithKeys(fn ($i) => ["a:{$i->alunno_id}" => ['user_id' => $i->alunno->user_id, 'nome' => $i->alunno->nominativo, 'nota' => $c->classe_id ? null : $i->classe->nome]])->all(),
                'genitori' => $this->genitori($sue, (bool) $c->classe_id),
                'docenti' => $this->docenti(),
                'ata' => User::where('attivo', true)->whereIn('ruolo', self::RUOLI['ata'])->get()->mapWithKeys(fn ($u) => ["u:{$u->id}" => ['user_id' => $u->id, 'nome' => $u->nominativo, 'nota' => null]])->all(),
            };
        }

        return $elenchi;
    }

    /** Entrambi i genitori votano, ciascuno una volta anche con più figli. */
    private function genitori(Collection $iscrizioni, bool $diClasse): array
    {
        $elenco = [];
        foreach ($iscrizioni as $i) {
            foreach ($i->alunno->genitori as $g) {
                $chiave = "g:{$g->id}";
                $figlio = $i->alunno->nominativo.($diClasse ? '' : " ({$i->classe->nome})");
                $elenco[$chiave] ??= ['user_id' => $g->user_id, 'nome' => $g->nominativo, 'nota' => null];
                $elenco[$chiave]['user_id'] ??= $g->user_id;
                $elenco[$chiave]['nota'] = mb_strimwidth($elenco[$chiave]['nota'] === null ? "genitore di $figlio" : $elenco[$chiave]['nota'].", $figlio", 0, 150, '…');
            }
        }

        return $elenco;
    }

    /** Docenti in servizio, esclusi i supplenti temporanei (art. 10 O.M. 215/1991). Il titolare sostituito resta elettore. */
    private function docenti(): array
    {
        return Docente::with(['contratti' => fn ($q) => $q->valideIl(today())])->where('attivo', true)->get()
            ->filter(fn ($d) => ! $d->tempo_determinato || $d->contratti->contains(fn ($c) => $c->tipo !== 'breve'))
            ->mapWithKeys(fn ($d) => ["d:{$d->id}" => ['user_id' => $d->user_id, 'nome' => $d->nominativo, 'nota' => null]])->all();
    }

    /** Allinea l'elenco alle anagrafiche. Chi è stato aggiunto o tolto a mano resta com'è. */
    public function aggiornaElettori(Elezione $e): void
    {
        DB::transaction(function () use ($e) {
            $presenti = Elettore::whereIn('collegio_id', $e->collegi()->reorder()->select('id'))->get()->groupBy('collegio_id');
            foreach ($this->calcola($e) as $collegio => $elenco) {
                $ora = $presenti->get($collegio, collect())->keyBy('chiave');
                foreach ($ora as $chiave => $x) {
                    if (isset($elenco[$chiave])) {
                        $x->update($elenco[$chiave]);
                    } elseif (! $x->aggiunto) {
                        $x->delete();
                    }
                }
                // In ordine alfabetico, non in quello delle anagrafiche.
                $nuovi = collect($elenco)->diffKeys($ora)->sortBy('nome')->map(fn ($x, $chiave) => $x + ['collegio_id' => $collegio, 'chiave' => $chiave, 'ha_votato' => false]);
                foreach ($nuovi->values()->chunk(150) as $righe) {
                    Elettore::insert($righe->values()->all());
                }
            }
        });
    }

    // --- Passaggi

    public function indici(Elezione $e, User $u): void
    {
        if ($e->stato !== 'bozza') {
            return;
        }
        if ($e->apre <= now()) {
            throw new LogicException('Il voto deve iniziare dopo adesso: cambia le date.');
        }
        DB::transaction(function () use ($e) {
            $coppia = sodium_crypto_box_keypair();
            $e->update(['stato' => 'indetta', 'indetta_il' => now(), 'chiave_pubblica' => base64_encode(sodium_crypto_box_publickey($coppia)), 'chiave_segreta' => base64_encode($coppia)]);
            $this->aggiornaElettori($e);
        });
        if ($e->conListe()) {
            app(Notifiche::class)->invia($this->utenti($e), 'elezione', "{$e->titolo}: aperte le candidature", 'Si vota '.$e->periodo.'.', route('elezioni.show', $e));
        } else {
            $this->manifesto($e);
        }
    }

    /** Elettori che con il voto solo online resterebbero esclusi. */
    public function senzaCredenziali(Elezione $e): int
    {
        return $e->stato === 'bozza'
            ? collect($this->calcola($e))->flatten(1)->whereNull('user_id')->count()
            : Elettore::ammessi()->whereIn('collegio_id', $e->collegi()->reorder()->select('id'))->whereNull('user_id')->count();
    }

    private function utenti(Elezione $e): Collection
    {
        return Elettore::ammessi()->whereIn('collegio_id', $e->collegi()->reorder()->select('id'))->whereNotNull('user_id')->distinct()->pluck('user_id');
    }

    /** Il manifesto è pronto: si espone e prende il numero di protocollo. */
    public function manifesto(Elezione $e): void
    {
        if (! $e->manifesto_il) {
            $e->update(['manifesto_il' => now()]);
            app(Protocollo::class)->evento('manifesto_elezione', $e);
        }
    }

    /** All'ora stabilita: elenco definitivo, schede pronte e un solo avviso agli elettori. Chi arriva per primo lo fa per tutti. */
    public function apri(Elezione $e): void
    {
        if ($e->aperta_il || $e->stato !== 'indetta' || now() < $e->apre) {
            return;
        }
        $mia = DB::transaction(function () use ($e) {
            if (! Elezione::whereKey($e->id)->whereNull('aperta_il')->toBase()->update(['aperta_il' => now()])) {
                return false;
            }
            $this->aggiornaElettori($e);
            foreach ($e->collegi()->with('elezione')->get() as $c) {
                $senza = $c->senzaVotoSecondoElettori();
                if ($senza) {
                    $c->liste()->delete();
                    $c->update(['esito' => [$senza => true]]);
                }
                if ($c->modo === 'tutti' || $senza) {
                    $c->candidati()->delete();
                    foreach ($c->elettori()->ammessi()->pluck('id')->values()->map(fn ($id, $i) => ['collegio_id' => $c->id, 'elettore_id' => $id, 'ordine' => min(255, $i), 'stato' => 'ammessa'])->chunk(150) as $righe) {
                        Candidato::insert($righe->values()->all());
                    }
                }
            }

            return true;
        });
        $e->refresh();
        if ($mia) {
            $this->manifesto($e);
        }
        if ($mia && now() < $e->chiude) {
            $si = $e->collegi()->get()->filter(fn ($c) => $this->siVota($c));
            app(Notifiche::class)->invia(Elettore::ammessi()->whereIn('collegio_id', $si->pluck('id'))->whereNotNull('user_id')->distinct()->pluck('user_id'), 'elezione', "Si vota: {$e->titolo}", ($e->online() ? 'Puoi votare ' : 'Si vota a scuola, al seggio, ').$e->periodo.'.', route('elezioni.index'));
        }
    }

    /** Apre le elezioni arrivate all'ora di inizio; lo chiamano le pagine e il lavoro automatico di ogni minuto. */
    public function apriPronte(): int
    {
        $pronte = Elezione::where('stato', 'indetta')->whereNull('aperta_il')->where('apre', '<=', now())->get();
        $pronte->each(fn ($e) => $this->apri($e));

        return $pronte->count();
    }

    /** Ci sono candidati tra cui scegliere e il posto non spetta già a tutti. */
    public function siVota(Collegio $c): bool
    {
        return ! isset($c->esito['diritto']) && ! isset($c->esito['a_sorte']) && Candidato::where('collegio_id', $c->id)->where('stato', 'ammessa')->exists();
    }

    /** Votazioni aperte in cui l'utente non ha ancora votato. @return Collection<int, Elettore> */
    public function daVotare(User $u): Collection
    {
        if (! modulo('elezioni')) {
            return collect();
        }
        $this->apriPronte();

        return $this->votiMancanti($u);
    }

    private function votiMancanti(User $u): Collection
    {
        return Elettore::di($u)->where('ha_votato', false)->whereHas('collegio.elezione', fn ($q) => $q->where('stato', 'indetta')->whereNotNull('aperta_il')->where('apre', '<=', now())->where('chiude', '>', now()))
            ->with(['collegio.elezione', 'collegio.classe'])->get()->filter(fn ($x) => $this->siVota($x->collegio))->values();
    }

    // --- Voto

    /**
     * Controlla la scheda. @param  array{lista?: mixed, preferenze?: mixed, bianca?: mixed}  $scelta
     *
     * @return array{l: ?int, p: list<int>}
     */
    public function leggi(Collegio $c, array $scelta): array
    {
        $lista = (int) ($scelta['lista'] ?? 0) ?: null;
        $preferenze = array_values(array_unique(array_map('intval', array_filter((array) ($scelta['preferenze'] ?? []), 'is_scalar'))));
        if (! empty($scelta['bianca'])) {
            if ($lista || $preferenze) {
                throw new InvalidArgumentException('Hai scelto sia la scheda bianca sia un voto: lascia una sola scelta.');
            }

            return ['l' => null, 'p' => []];
        }
        if (! $lista && ! $preferenze) {
            throw new InvalidArgumentException('Scegli per chi votare, oppure "Scheda bianca".');
        }
        if (count($preferenze) > $c->preferenze) {
            throw new InvalidArgumentException($c->preferenze === 1 ? 'Puoi scegliere una sola persona.' : "Puoi scegliere al massimo {$c->preferenze} persone.");
        }
        $scelti = Candidato::where('collegio_id', $c->id)->where('stato', 'ammessa')->whereIn('id', $preferenze)->get();
        if ($scelti->count() !== count($preferenze)) {
            throw new InvalidArgumentException('La scheda contiene un nome non valido: riprova.');
        }
        if ($c->modo !== 'liste') {
            return $lista ? throw new InvalidArgumentException('La scheda non è valida: riprova.') : ['l' => null, 'p' => $preferenze];
        }
        // La preferenza senza la lista vale anche per la lista del candidato (art. 43, c. 6).
        $lista ??= $scelti->first()->lista_id;
        if ($scelti->contains(fn ($x) => $x->lista_id !== $lista) || ! $c->liste()->where('stato', 'ammessa')->whereKey($lista)->exists()) {
            throw new InvalidArgumentException('Le preferenze devono essere per candidati della lista scelta.');
        }

        return ['l' => $lista, 'p' => $preferenze];
    }

    /** Mette la scheda nell'urna. Restituisce falso se l'elettore ha già votato; il database garantisce un voto solo anche con richieste contemporanee. */
    public function vota(Elettore $x, array $scelta): bool
    {
        $c = $x->collegio;
        $voto = $this->leggi($c, $scelta);
        sort($voto['p']);

        $fatto = DB::transaction(function () use ($x, $c, $voto) {
            // Prima la scrittura: la riga dell'elettore resta bloccata e solo una richiesta può cambiarla.
            if (! Elettore::whereKey($x->id)->where('ha_votato', false)->whereNull('escluso')->toBase()->update(['ha_votato' => true, 'codice' => null, 'codice_scade' => null])) {
                return false;
            }
            $e = Elezione::whereKey($c->elezione_id)->sharedLock()->firstOrFail();
            if ($e->fase() !== 'voto' || ! $e->aperta_il || ! $this->siVota($c)) {
                throw new LogicException('Il voto non è aperto.');
            }
            $testo = sodium_pad(json_encode(['c' => $c->id] + $voto), self::LUNGHEZZA);
            DB::table('elezioni_schede')->insert(['id' => bin2hex(random_bytes(16)), 'collegio_id' => $c->id, 'busta' => base64_encode(sodium_crypto_box_seal($testo, base64_decode($e->chiave_pubblica)))]);

            return true;
        });
        // Anche chi vota a scuola non ha più nulla da fare: l'avviso si spegne, senza ricordare quando.
        if ($fatto && $x->user_id && ($u = User::find($x->user_id)) && $this->votiMancanti($u)->isEmpty()) {
            rescue(fn () => Avviso::visti($u, [route('elezioni.index', absolute: false)]));
        }

        return $fatto;
    }

    /**
     * Codice per votare a scuola senza credenziali: si vede una volta sola, nel database resta solo l'impronta.
     *
     * @param  array{documento_tipo: string, documento_altro: ?string, documento_numero: string}|null  $documento
     */
    public function codice(Elettore $x, ?array $documento = null): string
    {
        if (! $x->collegio->elezione->conSeggio()) {
            throw new LogicException('In questa elezione si vota solo online: non c\'è il seggio.');
        }
        if ($x->escluso) {
            throw new LogicException('Questa persona non può votare.');
        }
        if (! $this->siVota($x->collegio)) {
            throw new LogicException("{$x->collegio->nome}: non si vota, perché non ci sono candidati tra cui scegliere.");
        }
        if ($x->collegio->elezione->chiede_documento && ! $documento) {
            throw new LogicException('Per questa elezione serve il documento di identità.');
        }
        $aVoce = $x->collegio->elezione->opzioniSeggio()['codice'] === 'voce';
        $scade = $aVoce ? now()->addMinutes(config('elezioni.minuti_codice_a_voce')) : null;
        do {
            $codice = $aVoce ? $this->codiceAVoce() : $this->codiceCasuale();
            try {
                $fatto = Elettore::whereKey($x->id)->where('ha_votato', false)->toBase()->update(['codice' => self::impronta($codice), 'codice_scade' => $scade]);
            } catch (UniqueConstraintViolationException) {
                $fatto = null; // lo stesso codice è già di un altro elettore: se ne prova un altro
            }
        } while ($fatto === null);
        if (! $fatto) {
            throw new LogicException('Questo elettore ha già votato.');
        }
        if ($documento) {
            $x->update($documento);
        }
        LogAttivita::scrivi('codice per votare', $x->collegio->elezione, ['elettore' => $x->nome, 'elenco' => $x->collegio->nome]);

        return $codice;
    }

    private function codiceAVoce(): string
    {
        $province = config('elezioni.province');

        return $province[random_int(0, count($province) - 1)].'-'.random_int(1000, 9999);
    }

    private function codiceCasuale(): string
    {
        $alfabeto = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        $codice = implode('', array_map(fn () => $alfabeto[random_int(0, 31)], range(1, 10)));

        return substr($codice, 0, 5).'-'.substr($codice, 5);
    }

    public static function impronta(string $codice): string
    {
        return hash_hmac('sha256', preg_replace('/[^A-Z0-9]/', '', mb_strtoupper($codice)), config('app.key'));
    }

    // --- Scrutinio

    public function scrutina(Elezione $e, ?User $u): void
    {
        $this->apri($e);
        if ($e->fase() !== 'da_scrutinare') {
            throw new LogicException('Lo scrutinio si fa a votazioni chiuse, una volta sola.');
        }
        DB::transaction(function () use ($e, $u) {
            if (! Elezione::whereKey($e->id)->where('stato', 'indetta')->toBase()->update(['stato' => 'scrutinata', 'scrutinata_il' => now(), 'scrutinata_da' => $u?->id])) {
                throw new LogicException('Lo scrutinio è già stato fatto.');
            }
            $e->refresh();
            $coppia = base64_decode($e->chiave_segreta);
            foreach ($e->collegi()->with(['liste', 'candidati'])->get() as $c) {
                $this->conta($c, $coppia);
            }
            $e->update(['verbale' => $this->stampe->verbale($e)]);
        });
        LogAttivita::scrivi('scrutinio', $e, ['titolo' => $e->titolo]);
    }

    private function conta(Collegio $c, string $coppia): void
    {
        $candidati = $c->candidati->where('stato', 'ammessa')->keyBy('id');
        $liste = $c->liste->where('stato', 'ammessa')->keyBy('id');
        $voti = $candidati->map(fn () => 0)->all();
        $cifre = $liste->map(fn () => 0)->all();
        $bianche = $nulle = $schede = 0;
        foreach ($c->schede()->pluck('busta') as $busta) {
            $schede++;
            $aperta = sodium_crypto_box_seal_open((string) base64_decode($busta), $coppia);
            $v = $aperta === false ? null : json_decode(sodium_unpad($aperta, self::LUNGHEZZA), true);
            $valida = is_array($v) && $v['c'] === $c->id && ! array_diff($v['p'], $candidati->keys()->all()) && ($v['l'] === null || isset($cifre[$v['l']]));
            if (! $valida) {
                $nulle++;
            } elseif ($v['l'] === null && ! $v['p']) {
                $bianche++;
            } else {
                if ($v['l'] !== null) {
                    $cifre[$v['l']]++;
                }
                foreach ($v['p'] as $id) {
                    $voti[$id]++;
                }
            }
        }
        $votanti = $c->elettori()->where('ha_votato', true)->count();
        $esito = $c->esito ?? [];
        $ordine = $eletti = [];
        if (isset($esito['diritto']) || isset($esito['a_sorte'])) {
            $ordine = isset($esito['diritto']) ? $candidati->keys()->all() : $this->spoglio->sorteggia($candidati->keys()->all());
            $eletti = array_slice($ordine, 0, $c->seggi);
            if (isset($esito['a_sorte'])) {
                $esito['sorteggi'] = [['ordine' => $ordine, 'voti' => null, 'decisivo' => true]];
            }
        } elseif ($c->modo === 'liste') {
            $posti = $this->spoglio->dhondt($liste->map(fn ($l) => ['cifra' => $cifre[$l->id], 'candidati' => $candidati->where('lista_id', $l->id)->count()])->all(), $c->seggi);
            $esito['passi'] = $posti['passi'];
            foreach ($liste as $l) {
                $sua = $this->spoglio->inLista(array_intersect_key($voti, $candidati->where('lista_id', $l->id)->all()));
                array_push($ordine, ...$sua);
                array_push($eletti, ...array_slice($sua, 0, $posti['posti'][$l->id]));
                $l->posti = $posti['posti'][$l->id];
            }
        } else {
            $g = $this->spoglio->graduatoria($voti, $c->seggi);
            [$ordine, $esito['sorteggi']] = [$g['ordine'], $g['sorteggi']];
            $eletti = array_slice($ordine, 0, $c->seggi);
        }
        // Con pochissimi votanti i numeri rivelerebbero le scelte: si conservano solo l'esito e l'ordine.
        if ($votanti > 0 && $votanti < config('elezioni.minimo_votanti')) {
            $esito = ['nascosti' => true] + $esito;
            $esito['passi'] = [];
            $esito['sorteggi'] = array_map(fn ($s) => ['voti' => null] + $s, $esito['sorteggi'] ?? []);
        }
        $nascosti = isset($esito['nascosti']);
        foreach ($liste as $l) {
            $l->newQuery()->whereKey($l->id)->toBase()->update(['voti' => $nascosti ? null : $cifre[$l->id], 'posti' => $l->posti]);
        }
        $posizione = array_flip($ordine);
        foreach ($candidati as $x) {
            $x->update(['voti' => $nascosti || isset($esito['diritto']) || isset($esito['a_sorte']) ? null : $voti[$x->id], 'posizione' => isset($posizione[$x->id]) ? $posizione[$x->id] + 1 : null, 'eletto' => in_array($x->id, $eletti, true)]);
        }
        $c->update(['aventi' => $c->elettori()->ammessi()->count(), 'votanti' => $votanti, 'schede' => $schede, 'bianche' => $nascosti ? null : $bianche, 'nulle' => $nascosti ? null : $nulle, 'esito' => $esito ?: null]);
    }

    public function osservazioni(Elezione $e, ?string $testo): void
    {
        $e->update(['osservazioni' => $testo]);
        $e->update(['verbale' => $this->stampe->verbale($e)]);
    }

    // --- Proclamazione, rinunce e surroghe

    /** Gli eletti ricevono la nomina, entrano tra i rappresentanti e i documenti prendono il numero di protocollo. */
    public function proclama(Elezione $e, User $u): void
    {
        $nomine = DB::transaction(function () use ($e, $u) {
            $collegi = $e->collegi()->with(['candidati', 'classe'])->get();
            if ($collegi->contains(fn ($c) => ! $c->coincide())) {
                throw new LogicException('Il numero delle schede non coincide con quello dei votanti: non si può proclamare.');
            }
            if (! Elezione::whereKey($e->id)->where('stato', 'scrutinata')->toBase()->update(['stato' => 'proclamata', 'proclamata_il' => now()])) {
                throw new LogicException('Gli eletti si proclamano una volta sola, dopo lo scrutinio.');
            }
            $e->refresh();
            $nomine = collect();
            foreach ($collegi as $c) {
                $c->setRelation('elezione', $e);
                $eletti = $c->candidati->where('eletto', true)->sortBy('posizione');
                if ($eletti->isNotEmpty() && ! $e->suppletiva) {
                    $this->cessano($c);
                }
                foreach ($eletti as $x) {
                    $nomine->push($this->nomina($x->setRelation('collegio', $c), $u));
                }
            }

            return $nomine;
        });
        LogAttivita::scrivi('proclamazione', $e, ['titolo' => $e->titolo, 'eletti' => $nomine->count()]);
        $p = app(Protocollo::class);
        $molte = $nomine->count() > 6; // i PDF di tutta la scuola si preparano in coda
        $p->evento('verbale_elezione', $e, '', $molte);
        $p->evento('eletti_elezione', $e, '', $molte);
        $nomine->each(fn ($n) => $this->annuncia($n, $molte));
        app(Notifiche::class)->invia($this->utenti($e)->diff($nomine->pluck('user_id')), 'elezione', "Eletti: {$e->titolo}", 'I risultati sono pubblicati.', route('elezioni.show', $e));
    }

    private function annuncia(Nomina $n, bool $inCoda = false): void
    {
        app(Protocollo::class)->evento('nomina_elezione', $n, '', $inCoda);
        if ($n->user_id) {
            app(Notifiche::class)->invia([$n->user_id], 'elezione', 'La tua nomina', "{$n->carica}. Il decreto si scarica dalla pagina Elezioni.", route('elezioni.index'));
        }
    }

    /** Tipi di incarico che spettano a chi è eletto nel collegio. @return list<string> */
    private static function incarichi(Collegio $c): array
    {
        return match ($c->elezione->tipo) {
            'classe' => [$c->componente === 'studenti' ? 'rappresentante_studenti' : 'rappresentante_genitori'],
            'istituto' => $c->componente === 'studenti' ? ['consiglio_istituto', 'rappresentante_istituto'] : ['consiglio_istituto'],
            'consulta' => ['consulta'],
            'garanzia' => ['organo_garanzia'],
        };
    }

    /** Chi era in carica per la stessa componente resta fino ai nuovi eletti (art. 50 O.M. 215/1991). */
    private function cessano(Collegio $c): void
    {
        $ieri = today()->subDay();
        Incarico::attivi()->whereIn('tipo', self::incarichi($c))->where('classe_id', $c->classe_id)->whereHas('user', fn ($q) => $q->whereIn('ruolo', self::RUOLI[$c->componente]))->get()->each->update(['al' => $ieri]);
        Nomina::where('stato', 'in_carica')->whereHas('collegio', fn ($q) => $q->where('componente', $c->componente)->where('classe_id', $c->classe_id)->where('id', '!=', $c->id)->whereHas('elezione', fn ($e) => $e->where('tipo', $c->elezione->tipo)))
            ->get()->each->update(['stato' => 'cessata', 'al' => $ieri]);
    }

    private function nomina(Candidato $x, ?User $u, ?Nomina $alPostoDi = null): Nomina
    {
        $c = $x->collegio;
        $n = new Nomina(['collegio_id' => $c->id, 'candidato_id' => $x->id, 'user_id' => $x->elettore->user_id, 'nome' => $x->nome, 'dal' => today(), 'al_posto_di_id' => $alPostoDi?->id]);
        $n->setRelation('collegio', $c)->setRelation('alPostoDi', $alPostoDi);
        $n->decreto = $this->stampe->decreto($n);
        $n->save();
        foreach ($n->user_id ? self::incarichi($c) : [] as $tipo) {
            Incarico::create(['anno_scolastico_id' => $c->elezione->anno_scolastico_id, 'tipo' => $tipo, 'user_id' => $n->user_id, 'classe_id' => $c->classe_id, 'dal' => $n->dal, 'nomina_id' => $n->id, 'note' => 'Elezioni del '.$c->elezione->apre->format('d/m/Y'), 'autore_id' => $u?->id]);
        }

        return $n;
    }

    /** L'eletto lascia: subentra il primo dei non eletti della stessa lista. Restituisce la nuova nomina, o null se la lista è finita. */
    public function sostituisci(Nomina $n, string $stato, ?string $motivo, User $u): ?Nomina
    {
        $nuova = DB::transaction(function () use ($n, $stato, $motivo, $u) {
            if (! Nomina::whereKey($n->id)->where('stato', 'in_carica')->toBase()->update(['stato' => $stato])) {
                throw new LogicException('Questa nomina non è più in corso.');
            }
            $n->refresh()->update(['al' => today(), 'motivo' => $motivo]);
            $n->load(['collegio.elezione', 'collegio.classe', 'candidato']);
            if ($n->user_id) {
                Incarico::attivi()->whereIn('tipo', self::incarichi($n->collegio))->where('classe_id', $n->collegio->classe_id)->where('user_id', $n->user_id)->get()->each->update(['al' => today()->subDay()]);
            }
            $x = $this->primoNonEletto($n);

            return $x ? $this->nomina($x->setRelation('collegio', $n->collegio), $u, $n) : null;
        });
        if ($nuova) {
            $this->annuncia($nuova);
        }

        return $nuova;
    }

    private function primoNonEletto(Nomina $n): ?Candidato
    {
        $c = $n->collegio;
        // Chi nel frattempo ha lasciato la scuola o la classe non può più subentrare.
        $validi = $this->calcola($c->elezione)[$c->id];

        return $c->candidati()->where('stato', 'ammessa')->where('eletto', false)->whereNotNull('posizione')->when($c->modo === 'liste', fn ($q) => $q->where('lista_id', $n->candidato->lista_id))
            ->whereNotIn('id', Nomina::where('collegio_id', $c->id)->select('candidato_id'))->reorder('posizione')->get()
            ->first(fn ($x) => ! $x->elettore->escluso && ($x->elettore->aggiunto || isset($validi[$x->elettore->chiave])));
    }

    /** Terminati i ricorsi le schede non servono più: si eliminano insieme alla chiave che le apre. */
    public function eliminaSchede(Elezione $e): void
    {
        if ($e->stato !== 'proclamata' || now() <= $e->ricorsiFinoAl()) {
            throw new LogicException('Le schede si eliminano dopo il termine per i ricorsi.');
        }
        $this->distruggi($e);
        LogAttivita::scrivi('eliminazione delle schede', $e, ['titolo' => $e->titolo]);
    }

    private function distruggi(Elezione $e): void
    {
        DB::transaction(function () use ($e) {
            DB::table('elezioni_schede')->whereIn('collegio_id', $e->collegi()->reorder()->select('id'))->delete();
            Elettore::whereIn('collegio_id', $e->collegi()->reorder()->select('id'))->toBase()->update(['documento_tipo' => null, 'documento_altro' => null, 'documento_numero' => null]);
            $e->update(['chiave_segreta' => null, 'schede_eliminate_il' => now()]);
        });
    }

    public function annulla(Elezione $e, string $motivo): void
    {
        if (in_array($e->stato, ['proclamata', 'annullata'], true)) {
            throw new LogicException('Questa elezione non si può più annullare.');
        }
        $avvisa = $e->stato === 'indetta' ? $this->utenti($e) : collect();
        DB::transaction(function () use ($e, $motivo) {
            $e->update(['stato' => 'annullata', 'motivo_annullamento' => $motivo]);
            $this->distruggi($e);
        });
        app(Notifiche::class)->invia($avvisa, 'elezione', "Annullata: {$e->titolo}", $motivo, route('elezioni.index'));
    }

    /** Elettore aggiunto a mano: per esempio un collaboratore scolastico senza utenza. */
    public function aggiungiElettore(Collegio $c, string $nome, ?string $nota, ?string $fiscale = null): Elettore
    {
        $x = $c->elettori()->create(['chiave' => 'x:'.Str::lower(Str::random(20)), 'nome' => $nome, 'nota' => $nota, 'aggiunto' => true, 'codice_fiscale' => $fiscale]);
        LogAttivita::scrivi('elettore aggiunto', $c->elezione, ['elettore' => $nome, 'elenco' => $c->nome]);

        return $x;
    }
}
