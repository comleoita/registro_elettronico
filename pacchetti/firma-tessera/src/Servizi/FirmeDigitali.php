<?php

namespace FirmaTessera\Servizi;

use FirmaTessera\Contratti\Archivio;
use FirmaTessera\Contratti\Firmatario;
use FirmaTessera\Eventi;
use FirmaTessera\Modelli\Documento;
use FirmaTessera\Modelli\Firma;
use FirmaTessera\Supporto\Der;
use FirmaTessera\Supporto\PdfAggiunte;
use FirmaTessera\Supporto\PdfFirma;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Cache\Lock;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

/**
 * Firma elettronica qualificata dei documenti dell'applicazione.
 * L'originale non cambia mai: ogni versione firmata si conserva accanto.
 */
class FirmeDigitali
{
    public function __construct(private Archivio $archivio, private VerificaFirma $verifica) {}

    /**
     * Prende in carico un file e chiede la firma a una o più persone.
     *
     * @param  string  $contenuto  il file, non il suo percorso
     * @param  string  $nome  con l'estensione, per esempio contratto.pdf
     * @param  Firmatario|iterable<Firmatario>  $persone
     * @param  ?string  $titolo  come si chiama il documento per chi firma
     * @param  ?string  $dettaglio  un riferimento breve, per esempio un numero di protocollo
     * @param  ?string  $motivo  scritto dentro la firma dei PDF
     */
    public function chiedi(string $contenuto, string $nome, Firmatario|iterable $persone, ?string $titolo = null, ?string $dettaglio = null, ?string $motivo = null, ?string $nota = null, ?Model $modello = null, ?Model $richiedente = null): Documento
    {
        if ($contenuto === '') {
            throw new InvalidArgumentException('Il documento da firmare è vuoto.');
        }
        $persone = self::persone($persone);
        if ($persone->isEmpty()) {
            throw new InvalidArgumentException('Manca chi deve firmare.');
        }
        $documento = new Documento([
            'nome' => mb_substr(basename(str_replace('\\', '/', $nome)), -200), 'titolo' => mb_substr($titolo ?? $nome, 0, 300),
            'dettaglio' => $dettaglio === null ? null : mb_substr($dettaglio, 0, 200), 'motivo' => $motivo === null ? null : mb_substr($motivo, 0, 200),
            'percorso' => $this->archivio->scrivi($contenuto), 'sha256' => hash('sha256', $contenuto),
        ]);
        $modello && $documento->modello()->associate($modello);
        $documento->save();
        $this->aggiungi($documento, $persone, $nota, $richiedente);

        return $documento;
    }

    /**
     * Chiede la firma ad altre persone; chi l'ha già in attesa o già fatta non la riceve due volte.
     *
     * @param  Firmatario|iterable<Firmatario>  $persone
     * @return Collection<int, Firma> le richieste nuove
     */
    public function aggiungi(Documento $documento, Firmatario|iterable $persone, ?string $nota = null, ?Model $richiedente = null): Collection
    {
        $nuove = self::blocco($documento)->block(20, function () use ($documento, $persone, $nota, $richiedente) {
            $gia = $documento->firme()->whereIn('stato', ['da_firmare', 'firmata'])->get()->map(fn ($f) => $f->firmatario_type.':'.$f->firmatario_id);

            return self::persone($persone)->reject(fn ($p) => $gia->contains($p->getMorphClass().':'.$p->getKey()))->map(function ($p) use ($documento, $nota, $richiedente) {
                $f = new Firma(['stato' => 'da_firmare', 'nota' => $nota === null ? null : mb_substr($nota, 0, 300)]);
                $f->documento()->associate($documento);
                $f->firmatario()->associate($p);
                $richiedente && $f->richiedente()->associate($richiedente);
                $f->save();

                return $f;
            })->values();
        });
        $nuove->each(fn ($f) => Eventi\FirmaRichiesta::dispatch($f));

        return $nuove;
    }

