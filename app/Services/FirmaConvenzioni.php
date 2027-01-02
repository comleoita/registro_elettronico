<?php

namespace App\Services;

use App\Enums\Ruolo;
use App\Mail\Messaggio;
use App\Models\Avviso;
use App\Models\Fsl\Collegamento;
use App\Models\Fsl\Convenzione;
use App\Models\Fsl\Documento;
use App\Models\Incarico;
use App\Models\LogAttivita;
use App\Models\User;
use App\Support\CodiceFiscale;
use FirmaTessera\Eventi\DocumentoFirmato;
use FirmaTessera\Modelli\Documento as DaFirmare;
use FirmaTessera\Modelli\Firma;
use FirmaTessera\Servizi\FirmeDigitali;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Firma online delle convenzioni: prima il legale rappresentante dell'azienda, da un collegamento a scadenza, poi il dirigente.
 * Il PDF si genera una volta sola e si conserva: è l'unico che può tornare firmato.
 */
class FirmaConvenzioni
{
    public function __construct(private ArchivioProtocollo $archivio, private ConvenzioniFsl $convenzioni, private FirmaEsterna $controllo, private Notifiche $notifiche) {}

    public static function attiva(): bool
    {
        return modulo('fsl') && impostazione('fsl_firma_online') === '1';
    }

    public static function osserva(): void
    {
        Event::listen(function (DocumentoFirmato $e) {
            $c = $e->firma->documento->modello;
            if ($c instanceof Convenzione) {
                // La firma resta valida anche se ciò che ne dipende non riesce.
                rescue(fn () => app(self::class)->firmataDallaScuola($c, $e->firma));
            }
        });
    }

    // --- Collegamento

    public function crea(Convenzione $c, string $rappresentante, string $fiscale, int $giorni, User $u): Collegamento
    {
        $id = (string) CodiceFiscale::pulito($c->struttura->codice_fiscale);
        if ($id === '') {
            throw new RuntimeException('Nella scheda della struttura manca la partita IVA o il codice fiscale: serve per riconoscere chi firma.');
        }
        $pdf = $this->convenzioni->pdfConvenzione($c)->output();
        $percorso = $this->archivio->scrivi($pdf);
        $token = Str::random(48);

        return DB::transaction(function () use ($c, $rappresentante, $fiscale, $giorni, $u, $id, $pdf, $percorso, $token) {
            $this->chiudi($c, 'sostituito');

            return $c->collegamenti()->create(['impronta_token' => hash('sha256', $token), 'token' => $token, 'rappresentante' => $rappresentante, 'codice_fiscale' => CodiceFiscale::pulito($fiscale),
                'identificativo' => $id, 'percorso' => $percorso, 'sha256' => hash('sha256', $pdf), 'scade_il' => now()->addDays($giorni)->endOfDay(), 'autore_id' => $u->id]);
        });
    }

    /** I collegamenti ancora aperti non funzionano più. */
    public function chiudi(Convenzione $c, string $motivo): void
    {
        $c->collegamenti()->whereNull('chiuso_il')->whereNull('firmato_il')->get()->each->update(['chiuso_il' => now(), 'motivo' => $motivo]);
    }

    /** Il testo torna bozza: collegamenti, firma dell'azienda e richiesta al dirigente riguardavano quello vecchio. */
    public function azzera(Convenzione $c): void
    {
        $this->chiudi($c, 'annullato');
        $c->documenti()->where('tipo', 'azienda')->whereNull('sostituito_il')->get()->each->update(['sostituito_il' => now()]);
        $this->togliRichieste($c);
    }

    private function togliRichieste(Convenzione $c): void
    {
        $this->richieste($c)->each(fn ($d) => $d->firme()->where('stato', 'da_firmare')->get()->each(fn ($f) => app(FirmeDigitali::class)->togli($f)));
    }

