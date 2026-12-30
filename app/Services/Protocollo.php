<?php

namespace App\Services;

use App\Jobs\ConfermaPosta;
use App\Jobs\ProtocollaDocumento;
use App\Models\Allegato;
use App\Models\Alunno;
use App\Models\Incarico;
use App\Models\LogAttivita;
use App\Models\Protocollo\Assegnazione;
use App\Models\Protocollo\Attesa;
use App\Models\Protocollo\Documento;
use App\Models\Protocollo\Fascicolo;
use App\Models\Protocollo\Pubblicazione;
use App\Models\Protocollo\Registrazione;
use App\Models\Protocollo\Regola;
use App\Models\Protocollo\Voce;
use App\Models\User;
use App\Support\GiorniLavorativi;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use InvalidArgumentException;
use LogicException;
use RuntimeException;
use Throwable;

/**
 * Protocollo informatico della scuola: l'unico punto che assegna i numeri.
 * I moduli del registro usano evento(); chi ha già il file pronto usa registra().
 */
class Protocollo
{
    public function __construct(private ArchivioProtocollo $archivio, private Fascicoli $fascicoli, private DocumentiProtocollo $tipi) {}

    /**
     * Registra un documento e gli assegna il numero successivo dell'anno.
     *
     * Se le opzioni indicano origine, tipo e versione, la stessa versione dello stesso documento non prende due numeri:
     * la seconda chiamata restituisce la registrazione già fatta.
     *
     * @param  string  $verso  entrata, uscita o interno
     * @param  list<array{nome: string, contenuto: string, mime?: string}|UploadedFile>  $documenti  il primo è il principale
     * @param array{
     *     tipo?: string, tipo_documento?: string, origine?: Model, fase?: string, versione?: string,
     *     corrispondenti?: list<array{nome: string, ruolo?: string, tipo?: string, recapito?: string, codice?: string, user_id?: int, alunno_id?: int}>,
     *     voce?: Voce|int|string, fascicoli?: iterable<Fascicolo|int>, riservata?: bool, riservata_fino?: string, conservazione?: int,
     *     mezzo?: string, mittente_protocollo?: string, mittente_data?: string, arrivata_il?: string, differimento?: string, collocazione?: string,
     *     rispondere_entro?: string, risposta_a?: Registrazione, collegate?: iterable<Registrazione>, persone?: list<int>, uffici?: list<string>, nota?: string,
     *     emergenza_id?: int, emergenza_numero?: int, emergenza_il?: string, busta?: array{gara: string, scade_il: string}, autore?: ?User
     * } $opzioni
     */
    public function registra(string $verso, string $oggetto, array $documenti = [], array $opzioni = []): Registrazione
    {
        $oggetto = trim(preg_replace('/\s+/u', ' ', $oggetto));
        if (! isset(config('protocollo.versi')[$verso]) || $oggetto === '') {
            throw new InvalidArgumentException('Servono il verso e l\'oggetto della registrazione.');
        }
        $soggetti = array_values($opzioni['corrispondenti'] ?? []);
        if ($verso !== 'interno' && ! $soggetti) {
            throw new InvalidArgumentException($verso === 'entrata' ? 'Manca il mittente.' : 'Manca il destinatario.');
        }
        $origine = $opzioni['origine'] ?? null;
        $chiave = $origine && isset($opzioni['tipo'], $opzioni['versione']) ? self::chiave($opzioni['tipo'], $origine, $opzioni['fase'] ?? '', $opzioni['versione']) : ($opzioni['chiave'] ?? null);
        if ($chiave && ($gia = Registrazione::firstWhere('chiave', $chiave))) {
            return $gia;
        }
        $file = [];
        try {
            foreach (array_values($documenti) as $i => $d) {
                $file[] = $this->congela($d) + ['principale' => $i === 0];
            }

            return $this->numera($verso, $oggetto, $file, $soggetti, $chiave, $opzioni);
        } catch (Throwable $e) {
            $this->archivio->scarta(array_column(array_filter($file, fn ($f) => empty($f['gia'])), 'percorso'));
            // Due richieste insieme per lo stesso documento: vale la prima.
            if ($e instanceof UniqueConstraintViolationException && $chiave && ($gia = Registrazione::firstWhere('chiave', $chiave))) {
                return $gia;
            }
            throw $e;
        }
    }

