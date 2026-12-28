<?php

namespace App\Services\Firma;

use App\Enums\Ruolo;
use App\Models\Delibera;
use App\Models\LogAttivita;
use App\Models\Protocollo\Documento;
use App\Models\Protocollo\Firma;
use App\Models\Protocollo\Registrazione;
use App\Models\Protocollo\Regola;
use App\Models\Riunione;
use App\Models\User;
use App\Services\ArchivioProtocollo;
use App\Services\CircolariDaFirmare;
use App\Services\Notifiche;
use App\Services\Segnatura;
use App\Support\Der;
use App\Support\PdfFirma;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Firma elettronica qualificata dei documenti protocollati: prima il numero e il timbro, poi la firma.
 * L'originale protocollato non cambia: la versione firmata si conserva accanto.
 */
class FirmeDigitali
{
    /** Chi firma da solo un tipo di documento, appena prende il numero. */
    public const REGOLE = ['dirigente' => 'Dirigente scolastico', 'riunione' => 'Presidente e segretario della riunione'];

    public function __construct(private ArchivioProtocollo $archivio, private Segnatura $segnatura, private VerificaFirma $verifica, private Notifiche $notifiche) {}

    /** @param iterable<int> $persone */
    public function chiedi(Documento $d, iterable $persone, ?string $nota = null, ?User $da = null): int
    {
        if ($d->registrazione->annullata_il) {
            throw new RuntimeException('Il protocollo è annullato.');
        }
        $nuove = Cache::lock("firma-documento-{$d->id}", 60)->block(20, function () use ($d, $persone, $nota, $da) {
            $gia = Firma::where('documento_id', $d->id)->get();
            $mancano = collect($persone)->map(fn ($id) => (int) $id)->unique()->diff($gia->whereIn('stato', ['da_firmare', 'firmata'])->pluck('user_id'));
            if ($mancano->isEmpty()) {
                return collect();
            }
            if ($prima = $gia->first()) {
                $base = $prima->only(['base_percorso', 'base_sha256']);
            } else {
                // In fondo resta il posto per i nomi, anche per chi si aggiunge dopo.
                $file = $this->segnatura->timbra($d, max(2, $mancano->count())) ?? $d->contenuto();
                $base = ['base_percorso' => $this->archivio->scrivi($file), 'base_sha256' => hash('sha256', $file)];
            }

            return $mancano->map(fn ($id) => Firma::create($base + ['documento_id' => $d->id, 'user_id' => $id, 'nota' => $nota, 'richiesta_da' => $da?->id]));
        });
        if ($nuove->isNotEmpty()) {
            LogAttivita::scrivi('richiesta_firma', $d->registrazione, ['numero' => $d->registrazione->numero_completo, 'persone' => $nuove->pluck('user_id')->all()]);
            $this->notifiche->invia($nuove->pluck('user_id'), 'firma', 'Documento da firmare con firma digitale', "Protocollo {$d->registrazione->numero_completo}", route('firme.index'));
        }

        return $nuove->count();
    }

    /** Chiamata per ogni nuovo protocollo: chiede le firme previste per quel tipo di documento. */
    public function automatica(Registrazione $r): void
    {
        $regola = $r->tipo && config("protocollo.tipi.{$r->tipo}") ? Regola::per($r->tipo)->firma : null;
        $d = $regola ? $r->documenti()->first() : null;
        $chi = $d ? $this->firmatari($regola, $r) : collect();
        $chi->isNotEmpty() && $this->chiedi($d, $chi);
    }

    private function firmatari(string $regola, Registrazione $r): Collection
    {
        if ($regola === 'riunione') {
            $riunione = $r->origine instanceof Delibera ? $r->origine->riunione : $r->origine;
            if ($riunione instanceof Riunione) {
                return $riunione->partecipanti()->reorder()->whereIn('ruolo', ['presidente', 'segretario'])->whereNotNull('user_id')->pluck('user_id');
            }
        }

        return User::where('ruolo', Ruolo::Dirigente)->where('attivo', true)->orderBy('id')->limit(1)->pluck('id');
    }

    /** File su cui si mette la prossima firma, con quelle già fatte. */
    public function attuale(Firma $f): string
    {
        return Firma::ultima($f->documento)?->contenuto() ?? $f->base();
    }

    public function nome(Firma $f): string
    {
        $r = $f->documento->registrazione;

        return Firma::ultima($f->documento)?->nome ?? "prot-{$r->progressivo}-{$r->anno}-".$f->documento->nome;
    }

    /**
     * @param  string  $nome  della persona, dal certificato della tessera
     * @return array{formato: string, file: string} ciò che il programma del computer deve firmare
     */
    public function prepara(Firma $f, string $nome, int $quando): array
    {
        $file = $this->attuale($f);
        if (str_starts_with($file, '%PDF')) {
            try {
                return ['formato' => 'pades', 'file' => PdfFirma::prepara($file, $nome, 'Protocollo '.$f->documento->registrazione->numero_completo, $quando)];
            } catch (RuntimeException) {
                // PDF con una struttura che non si può completare senza riscriverlo: si firma in formato .p7m.
            }
        }

        return ['formato' => 'cades', 'file' => $file];
    }