    /** @return Collection<int, Firmatario&Model> */
    private static function persone(Firmatario|iterable $persone): Collection
    {
        return collect($persone instanceof Firmatario ? [$persone] : $persone)
            ->each(fn ($p) => $p instanceof Firmatario && $p instanceof Model && $p->exists ?: throw new InvalidArgumentException('Chi firma deve essere un modello salvato che implementa Firmatario.'))
            ->unique(fn ($p) => $p->getMorphClass().':'.$p->getKey())->values();
    }

    private static function blocco(Documento $d): Lock
    {
        return Cache::lock("firma-tessera-documento-{$d->id}", 180);
    }

    /**
     * @param  string  $nome  della persona, dal certificato della tessera
     * @return array{formato: string, file: string} ciò che il programma del computer deve firmare
     */
    public function prepara(Firma $f, string $nome, int $quando): array
    {
        $file = $f->documento->contenuto();
        if (str_starts_with($file, '%PDF')) {
            try {
                return ['formato' => 'pades', 'file' => PdfFirma::prepara($file, $nome, (string) $f->documento->motivo, $quando, config('firma-tessera.scritta.testo'), (float) config('firma-tessera.scritta.margine'))];
            } catch (Throwable) {
                // PDF che non si può completare senza riscriverlo: si firma in formato .p7m.
            }
        }

        return ['formato' => 'cades', 'file' => $file];
    }

    /** La firma fatta dal programma torna nel documento, che poi si controlla come qualsiasi altro. */
    public function completa(Firma $f, string $cms, int $quando): void
    {
        try {
            $nome = VerificaFirma::nome(Der::pem($this->certificato($cms)));
            $p = $this->prepara($f, $nome, $quando);
            $file = $p['formato'] === 'pades' ? PdfFirma::inserisci($p['file'], $cms) : $this->avvolgi($cms, $p['file']);
        } catch (RuntimeException $e) {
            throw $e;
        } catch (Throwable) {
            // Dati che non hanno nemmeno la forma di una firma.
            throw new RuntimeException('La firma ricevuta non si legge.');
        }
        $this->accetta($f, $file, 'tessera', $nome);
    }

    /** Certificato che il programma ha messo nella firma, in DER. */
    private function certificato(string $cms): string
    {
        $parti = Der::leggi(Der::leggi($cms)->figli()[1]->valore)->figli();

        return ($parti[3] ?? null)?->tipo === 0xA0 ? $parti[3]->figli()[0]->tutto : throw new RuntimeException('Nella firma manca il certificato.');
    }

    /** Da firma staccata a file .p7m che contiene il documento. */
    private function avvolgi(string $cms, string $file): string
    {
        [$tipo, $corpo] = Der::leggi($cms)->figli();
        $parti = Der::leggi($corpo->valore)->figli();
        $contenuto = Der::crea(0x30, $parti[2]->figli()[0]->tutto, Der::crea(0xA0, Der::crea(4, $file)));

        return Der::crea(0x30, $tipo->tutto, Der::crea(0xA0, Der::crea(0x30, $parti[0]->tutto, $parti[1]->tutto, $contenuto, ...array_map(fn ($p) => $p->tutto, array_slice($parti, 3)))));
    }