    /** Numero, registrazione e file nascono insieme o non nascono: così non restano buchi né doppioni. */
    private function numera(string $verso, string $oggetto, array $file, array $soggetti, ?string $chiave, array $o): Registrazione
    {
        $u = array_key_exists('autore', $o) ? $o['autore'] : auth()->user();
        $r = Cache::lock('numerazione-protocollo', 30)->block(20, fn () => DB::transaction(function () use ($verso, $oggetto, $file, $soggetti, $chiave, $o, $u) {
            $ora = now()->startOfSecond();
            $origine = $o['origine'] ?? null;
            $voce = Voce::trova($o['voce'] ?? null);
            $r = Registrazione::create([
                'anno' => $ora->year, 'numero' => $this->successivo('protocollo', $ora->year), 'registrata_il' => $ora, 'verso' => $verso, 'oggetto' => mb_substr($oggetto, 0, 1000),
                'tipo' => $o['tipo'] ?? null, 'tipo_documento' => $o['tipo_documento'] ?? null, 'voce_id' => $voce?->id, 'conservazione' => $o['conservazione'] ?? $voce?->conservazione,
                'riservata' => $o['riservata'] ?? false, 'origine_type' => $origine?->getMorphClass(), 'origine_id' => $origine?->getKey(), 'fase' => $o['fase'] ?? null, 'chiave' => $chiave,
                'autore_id' => $u?->id, 'operatore' => $u?->nominativo ?? 'Registro elettronico',
            ] + Arr::only($o, ['riservata_fino', 'mezzo', 'mittente_protocollo', 'mittente_data', 'arrivata_il', 'differimento', 'collocazione', 'rispondere_entro', 'emergenza_id', 'emergenza_numero', 'emergenza_il']));
            foreach ($soggetti as $s) {
                $r->soggetti()->create(['ruolo' => $s['ruolo'] ?? ($verso === 'uscita' ? 'destinatario' : 'mittente'), 'tipo' => $s['tipo'] ?? 'ente', 'nome' => mb_substr($s['nome'], 0, 200)] + Arr::only($s, ['recapito', 'codice', 'user_id', 'alunno_id']));
            }
            foreach ($file as $f) {
                $r->documenti()->create(Arr::except($f, 'gia') + ['autore_id' => $u?->id, 'inserito_il' => $ora]);
            }
            foreach ($o['fascicoli'] ?? [] as $f) {
                $this->fascicoli->inserisci($f instanceof Fascicolo ? $f : Fascicolo::findOrFail($f), $r, $u);
            }
            if ($busta = $o['busta'] ?? null) {
                $r->busta()->create($busta);
                $this->annota($r, 'busta di gara chiusa', null, $busta['gara'], $u);
            }
            if ($prima = $o['risposta_a'] ?? null) {
                $this->collega($r, $prima, 'risposta');
                if (! $prima->annullata_il && ! $prima->risposta_il) {
                    $prima->update(['risposta_il' => $ora]);
                }
            }
            foreach ($o['collegate'] ?? [] as $x) {
                $this->collega($r, $x);
            }

            return $r;
        }, 5)); // su MySQL due uffici insieme possono bloccarsi a vicenda: si riprova
        LogAttivita::scrivi('protocollo', $r, ['numero' => $r->numero_completo, 'verso' => $verso]);
        rescue(fn () => app(FirmeProtocollo::class)->automatica($r));
        if (! empty($o['persone']) || ! empty($o['uffici'])) {
            $this->assegna($r, $o['persone'] ?? [], $o['uffici'] ?? [], 'competenza', $o['nota'] ?? null, $u);
        }

        return $r;
    }

