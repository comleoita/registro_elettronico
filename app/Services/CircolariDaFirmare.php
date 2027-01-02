<?php

namespace App\Services;

use App\Enums\Ruolo;
use App\Models\Circolare;
use App\Models\Protocollo\Attesa;
use App\Models\Protocollo\Registrazione;
use App\Models\User;
use App\Services\Azioni\Circolari;
use FirmaTessera\Modelli\Firma;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Circolari che si pubblicano solo dopo la firma digitale del dirigente.
 * Numero della circolare e protocollo si assegnano prima, perché devono stare nel documento firmato.
 */
class CircolariDaFirmare
{
    /** La circolare prende il numero di protocollo prima della firma: servono tutti e due i moduli. */
    public static function possibile(): bool
    {
        return modulo('firma') && modulo('protocollo');
    }

    public static function attiva(): bool
    {
        return self::possibile() && impostazione('circolari_firma') === '1';
    }

    public static function dirigente(): ?User
    {
        return User::where('ruolo', Ruolo::Dirigente)->where('attivo', true)->orderBy('id')->first();
    }

    public function serve(Circolare $c): bool
    {
        return $c->tipo === 'circolare' && self::attiva();
    }

    /** Assegna i numeri e chiede la firma. Se qualcosa non riesce la circolare torna una bozza. */
    public function chiedi(Circolare $c): void
    {
        $dirigente = self::dirigente() ?? throw new RuntimeException('Manca un\'utenza attiva del dirigente, che deve firmare.');
        if (! $dirigente->fiscale()) {
            throw new RuntimeException('Nella scheda del dirigente manca il codice fiscale: serve per riconoscere la firma. Si aggiunge da Utenze e credenziali.');
        }
        Cache::lock('numerazione-circolari', 10)->block(5, fn () => DB::transaction(fn () => $c->update([
            'numero' => Circolare::prossimoNumero($c->anno_scolastico_id, $c->tipo), 'firma_richiesta_il' => now(), 'firma_rifiutata' => null,
        ])));
        $r = null;
        try {
            // Dopo un rifiuto o un ritiro lo stesso testo può tornare alla firma, con un protocollo nuovo.
            Attesa::where(['origine_type' => $c->getMorphClass(), 'origine_id' => $c->id, 'stato' => 'annullata'])->whereNull('registrazione_id')->update(['stato' => 'attesa']);
            $r = app(Protocollo::class)->evento('circolare', $c, modo: 'automatico') ?? throw new RuntimeException('Il protocollo non è riuscito.');
            app(FirmeProtocollo::class)->chiedi($r->documenti()->first(), [$dirigente->id], 'Si pubblica appena la firmi.');
        } catch (RuntimeException $e) {
            $r ? app(Protocollo::class)->annulla($r, 'Richiesta di firma non riuscita', 'Annullamento automatico.') : $this->bozza($c, null);
            throw $e;
        }
    }

    public function firmata(Circolare $c): bool
    {
        $d = $c->ultimoProtocollo('circolare')?->documenti->first();

        return $d && $d->firme()->contains(fn ($f) => $f->stato === 'firmata' && $f->firmatario?->ruolo === Ruolo::Dirigente);
    }

    /** Dopo ogni firma: se è quella che mancava, la circolare diventa pubblica. */
    public function dopoFirma(Firma $f): void
    {
        $c = FirmeProtocollo::registrazione($f)?->origine;
        if ($c instanceof Circolare && $c->inFirma() && $this->firmata($c)) {
            app(Circolari::class)->rendiPubblica($c);
            $this->avvisaAutore($c, $f->firmatario_id, "{$c->protocollo} firmata e pubblicata");
        }
    }

    /** Firma rifiutata o richiesta tolta: il protocollo si annulla e la circolare torna una bozza. */
    public function senzaFirma(Firma $f): void
    {
        $r = FirmeProtocollo::registrazione($f);
        if ($r?->origine instanceof Circolare && $r->origine->inFirma() && $f->firmatario->ruolo === Ruolo::Dirigente) {
            app(Protocollo::class)->annulla($r, mb_substr($f->stato === 'rifiutata' ? "Firma rifiutata: {$f->nota}" : 'Richiesta di firma tolta', 0, 300), 'Circolare non firmata e mai pubblicata.');
        }
    }

    /** Senza protocollo valido la circolare non può restare in attesa della firma. */
    public function protocolloAnnullato(Registrazione $r, string $motivo): void
    {
        $c = $r->origine;
        if ($c instanceof Circolare && $c->inFirma()) {
            $nome = $c->protocollo;
            $this->bozza($c, mb_substr($motivo, 0, 300));
            $this->avvisaAutore($c, auth()->id(), "$nome non pubblicata", $motivo);
        }
    }

    private function bozza(Circolare $c, ?string $motivo): void
    {
        $c->update(['numero' => null, 'firma_richiesta_il' => null, 'firma_rifiutata' => $motivo]);
    }

    private function avvisaAutore(Circolare $c, ?int $chi, string $titolo, string $testo = ''): void
    {
        if ($c->autore_id !== $chi) {
            app(Notifiche::class)->invia([$c->autore_id], 'circolare', $titolo, $testo ?: $c->titolo, route('circolari.show', $c));
        }
    }
}