    public function invia(Collegamento $l, string $email): void
    {
        $c = $l->convenzione;
        $scuola = impostazione('istituto_nome', 'La scuola');
        app(Posta::class)->invia($email, new Messaggio('Convenzione da firmare', [
            "{$scuola} ha preparato la convenzione {$c->codice} per la formazione scuola-lavoro degli studenti presso {$c->struttura->nome}.",
            "La firma spetta al legale rappresentante, {$l->rappresentante}. Dalla pagina si scarica il PDF, si firma con firma digitale, carta d'identità elettronica (app CIE Sign) o CNS e si ricarica.",
            'Per entrare servono la partita IVA della struttura e il codice fiscale di chi firma. Il collegamento vale fino al '.$l->scade_il->format('d/m/Y').'.',
        ], $l->indirizzo(), 'Apri la convenzione', 'Ricevi questo messaggio perché la scuola ha indicato questo indirizzo per la convenzione. Se non riguarda te, ignoralo.'));
        $l->update(['inviato_il' => now(), 'inviato_a' => $email]);
    }

    // --- Pagina pubblica

    /** Vero se i due dati sono quelli attesi; dopo troppi errori il collegamento si chiude. */
    public function conferma(Collegamento $l, string $identificativo, string $fiscale): bool
    {
        return Cache::lock("fsl-collegamento-{$l->id}", 20)->block(10, function () use ($l, $identificativo, $fiscale) {
            $l->refresh();
            if (! $l->aperto()) {
                return false;
            }
            $id = preg_replace('/^IT(?=\d{11}$)/', '', (string) CodiceFiscale::pulito($identificativo));
            $giusti = hash_equals($l->identificativo, $id) & hash_equals($l->codice_fiscale, (string) CodiceFiscale::pulito($fiscale));
            if ($giusti) {
                $l->update(['confermato_il' => $l->confermato_il ?? now(), 'tentativi' => 0]);

                return true;
            }
            $l->update(['tentativi' => $l->tentativi + 1] + ($l->tentativi + 1 >= Collegamento::TENTATIVI ? ['chiuso_il' => now(), 'motivo' => 'bloccato'] : []));
            if ($l->chiuso_il) {
                $this->avvisa($l->convenzione, 'Collegamento bloccato', 'dati sbagliati troppe volte. Se serve, creane uno nuovo.');
            }

            return false;
        });
    }

    public function documento(Collegamento $l): string
    {
        return $this->archivio->leggi($l->percorso, $l->sha256);
    }

    /** Controlla il file firmato e lo conserva com'è. */
    public function ricevi(Collegamento $l, string $file): Documento
    {
        return Cache::lock("fsl-collegamento-{$l->id}", 120)->block(10, function () use ($l, $file) {
            $l->refresh();
            $c = $l->convenzione;
            if (! $l->aperto() || $c->stato !== 'da_firmare') {
                throw new RuntimeException('Questo collegamento non è più valido.');
            }
            $esito = $this->controllo->controlla($file, $this->documento($l), [$l->codice_fiscale]);
            $d = $this->convenzioni->archivia($c, 'azienda', $file, $c->codice.'-firmata-azienda.pdf'.($esito['formato'] === 'cades' ? '.p7m' : ''), 'digitale', null, null, $esito);
            $l->update(['firmato_il' => now()]);
            $this->avvisa($c, 'Convenzione firmata dall\'azienda', 'ora manca la firma del dirigente.');

            return $d;
        });
    }

    // --- Firma della scuola

    /** @return Collection<int, DaFirmare> richieste fatte con il modulo Firma digitale */
    private function richieste(Convenzione $c): Collection
    {
        return DaFirmare::whereMorphedTo('modello', $c)->with('firme')->get();
    }

    /** Dirigenti in servizio. Chi è appena stato registrato conta dal primo accesso: fino ad allora resta chi c'era prima. @return Collection<int, User> */
    private function dirigenti(): Collection
    {
        return User::where('ruolo', Ruolo::Dirigente)->where('attivo', true)->whereKeyNot(app(CambioDirigente::class)->inCorso()['nuovo']->id ?? 0)->orderBy('id')->get();
    }

    /** @return non-empty-list<string> */
    private function fiscaliDirigente(): array
    {
        return $this->dirigenti()->pluck('codice_fiscale')->filter()->values()->all()
            ?: throw new RuntimeException('Nella scheda del dirigente manca il codice fiscale: serve per riconoscere la sua firma.');
    }

