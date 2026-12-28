<?php

namespace App\Services;

use App\Jobs\InviaPosta;
use App\Mail\Lettera;
use App\Models\Protocollo\Corrispondente;
use App\Models\Protocollo\Invio;
use App\Models\Protocollo\Messaggio;
use App\Models\Protocollo\Registrazione;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;
use ZBateson\MailMimeParser\Message;

/** Email in uscita: prima il numero di protocollo, poi la spedizione, con l'esito per ogni destinatario. */
class PostaProtocollata
{
    /** Fino a tanti destinatari si spedisce subito; gli altri li spedisce la coda. */
    private const SUBITO = 3;

    public function __construct(private Protocollo $protocollo, private Posta $posta) {}

    /** @return array<string, string> caselle da cui si può spedire */
    public function caselle(): array
    {
        return modulo('protocollo') ? array_filter(Posta::CASELLE, $this->posta->attiva(...), ARRAY_FILTER_USE_KEY) : [];
    }

    /**
     * @param  list<string>  $a  indirizzi
     * @param  array  $allegati  file caricati
     * @param  array  $opzioni  altre voci di Protocollo::registra()
     */
    public function scrivi(string $casella, array $a, string $oggetto, string $testo, array $allegati = [], ?Registrazione $prima = null, array $opzioni = []): Registrazione
    {
        $noti = Corrispondente::whereIn('email', $a)->orWhereIn('pec', $a)->get();
        $di = $prima?->soggetti->whereNotNull('recapito') ?? collect();
        $destinatari = array_map(function (string $x) use ($noti, $di) {
            $s = $di->first(fn ($s) => strcasecmp($s->recapito, $x) === 0);
            $c = $noti->first(fn ($c) => strcasecmp((string) $c->email, $x) === 0 || strcasecmp((string) $c->pec, $x) === 0);

            return ['ruolo' => 'destinatario', 'tipo' => $s?->tipo ?? $c?->tipo ?? 'persona', 'nome' => $s?->nome ?? $c?->nome ?? $x, 'recapito' => $x, 'codice' => $s?->codice ?? $c?->codice, 'user_id' => $s?->user_id, 'alunno_id' => $s?->alunno_id];
        }, $a);
        $risposta = $prima ? $this->identificativo($prima) : null;
        $pdf = Pdf::loadView('pdf.protocollo.lettera', ['oggetto' => $oggetto, 'testo' => $testo, 'a' => array_map(fn ($d) => $d['nome'] === $d['recapito'] ? $d['nome'] : "{$d['nome']} ({$d['recapito']})", $destinatari), 'prima' => $prima, 'casella' => $casella, 'allegati' => array_map(fn ($f) => $f->getClientOriginalName(), $allegati)])->output();

        $m = DB::transaction(function () use ($casella, $a, $oggetto, $testo, $allegati, $prima, $opzioni, $destinatari, $risposta, $pdf) {
            $r = $this->protocollo->registra('uscita', $oggetto, [['nome' => 'messaggio.pdf', 'contenuto' => $pdf], ...$allegati], array_filter(['corrispondenti' => $destinatari, 'mezzo' => $casella === 'pec' ? 'pec' : 'email', 'tipo_documento' => $casella === 'pec' ? 'PEC' : 'Email', 'risposta_a' => $prima]) + $opzioni);
            $m = Messaggio::create(['registrazione_id' => $r->id, 'casella' => $casella, 'testo' => $testo, 'risposta_a' => $risposta]);
            $dominio = Str::after((string) impostazione(Posta::chiave($casella, 'mittente'), (string) config('mail.from.address')), '@') ?: 'registro.invalid';
            foreach ($a as $x) {
                $m->invii()->create(['indirizzo' => $x, 'identificativo' => Str::uuid().'@'.$dominio]);
            }

            return $m;
        });
        foreach ($m->invii as $i => $invio) {
            $i < self::SUBITO ? $this->spedisci($invio) : InviaPosta::dispatch($invio);
        }

        return $m->registrazione;
    }

    /** Il numero resta anche se la spedizione non riesce: l'errore si vede e si può riprovare. */
    public function spedisci(Invio $invio): bool
    {
        // Un solo processo alla volta prende il messaggio: niente doppioni.
        $preso = Invio::whereKey($invio->id)->where(fn ($q) => $q->where('stato', 'errore')->orWhere(fn ($w) => $w->where('stato', 'coda'))->orWhere(fn ($w) => $w->where('stato', 'invio')->where('updated_at', '<', now()->subMinutes(10))))->update(['stato' => 'invio', 'errore' => null, 'updated_at' => now()]);
        if (! $preso) {
            return false;
        }
        $invio->refresh();
        $m = $invio->messaggio;
        $r = $m->registrazione->load('documenti');
        try {
            throw_if($r->annullata_il, \RuntimeException::class, 'Il protocollo è stato annullato.');
            $this->posta->invia($invio->indirizzo, new Lettera($r, $m->testo, $invio->identificativo, $m->risposta_a), $m->casella);
        } catch (Throwable $e) {
            report($e);
            $invio->update(['stato' => 'errore', 'errore' => mb_substr(mb_scrub($e->getMessage()), 0, 480), 'esito_il' => now()]);

            return false;
        }
        $invio->update(['stato' => 'inviato', 'inviato_il' => now(), 'esito_il' => null]);

        return true;
    }