    /** Contatore del registro indicato: va chiamato dentro una transazione. */
    public function successivo(string $registro, int $anno): int
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('Il numero si assegna solo insieme al dato che lo riceve.');
        }
        // La scrittura viene prima della lettura: la riga resta bloccata fino alla fine della transazione.
        DB::table('protocollo_contatori')->insertOrIgnore(['registro' => $registro, 'anno' => $anno, 'ultimo' => 0]);
        DB::table('protocollo_contatori')->where(['registro' => $registro, 'anno' => $anno])->increment('ultimo');

        return (int) DB::table('protocollo_contatori')->where(['registro' => $registro, 'anno' => $anno])->value('ultimo');
    }

    /** @return array{nome: string, mime: string, dimensione: int, sha256: string, percorso: string} */
    public function congela(array|UploadedFile $d): array
    {
        if ($d instanceof UploadedFile) {
            $d = ['nome' => $d->getClientOriginalName(), 'contenuto' => $d->getContent(), 'mime' => $d->getMimeType()];
        }
        if (isset($d['percorso'], $d['sha256'])) {
            return Arr::only($d, ['nome', 'mime', 'dimensione', 'sha256', 'percorso']) + ['gia' => true];
        }
        if (($d['contenuto'] ?? '') === '') {
            throw new RuntimeException('Il documento "'.($d['nome'] ?? '').'" è vuoto o non si trova.');
        }

        return ['nome' => mb_substr($d['nome'], 0, 200), 'mime' => $d['mime'] ?? 'application/pdf', 'dimensione' => strlen($d['contenuto']), 'sha256' => hash('sha256', $d['contenuto']), 'percorso' => $this->archivio->scrivi($d['contenuto'])];
    }

    /** Copia di un allegato del registro, da passare a registra(). */
    public static function daAllegato(Allegato $a): array
    {
        return ['nome' => $a->nome, 'mime' => $a->mime ?: 'application/octet-stream', 'contenuto' => $a->cifrato ? app(ArchivioRiservato::class)->leggi($a) : (string) Storage::get($a->percorso)];
    }

    public static function chiave(string $tipo, Model $origine, string $fase, string $versione): string
    {
        return hash('sha256', implode('|', [$tipo, $origine->getMorphClass(), $origine->getKey(), $fase, $versione]));
    }

    /**
     * Un documento del registro è pronto: secondo la regola del suo tipo prende il numero, va alla segreteria o non succede nulla.
     * Non interrompe mai l'operazione che lo chiama: se qualcosa non va, il documento resta "da protocollare".
     *
     * @param  bool  $inCoda  per molti documenti insieme: il numero arriva dopo la risposta all'utente
     */
    public function evento(string $tipo, Model $origine, string $fase = '', bool $inCoda = false, ?string $modo = null): ?Registrazione
    {
        try {
            $modo ??= Regola::per($tipo)->modo;
            if ($modo === 'no' || ! modulo('protocollo')) {
                return null;
            }
            $a = $this->proponi($tipo, $origine, $fase);
            if ($modo !== 'automatico' || $a->stato !== 'attesa') {
                return $a->registrazione;
            }
            if ($inCoda) {
                $a->update(['stato' => 'in_coda']);
                rescue(fn () => ProtocollaDocumento::dispatch($a->id), fn () => $a->update(['stato' => 'attesa']));

                return $a->fresh()->registrazione;
            }

            return $this->tenta($a);
        } catch (Throwable $e) {
            report($e);

            return null;
        }
    }

    /** Numero assegnato al momento, anche se il documento era in coda: serve a chi lo sta scaricando. */
    public function subito(string $tipo, Model $origine, string $fase = ''): ?Registrazione
    {
        if (! modulo('protocollo')) {
            return null;
        }
        try {
            $a = $this->proponi($tipo, $origine, $fase);

            return $a->registrazione ?? (in_array($a->stato, ['attesa', 'in_coda'], true) ? $this->tenta($a, ['autore' => null]) : null);
        } catch (Throwable $e) {
            report($e);

            return null;
        }
    }

    /** Registrazione valida della versione attuale di un documento, se c'è: non cambia nulla e non dà errori. */
    public function trova(string $tipo, Model $origine, string $fase = ''): ?Registrazione
    {
        return rescue(fn () => Registrazione::firstWhere('chiave', self::chiave($tipo, $origine, $fase, $this->tipi->descrivi($tipo, $origine, $fase)['versione'])), null, false);
    }

    /** Mette un documento del registro tra quelli da protocollare; se ha già il numero restituisce la riga che lo contiene. */
    public function proponi(string $tipo, Model $origine, string $fase = ''): Attesa
    {
        $d = $this->tipi->descrivi($tipo, $origine, $fase);
        $chiave = self::chiave($tipo, $origine, $fase, $d['versione']);

        $a = Attesa::firstOrCreate(['chiave' => $chiave], [
            'stato' => 'attesa', 'tentativi' => 0, 'tipo' => $tipo, 'verso' => $d['verso'], 'oggetto' => $d['oggetto'], 'riservata' => $d['riservata'], 'origine_type' => $origine->getMorphClass(), 'origine_id' => $origine->getKey(), 'fase' => $fase, 'autore_id' => auth()->id(),
        ]);
        if (! $a->registrazione_id && ($r = Registrazione::firstWhere('chiave', $chiave))) {
            $a->update(['stato' => 'protocollata', 'registrazione_id' => $r->id]);
        }

        return $a;
    }

    /** Protocollo automatico: un errore resta scritto nella riga in attesa. */
    public function tenta(Attesa $a, array $scelte = []): ?Registrazione
    {
        try {
            return $this->protocolla($a, $scelte);
        } catch (Throwable $e) {
            report($e);
            $a->refresh()->update(['stato' => 'attesa', 'tentativi' => min(250, $a->tentativi + 1), 'errore' => Str::limit($e instanceof RuntimeException || $e instanceof InvalidArgumentException ? $e->getMessage() : 'Il protocollo automatico non è riuscito.', 480)]);

            return null;
        }
    }

    /**
     * Dà il numero a un documento in attesa, con i dati del registro o con quelli corretti dalla segreteria.
     *
     * @param  array  $scelte  stesse voci delle opzioni di registra(), più verso, oggetto e documenti da aggiungere
     */
    public function protocolla(Attesa $a, array $scelte = []): Registrazione
    {
        if ($a->registrazione_id) {
            return $a->registrazione;
        }
        if ($a->origine_type) {
            $origine = $a->origine ?? throw new RuntimeException('Il documento non esiste più nel registro.');
            $d = $this->tipi->prepara($a->tipo, $origine, (string) $a->fase);
            $opzioni = $d['opzioni'] + ['tipo' => $a->tipo, 'origine' => $origine, 'fase' => $a->fase, 'versione' => $d['versione'], 'mezzo' => 'registro'];
        } else {
            $d = ['verso' => $a->verso, 'oggetto' => $a->oggetto, 'documenti' => $a->dati['documenti'] ?? []];
            $opzioni = Arr::except($a->dati ?? [], ['documenti', 'testo', 'posta', 'risponde_a']) + ['chiave' => $a->chiave, 'risposta_a' => Registrazione::find($a->dati['risponde_a'] ?? null)];
        }
        $aggiunti = $scelte['documenti'] ?? [];
        $r = $this->registra($scelte['verso'] ?? $d['verso'], $scelte['oggetto'] ?? $d['oggetto'], [...$d['documenti'], ...$aggiunti], Arr::except($scelte, ['verso', 'oggetto', 'documenti']) + $opzioni);
        $posta = $a->dati['posta'] ?? null;
        $a->update(['stato' => 'protocollata', 'registrazione_id' => $r->id, 'errore' => null, 'dati' => null]);
        ConfermaPosta::manda($posta, 'protocollo', $r->numero_completo, $r->registrata_il->format('d/m/Y'));

        return $r;
    }

    /** Annulla una registrazione: numero e dati restano leggibili (art. 54, D.P.R. 445/2000). */
    public function annulla(Registrazione $r, string $motivo, string $provvedimento, ?User $u = null): void
    {
        $u ??= auth()->user();
        if ($r->annullata_il) {
            throw new LogicException('Il protocollo è già annullato.');
        }
        DB::transaction(function () use ($r, $motivo, $provvedimento, $u) {
            $r->update(['annullata_il' => now(), 'annullata_da' => $u?->id, 'annullamento_operatore' => $u?->nominativo ?? 'Registro elettronico', 'annullamento_motivo' => $motivo, 'annullamento_provvedimento' => $provvedimento, 'chiave' => null]);
            $this->annota($r, 'annullamento', null, $motivo, $u);
            $r->assegnazioni()->aperte()->update(['tolta_il' => now()]);
            Pubblicazione::where('registrazione_id', $r->id)->whereNull('annullata_il')->get()->each->update(['annullata_il' => now(), 'motivo' => mb_substr("Protocollo annullato: $motivo", 0, 300)]);
            // Il documento può essere protocollato di nuovo solo se qualcuno lo chiede.
            Attesa::where('registrazione_id', $r->id)->update(['stato' => 'annullata', 'registrazione_id' => null]);
        });
        LogAttivita::scrivi('annullamento', $r, ['numero' => $r->numero_completo]);
        app(FirmeProtocollo::class)->annullato($r);
        app(CircolariDaFirmare::class)->protocolloAnnullato($r, $motivo);
    }

    /** Cambia le sole informazioni modificabili, con il valore di prima e quello di dopo. */
    public function varia(Registrazione $r, array $dati, ?User $u = null): void
    {
        DB::transaction(function () use ($r, $dati, $u) {
            $nomi = ['voce_id' => 'classificazione', 'conservazione' => 'conservazione', 'riservata' => 'riservatezza', 'riservata_fino' => 'riservatezza fino al', 'rispondere_entro' => 'rispondere entro', 'collocazione' => 'collocazione della carta', 'risposta_il' => 'risposta'];
            $testo = fn ($k, $v) => match (true) {
                $v === null || $v === '' => null, $k === 'voce_id' => Voce::find($v)?->etichetta, $k === 'conservazione' => Voce::anni((int) $v), is_bool($v) => $v ? 'sì' : 'no', $v instanceof \DateTimeInterface => $v->format('d/m/Y'), default => (string) $v
            };
            $r->fill(Arr::only($dati, array_keys($nomi)));
            $prima = $r->replicate()->setRawAttributes($r->getRawOriginal());
            foreach (array_keys($r->getDirty()) as $k) {
                $this->annota($r, $nomi[$k], $testo($k, $prima->$k), $testo($k, $r->$k), $u);
            }
            $r->save();
        });
    }

    /** Aggiunge una riga alla storia: annotazioni e variazioni non si cancellano. */
    public function annota(Registrazione $r, string $cosa, ?string $prima, ?string $dopo, ?User $u = null): void
    {
        $u ??= auth()->user();
        $r->variazioni()->create(['user_id' => $u?->id, 'operatore' => $u?->nominativo ?? 'Registro elettronico', 'cosa' => $cosa, 'prima' => $prima, 'dopo' => $dopo, 'creata_il' => now()]);
    }

    /** Allega un file arrivato dopo, per esempio la busta di una gara: i documenti già presenti non cambiano. */
    public function aggiungi(Registrazione $r, array|UploadedFile $documento, string $nota, ?User $u = null): Documento
    {
        if ($r->annullata_il) {
            throw new LogicException('Il protocollo è annullato.');
        }
        $u ??= auth()->user();
        $f = $this->congela($documento);

        return DB::transaction(function () use ($r, $f, $nota, $u) {
            $d = $r->documenti()->create(Arr::except($f, 'gia') + ['principale' => ! $r->documenti()->exists(), 'nota' => $nota, 'autore_id' => $u?->id, 'inserito_il' => now()]);
            $this->annota($r, 'documento aggiunto', null, "{$d->nome} (SHA-256 {$d->sha256}). $nota", $u);

            return $d;
        });
    }

    /**
     * @param  list<int>  $persone  id degli utenti
     * @param  list<string>  $uffici
     */
    public function assegna(Registrazione $r, array $persone, array $uffici = [], string $per = 'competenza', ?string $nota = null, ?User $u = null): void
    {
        $u ??= auth()->user();
        $utenti = User::whereIn('id', $persone)->where('attivo', true)->get()->filter->personale();
        DB::transaction(function () use ($r, $utenti, $uffici, $per, $nota, $u) {
            foreach ([...$utenti->map(fn ($x) => ['user_id' => $x->id]), ...array_map(fn ($x) => ['ufficio' => $x], $uffici)] as $chi) {
                if (! $r->assegnazioni()->aperte()->where($chi)->exists()) {
                    $a = $r->assegnazioni()->create($chi + ['per' => $per, 'nota' => $nota, 'assegnata_da' => $u?->id]);
                    $this->annota($r, 'assegnazione', null, $a->chi.', '.mb_strtolower(Assegnazione::PER[$per]), $u);
                }
            }
        });
        $r->unsetRelation('assegnazioni');
        app(Notifiche::class)->invia($utenti->where('id', '!=', $u?->id), 'protocollo', 'Protocollo da vedere', "Protocollo {$r->numero_completo}", route('protocollo.show', $r));
    }

    /** Chi ha ricevuto il documento lo restituisce al protocollo: per esempio perché non è di sua competenza. */
    public function rifiuta(Assegnazione $a, string $motivo, User $u): void
    {
        DB::transaction(function () use ($a, $motivo, $u) {
            $a->update(['tolta_il' => now(), 'rifiutata_il' => now(), 'rifiuto_motivo' => $motivo]);
            $this->annota($a->registrazione, 'assegnazione rifiutata', $a->chi, $motivo, $u);
        });
        app(Notifiche::class)->invia($this->operatori()->where('id', '!=', $u->id), 'protocollo', 'Documento da riassegnare', "Protocollo {$a->registrazione->numero_completo}", route('protocollo.index'));
    }

    /** Passa il documento a un'altra persona o ufficio, senza ripassare dal protocollo. */
    public function riassegna(Assegnazione $a, ?int $persona, ?string $ufficio, string $motivo, User $u): void
    {
        DB::transaction(function () use ($a, $persona, $ufficio, $motivo, $u) {
            $a->update(['tolta_il' => now()]);
            $this->annota($a->registrazione, 'assegnazione passata ad altri', $a->chi, $motivo, $u);
            $this->assegna($a->registrazione, $persona ? [$persona] : [], $ufficio ? [$ufficio] : [], $a->per, mb_substr("Da {$u->nominativo}: $motivo", 0, 500), $u);
        });
    }

    /** Chi lavora al protocollo ogni giorno. */
    public function operatori(): Collection
    {
        return User::where('attivo', true)->where(fn ($q) => $q->where('ruolo', 'segreteria')->orWhereIn('id', Incarico::attivi()->where('tipo', 'protocollo')->select('user_id')))->get();
    }

    /** Giorni lavorativi di ritardo oltre quelli ammessi per registrare un documento arrivato. */
    public static function ritardo(?CarbonInterface $arrivo): int
    {
        return $arrivo ? max(0, GiorniLavorativi::passati($arrivo) - (int) impostazione('protocollo_giorni', '3')) : 0;
    }

    public function collega(Registrazione $r, Registrazione $con, string $tipo = 'collegata'): void
    {
        if ($r->id !== $con->id && ! DB::table('protocollo_collegamenti')->where(['registrazione_id' => $con->id, 'collegata_id' => $r->id])->exists()) {
            $r->collegate()->syncWithoutDetaching([$con->id => ['tipo' => $tipo, 'autore_id' => auth()->id()]]);
        }
    }

    /** Studente, genitore o persona della scuola come corrispondente. */
    public static function persona(User|Alunno $p, string $ruolo = 'mittente', ?Alunno $per = null): array
    {
        return ['ruolo' => $ruolo, 'tipo' => 'persona', 'nome' => $p->nominativo, 'user_id' => $p instanceof User ? $p->id : null, 'alunno_id' => $p instanceof Alunno ? $p->id : $per?->id];
    }
}
