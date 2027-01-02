<?php

namespace App\Services;

use App\Enums\Ruolo;
use App\Models\Avviso;
use App\Models\Delibera;
use App\Models\LogAttivita;
use App\Models\Protocollo\Documento;
use App\Models\Protocollo\Registrazione;
use App\Models\Protocollo\Regola;
use App\Models\Riunione;
use App\Models\User;
use FirmaTessera\Eventi\DocumentoFirmato;
use FirmaTessera\Eventi\FirmaRifiutata;
use FirmaTessera\Eventi\FirmaTolta;
use FirmaTessera\Modelli\Firma;
use FirmaTessera\Servizi\FirmeDigitali;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use RuntimeException;

/**
 * Collega il protocollo al pacchetto firma-tessera: prima il numero e il timbro, poi la firma.
 * L'originale protocollato non cambia: la copia con il timbro e le versioni firmate si conservano accanto.
 */
class FirmeProtocollo
{
    /** Chi firma da solo un tipo di documento, appena prende il numero. */
    public const REGOLE = ['dirigente' => 'Dirigente scolastico', 'riunione' => 'Presidente e segretario della riunione'];

    public function __construct(private FirmeDigitali $firme, private Segnatura $segnatura, private Notifiche $notifiche) {}

    public static function osserva(): void
    {
        Event::listen(fn (DocumentoFirmato $e) => app(self::class)->firmata($e->firma));
        Event::listen(fn (FirmaRifiutata $e) => app(self::class)->rifiutata($e->firma));
        Event::listen(fn (FirmaTolta $e) => app(CircolariDaFirmare::class)->senzaFirma($e->firma));
        foreach ([DocumentoFirmato::class, FirmaRifiutata::class, FirmaTolta::class] as $evento) {
            Event::listen($evento, fn ($e) => rescue(fn () => self::spegniAvvisi([$e->firma->firmatario_id])));
        }
    }

    /** Chi non ha più documenti da firmare non deve vedere ancora l'avviso, anche se ha firmato dal programma. @param iterable<int> $persone */
    private static function spegniAvvisi(iterable $persone): void
    {
        foreach (User::whereKey(collect($persone)->unique()->all())->get() as $u) {
            if (! Firma::where('firmatario_id', $u->id)->where('stato', 'da_firmare')->exists()) {
                Avviso::visti($u, [route('firma-tessera.elenco', absolute: false)]);
            }
        }
    }

    public static function registrazione(Firma $f): ?Registrazione
    {
        $d = $f->documento->modello;

        return $d instanceof Documento ? $d->registrazione : null;
    }

    /** @param iterable<int> $persone */
    public function chiedi(Documento $d, iterable $persone, ?string $nota = null, ?User $da = null): int
    {
        $r = $d->registrazione;
        if ($r->annullata_il) {
            throw new RuntimeException('Il protocollo è annullato.');
        }
        $utenti = User::whereKey(collect($persone)->all())->get();
        if ($utenti->isEmpty()) {
            return 0;
        }
        $nuove = Cache::lock("firma-documento-{$d->id}", 60)->block(20, function () use ($d, $r, $utenti, $nota, $da) {
            if ($copia = $d->copiaFirma()->first()) {
                return $this->firme->aggiungi($copia, $utenti, $nota, $da);
            }
            // In fondo resta il posto per i nomi, anche per chi si aggiunge dopo.
            $file = $this->segnatura->timbra($d, max(2, $utenti->count())) ?? $d->contenuto();

            return $this->firme->chiedi($file, "prot-{$r->progressivo}-{$r->anno}-{$d->nome}", $utenti, titolo: $r->oggetto,
                dettaglio: "Protocollo {$r->numero_completo} del {$r->registrata_il->format('d/m/Y')}", motivo: "Protocollo {$r->numero_completo}", nota: $nota, modello: $d, richiedente: $da)->firme;
        });
        if ($nuove->isNotEmpty()) {
            LogAttivita::scrivi('richiesta_firma', $r, ['numero' => $r->numero_completo, 'persone' => $nuove->pluck('firmatario_id')->all()]);
            $this->notifiche->invia($nuove->pluck('firmatario_id'), 'firma', 'Documento da firmare con firma digitale', "Protocollo {$r->numero_completo}", route('firma-tessera.elenco'));
        }

        return $nuove->count();
    }

    /** Chiamata per ogni nuovo protocollo: chiede le firme previste per quel tipo di documento. */
    public function automatica(Registrazione $r): void
    {
        $regola = modulo('firma') && $r->tipo && config("protocollo.tipi.{$r->tipo}") ? Regola::per($r->tipo)->firma : null;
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

    /** Un atto annullato non si firma più. */
    public function annullato(Registrazione $r): void
    {
        $firme = self::diProtocolli([$r->id])->where('stato', 'da_firmare')->get();
        Firma::whereKey($firme->modelKeys())->update(['stato' => 'tolta']);
        self::spegniAvvisi($firme->pluck('firmatario_id'));
    }

    /** Firme sui documenti di questi protocolli. @param iterable<int> $id */
    public static function diProtocolli(iterable $id)
    {
        return Firma::whereHas('documento', fn ($q) => $q->where('modello_type', (new Documento)->getMorphClass())
            ->whereIn('modello_id', Documento::whereIn('registrazione_id', collect($id)->all())->select('id')));
    }

    public function firmata(Firma $f): void
    {
        if (! $r = self::registrazione($f)) {
            return;
        }
        LogAttivita::scrivi('firma_digitale', $r, ['numero' => $r->numero_completo, 'formato' => $f->formato, 'modo' => $f->modo]);
        // La firma resta valida anche se ciò che ne dipende non riesce: si può ripetere dal registro.
        rescue(fn () => app(CircolariDaFirmare::class)->dopoFirma($f));
        $this->avvisa($f, $r, 'Documento firmato', ": ha firmato {$f->firmatario->nominativo}.");
    }

    public function rifiutata(Firma $f): void
    {
        if ($r = self::registrazione($f)) {
            app(CircolariDaFirmare::class)->senzaFirma($f);
            $this->avvisa($f, $r, 'Firma rifiutata');
        }
    }

    private function avvisa(Firma $f, Registrazione $r, string $titolo, string $testo = ''): void
    {
        if ($f->richiedente_id && $f->richiedente_id !== $f->firmatario_id) {
            $this->notifiche->invia([$f->richiedente_id], 'protocollo', $titolo, "Protocollo {$r->numero_completo}$testo", modulo('protocollo') ? route('protocollo.show', $r) : route('firma-tessera.elenco'));
        }
    }
}