    /** Identificativo dell'ultimo messaggio della registrazione, per tenere unita la conversazione anche nella posta di chi legge. */
    private function identificativo(Registrazione $r): ?string
    {
        $id = Messaggio::firstWhere('registrazione_id', $r->id)?->invii->first()?->identificativo ?? $this->originale($r)['id_originale'] ?? null;

        return $id && preg_match('/^[^\s<>]{1,480}$/', $id) ? $id : null;
    }

    /** Messaggio ricevuto, riletto dal file protocollato. */
    public function originale(Registrazione $r): ?array
    {
        $d = $r->documenti->first(fn ($d) => $d->mime === 'message/rfc822');
        try {
            return $d ? PostaProtocollo::leggi($d->contenuto(), $r->mezzo !== 'email') : null;
        } catch (Throwable $e) {
            report($e);

            return null;
        }
    }

    /** Domande e risposte collegate, dalla più vecchia. */
    public function conversazione(Registrazione $r): Collection
    {
        $tutte = collect([$r->id => $r]);
        $da = [$r];
        while ($da && $tutte->count() < 60) {
            $x = array_shift($da);
            foreach ($x->collegate->concat($x->collegateDa)->filter(fn ($y) => $y->pivot->tipo === 'risposta') as $y) {
                if (! $tutte->has($y->id)) {
                    $tutte->put($y->id, $y);
                    $da[] = $y;
                }
            }
        }

        return $tutte->sortBy('id')->values();
    }

    /** @param list<string> $riferimenti  identificativi citati da un messaggio in arrivo, dal più recente */
    public static function aCosaRisponde(array $riferimenti): ?Registrazione
    {
        foreach ($riferimenti as $id) {
            $r = Invio::with('messaggio.registrazione')->firstWhere('identificativo', $id)?->messaggio->registrazione
                ?? Registrazione::firstWhere('chiave', hash('sha256', 'posta|'.$id));
            if ($r && ! $r->annullata_il) {
                return $r;
            }
        }

        return null;
    }

    /** Ricevute della PEC e avvisi di mancata consegna: aggiornano l'invio e restano fra i file del protocollo. */
    public function ricevuta(string $eml, string $casella): bool
    {
        try {
            $busta = Message::from($eml, false);
        } catch (Throwable) {
            return false;
        }
        $tipo = strtolower((string) $busta->getHeaderValue('X-Ricevuta'));
        if ($casella === 'pec' && $tipo !== '') {
            $id = trim((string) $busta->getHeaderValue('X-Riferimento-Message-ID'), " <>\t");
            $stato = match ($tipo) {
                'accettazione' => 'accettato', 'avvenuta-consegna' => 'consegnato', 'non-accettazione', 'errore-consegna', 'rilevazione-virus' => 'errore', default => null,
            };
            $nome = ['accettazione' => 'Ricevuta di accettazione', 'avvenuta-consegna' => 'Ricevuta di avvenuta consegna'][$tipo] ?? 'Avviso del gestore PEC';
            $invio = $id === '' ? null : Invio::firstWhere('identificativo', $id);
        } elseif (strtolower((string) $busta->getContentType()) === 'multipart/report' && preg_match('/^Action:\s*failed/mi', $eml)) {
            $stato = 'errore';
            $nome = 'Avviso di mancata consegna';
            preg_match_all('/[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12}@[^\s<>"]+/i', $eml, $trovati);
            $invio = Invio::whereIn('identificativo', array_slice(array_unique($trovati[0]), 0, 20))->first();
        } else {
            return false;
        }
        $r = $invio?->messaggio->registrazione;
        if (! $r || $r->annullata_il) {
            return false;
        }
        if ($r->documenti()->where('sha256', hash('sha256', $eml))->exists()) {
            return true;
        }
        $this->protocollo->aggiungi($r, ['nome' => Str::slug($nome).'.eml', 'mime' => 'message/rfc822', 'contenuto' => $eml], "$nome, {$invio->indirizzo}");
        // La ricevuta di accettazione può essere letta dopo quella di consegna.
        if ($stato && ! ($stato === 'accettato' && in_array($invio->stato, ['consegnato', 'errore'], true))) {
            $invio->update(['stato' => $stato, 'esito_il' => now(), 'errore' => $stato === 'errore' ? "$nome: il messaggio non è arrivato." : null]);
        }

        return true;
    }
}