    /**
     * Controlla tutto e conserva la versione firmata.
     *
     * @param  string  $file  PDF firmato o .p7m
     * @param  string  $modo  tessera, dal programma; file, caricato a mano
     * @param  ?string  $nomeScritto  nome messo sul documento, che deve essere quello del certificato
     */
    public function accetta(Firma $f, string $file, string $modo = 'file', ?string $nomeScritto = null): void
    {
        self::blocco($f->documento)->block(30, function () use ($f, $file, $modo, $nomeScritto) {
            $f->refresh();
            $this->ancora($f);
            $prima = $f->documento->contenuto();
            $nome = $f->documento->nomeAttuale();
            if (str_starts_with($file, '%PDF')) {
                if (! str_starts_with($file, $prima)) {
                    throw new RuntimeException('Non è il documento da firmare, oppure il programma di firma lo ha riscritto. Scaricalo di nuovo da qui e firmalo senza altre modifiche.');
                }
                $firme = $this->verifica->pdf($file);
                try {
                    PdfAggiunte::controlla($prima, $file);
                } catch (Throwable) {
                    throw new RuntimeException('Nel PDF c\'è qualcosa in più della firma, quindi non si può confermare che si legga lo stesso documento. Firmalo di nuovo scegliendo il formato .p7m (CAdES).');
                }
                $formato = 'pades';
            } else {
                $firme = [];
                for ($dentro = $file, $giri = 0; $dentro !== $prima && $giri < 5; $giri++) {
                    try {
                        $x = $this->verifica->p7m($dentro);
                    } catch (RuntimeException $e) {
                        throw $giri ? new RuntimeException('Il file firmato contiene un altro documento: scaricalo di nuovo da qui e firma quello.') : $e;
                    }
                    [$dentro, $firme] = [$x['contenuto'], [...$firme, ...$x['firme']]];
                }
                if ($dentro !== $prima) {
                    throw new RuntimeException('Il file firmato contiene un altro documento: scaricalo di nuovo da qui e firma quello.');
                }
                $formato = 'cades';
                $nome .= '.p7m';
            }
            $c = $this->mia($f, $firme);
            if ($nomeScritto !== null && $c['nome'] !== $nomeScritto) {
                throw new RuntimeException('Il nome scritto sul documento non è quello del certificato.');
            }
            DB::connection($f->getConnectionName())->transaction(function () use ($f, $file, $formato, $modo, $nome, $c) {
                // I controlli possono durare molti secondi: nel frattempo la richiesta può essere stata tolta.
                $f->setAttribute('stato', $f->newQuery()->whereKey($f->getKey())->lockForUpdate()->value('stato'))->syncOriginalAttribute('stato');
                $this->ancora($f);
                $f->update([
                    'stato' => 'firmata', 'ordine' => (int) $f->documento->firme()->max('ordine') + 1, 'formato' => $formato, 'modo' => $modo, 'nome' => mb_substr($nome, -200),
                    'percorso' => $this->archivio->scrivi($file), 'sha256' => hash('sha256', $file), 'dimensione' => strlen($file), 'certificato' => $c, 'firmata_il' => now(),
                ]);
            });
        });
        Eventi\DocumentoFirmato::dispatch($f);
    }

    /** Fra le firme del file ci deve essere quella della persona attesa: conta solo il codice fiscale. */
    private function mia(Firma $f, array $firme): array
    {
        $fiscale = strtoupper(trim((string) $f->firmatario?->codiceFiscaleFirma()));
        if ($fiscale === '') {
            throw new RuntimeException('Nel tuo account manca il codice fiscale: serve per riconoscere la tua firma.');
        }
        $c = collect($firme)->first(fn ($x) => $x['fiscale'] === $fiscale) ?? throw new RuntimeException('La firma è di un\'altra persona: il codice fiscale del certificato non è il tuo.');

        return match (true) {
            ! $c['firma'] => throw new RuntimeException('Hai usato il certificato per l\'accesso: scegli quello di firma.'),
            ! $c['qualificata'] => throw new RuntimeException("Il certificato di {$c['certificatore']} non è fra quelli qualificati nell'elenco ufficiale."),
            $c['al'] < now()->timestamp || $c['dal'] > now()->timestamp => throw new RuntimeException('Il certificato di firma è scaduto.'),
            $c['revoca'] === 'revocato' => throw new RuntimeException('Il certificato di firma è stato revocato o sospeso.'),
            $c['revoca'] !== 'valido' && config('firma-tessera.certificatori.revoca_obbligatoria') => throw new RuntimeException('Il servizio di revoca del certificatore non risponde: riprova fra qualche minuto.'),
            default => $c,
        };
    }