    /** Il dirigente ha questa convenzione fra i documenti da firmare. */
    public function chiesta(Convenzione $c): bool
    {
        return $this->richieste($c)->contains(fn ($d) => $d->firme->contains('stato', 'da_firmare'));
    }

    public function chiediAlDirigente(Convenzione $c, User $da): void
    {
        $d = $c->dall_azienda ?? throw new RuntimeException('Manca la firma dell\'azienda.');
        $dirigente = $this->dirigenti()->first() ?? throw new RuntimeException('Non c\'è un dirigente con un account attivo.');
        if ($this->chiesta($c)) {
            throw new RuntimeException('La firma è già stata chiesta.');
        }
        app(FirmeDigitali::class)->chiedi($this->convenzioni->leggi($d), $d->nome, $dirigente, titolo: "Convenzione {$c->codice}, {$c->struttura->nome}", dettaglio: 'Già firmata dall\'azienda', motivo: "Convenzione {$c->codice}", modello: $c, richiedente: $da);
        $this->notifiche->invia([$dirigente->id], 'firma', 'Documento da firmare con firma digitale', "Convenzione {$c->codice}", route('firma-tessera.elenco'));
    }

    /** Dal modulo Firma digitale, che ha già controllato firma e documento. */
    private function firmataDallaScuola(Convenzione $c, Firma $f): void
    {
        $azienda = $c->dall_azienda;
        if ($c->stato !== 'da_firmare' || ! $azienda) {
            return;
        }
        $x = $f->certificato;
        if (! in_array(CodiceFiscale::pulito($x['fiscale']), array_map(CodiceFiscale::pulito(...), $this->fiscaliDirigente()), true)) {
            $this->avvisa($c, 'Firma della convenzione non valida per la scuola', 'chi ha firmato non è più il dirigente. Chiedi la firma a quello in servizio.');

            return;
        }
        $esito = ['formato' => $f->formato, 'modo' => 'qualificata', 'nome' => $x['nome'], 'fiscale' => $x['fiscale'], 'certificatore' => $x['certificatore'], 'scade' => $x['al']];
        $this->convenzioni->archivia($c, 'firmato', $f->contenuto(), $f->nome, 'digitale', null, $f->firmatario_id, ['azienda' => $azienda->verifica, 'scuola' => $esito]);
        LogAttivita::scrivi('firma_digitale', $c, ['codice' => $c->codice]);
    }

    /** La copia finale deve contenere quella già firmata dall'azienda, intatta, e la firma del dirigente. */
    public function controllaCompleta(Convenzione $c, string $file): array
    {
        return ['azienda' => $c->dall_azienda->verifica, 'scuola' => $this->controllo->controlla($file, $this->convenzioni->leggi($c->dall_azienda), $this->fiscaliDirigente(),
            'La firma non è del dirigente scolastico: il codice fiscale del certificato è diverso da quello nella sua scheda.')];
    }

    /** Chi segue le convenzioni: chi ha creato il collegamento, il referente di istituto e il dirigente. */
    private function interessati(Convenzione $c): Collection
    {
        return User::where('attivo', true)->where(fn ($q) => $q->where('ruolo', Ruolo::Dirigente)->orWhereIn('id', Incarico::attivi()->where('tipo', 'fsl_istituto')->select('user_id'))
            ->orWhereIn('id', $c->collegamenti()->whereNotNull('autore_id')->select('autore_id')))->get();
    }

    private function avvisa(Convenzione $c, string $titolo, string $testo): void
    {
        $this->notifiche->invia($this->interessati($c), 'altro', $titolo, "{$c->struttura->nome}: $testo", route('scuola-lavoro.convenzioni.show', $c));
    }

    /** La copia completa è arrivata: collegamenti, richieste e avvisi che chiedevano la firma non servono più. */
    public function completata(Convenzione $c): void
    {
        $this->chiudi($c, 'annullato');
        $this->togliRichieste($c);
        foreach ($this->interessati($c) as $u) {
            Avviso::visti($u, [route('scuola-lavoro.convenzioni.show', $c, false)]);
        }
    }
}