    /** La firma fatta dal programma torna nel documento, che poi si controlla come qualsiasi altro. */
    public function completa(Firma $f, string $cms, int $quando): void
    {
        $nome = VerificaFirma::nome(Der::pem($this->certificato($cms)));
        $p = $this->prepara($f, $nome, $quando);
        $file = $p['formato'] === 'pades' ? PdfFirma::inserisci($p['file'], $cms) : $this->avvolgi($cms, $p['file']);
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

    /** Controlla tutto e conserva la versione firmata. */
    public function accetta(Firma $f, string $file, string $modo, ?string $nomeScritto = null): void
    {
        Cache::lock("firma-documento-{$f->documento_id}", 90)->block(30, function () use ($f, $file, $modo, $nomeScritto) {
            $f->refresh();
            if ($f->stato !== 'da_firmare' || $f->documento->registrazione->annullata_il) {
                throw new RuntimeException('Questo documento non è più da firmare.');
            }
            $prima = $this->attuale($f);
            $nome = $this->nome($f);
            if (str_starts_with($file, '%PDF')) {
                if (! str_starts_with($file, $prima)) {
                    throw new RuntimeException('Non è il documento da firmare, oppure il programma di firma lo ha riscritto. Scaricalo di nuovo da qui e firmalo senza altre modifiche.');
                }
                $firme = $this->verifica->pdf($file);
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
            $percorso = $this->archivio->scrivi($file);
            $f->update(['stato' => 'firmata', 'formato' => $formato, 'modo' => $modo, 'nome' => mb_substr($nome, -200), 'percorso' => $percorso, 'sha256' => hash('sha256', $file), 'dimensione' => strlen($file), 'certificato' => $c, 'firmata_il' => now()]);
            LogAttivita::scrivi('firma_digitale', $f->documento->registrazione, ['numero' => $f->documento->registrazione->numero_completo, 'formato' => $formato, 'modo' => $modo]);
        });
        // La firma resta valida anche se ciò che ne dipende non riesce: si può ripetere dal registro.
        rescue(fn () => app(CircolariDaFirmare::class)->dopoFirma($f));
        if ($f->richiesta_da && $f->richiesta_da !== $f->user_id) {
            $this->notifiche->invia([$f->richiesta_da], 'protocollo', 'Documento firmato', "Protocollo {$f->documento->registrazione->numero_completo}: ha firmato {$f->user->nominativo}.", route('protocollo.show', $f->documento->registrazione));
        }
    }

    /** Fra le firme del file ci deve essere quella di chi è entrato nel registro: conta solo il codice fiscale. */
    private function mia(Firma $f, array $firme): array
    {
        $fiscale = strtoupper((string) $f->user->fiscale());
        if ($fiscale === '') {
            throw new RuntimeException('Nella tua scheda manca il codice fiscale: chiedi alla segreteria di aggiungerlo.');
        }
        $c = collect($firme)->first(fn ($x) => $x['fiscale'] === $fiscale) ?? throw new RuntimeException('La firma è di un\'altra persona: il codice fiscale del certificato non è il tuo.');

        return match (true) {
            ! $c['firma'] => throw new RuntimeException('Hai usato il certificato per l\'accesso: scegli quello di firma.'),
            ! $c['qualificata'] => throw new RuntimeException("Il certificato di {$c['certificatore']} non è fra quelli qualificati nell'elenco ufficiale."),
            $c['al'] < now()->timestamp || $c['dal'] > now()->timestamp => throw new RuntimeException('Il certificato di firma è scaduto.'),
            $c['revoca'] === 'revocato' => throw new RuntimeException('Il certificato di firma è stato revocato o sospeso.'),
            default => $c,
        };
    }

    public function chiudi(Firma $f, string $stato, ?string $motivo = null): void
    {
        abort_unless($f->stato === 'da_firmare', 409, 'Questo documento non è più da firmare.');
        $f->update(['stato' => $stato] + ($motivo ? ['nota' => Str::limit($motivo, 290)] : []));
        app(CircolariDaFirmare::class)->senzaFirma($f);
        if ($stato === 'rifiutata' && $f->richiesta_da) {
            $this->notifiche->invia([$f->richiesta_da], 'protocollo', 'Firma rifiutata', "Protocollo {$f->documento->registrazione->numero_completo}", route('protocollo.show', $f->documento->registrazione));
        }
    }

    // --- Programma sul computer: un codice breve apre solo i documenti scelti

    /** @param Collection<int, Firma> $firme */
    public function apri(User $u, Collection $firme): string
    {
        $codice = Str::random(48);
        Cache::put(self::chiave($codice), ['utente' => $u->id, 'firme' => $firme->pluck('id')->all(), 'quando' => now()->timestamp], now()->addMinutes(20));

        return $codice;
    }

    /** @return array{utente: User, firme: list<int>, quando: int} */
    public function sessione(?string $codice): array
    {
        $s = $codice ? Cache::get(self::chiave($codice)) : null;
        $u = $s ? User::where('attivo', true)->find($s['utente']) : null;
        abort_unless($u, 401, 'Il collegamento è scaduto: riparti dal registro.');

        return ['utente' => $u] + $s;
    }

    private static function chiave(string $codice): string
    {
        return 'firma-pc:'.hash('sha256', $codice);
    }
}