    private function ancora(Firma $f): void
    {
        $f->stato === 'da_firmare' || throw new RuntimeException('Questo documento non è più da firmare.');
    }

    /** Chi doveva firmare non vuole farlo. */
    public function rifiuta(Firma $f, string $motivo): void
    {
        $this->chiudi($f, ['stato' => 'rifiutata', 'nota' => mb_substr($motivo, 0, 300)]);
        Eventi\FirmaRifiutata::dispatch($f);
    }

    /** Chi ha chiesto la firma ci ripensa. */
    public function togli(Firma $f): void
    {
        $this->chiudi($f, ['stato' => 'tolta']);
        Eventi\FirmaTolta::dispatch($f);
    }

    private function chiudi(Firma $f, array $dati): void
    {
        self::blocco($f->documento)->block(20, function () use ($f, $dati) {
            $f->refresh();
            $this->ancora($f);
            $f->update($dati);
        });
    }

    // --- Programma sul computer: un codice breve apre solo i documenti scelti

    /**
     * Indirizzo che apre il programma con i documenti scelti, uno o molti.
     *
     * @param  iterable<Firma>  $firme
     */
    public function collegamento(Firmatario&Model $persona, iterable $firme): string
    {
        $id = collect($firme)->filter(fn (Firma $f) => $f->stato === 'da_firmare' && $f->firmatario_type === $persona->getMorphClass() && (string) $f->firmatario_id === (string) $persona->getKey())->pluck('id')->values()->all();
        if (! $id) {
            throw new RuntimeException('Questi documenti non sono più da firmare.');
        }
        $codice = Str::random(48);
        $scade = now()->addMinutes((int) config('firma-tessera.programma.minuti'));
        // Il segno dell'ultima uscita deve durare almeno quanto i codici nati dopo.
        ($uscita = Cache::get(self::uscita($persona))) && Cache::put(self::uscita($persona), $uscita, $scade->copy()->addMinute());
        Cache::put(self::chiave($codice), ['accesso' => self::accesso($persona), 'tipo' => $persona->getMorphClass(), 'persona' => $persona->getKey(), 'firme' => $id, 'quando' => now()->timestamp], $scade);

        return config('firma-tessera.programma.schema').':?'.http_build_query(['u' => route('firma-tessera.programma'), 'c' => $codice]);
    }

    /** @return array{persona: Firmatario&Model, firme: list<int>, quando: int}|null */
    public function sessione(?string $codice): ?array
    {
        $s = $codice ? Cache::get(self::chiave($codice)) : null;
        if (! $s) {
            return null;
        }
        $p = (Relation::getMorphedModel($s['tipo']) ?? $s['tipo'])::find($s['persona']);

        return $p instanceof Firmatario && $p->puoFirmare() && hash_equals(self::accesso($p), $s['accesso'] ?? '') ? ['persona' => $p, 'firme' => $s['firme'], 'quando' => $s['quando']] : null;
    }

    /** I codici già dati a questa persona non valgono più: succede da sé quando esce dal sito. */
    public function chiudiCollegamenti(Firmatario&Model $persona): void
    {
        Cache::put(self::uscita($persona), Str::random(16), now()->addMinutes((int) config('firma-tessera.programma.minuti') + 1));
    }

    private static function uscita(Model $p): string
    {
        return 'firma-tessera:uscita:'.$p->getMorphClass().':'.$p->getKey();
    }

    /** Cambia quando la persona esce o cambia la password. */
    private static function accesso(Model $p): string
    {
        return hash('sha256', ($p instanceof Authenticatable ? $p->getAuthPassword() : '').'|'.Cache::get(self::uscita($p)));
    }

    private static function chiave(string $codice): string
    {
        return 'firma-tessera:'.hash('sha256', $codice);
    }
}
