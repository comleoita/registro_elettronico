<?php

namespace App\Services;

use App\Jobs\InviaAvviso;
use App\Jobs\InviaRiepilogo;
use App\Models\Avviso;
use App\Models\Impostazione;
use App\Models\PreferenzaNotifiche;
use App\Models\User;
use App\Support\Collegamento;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Throwable;

/** Punto unico da cui ogni modulo avvisa gli utenti; canali e preferenze si decidono qui. */
class Notifiche
{
    public const CANALI = ['email' => 'Email', 'telegram' => 'Telegram', 'sms' => 'SMS'];

    /**
     * Voci che l'utente può scegliere: nome, a chi interessa, frase usata fuori dal registro e se il titolo può uscire.
     * Email e Telegram non contengono mai il testo dell'avviso; il titolo solo dove non può contenere dati riservati.
     */
    public const EVENTI = [
        'circolare' => ['Circolari (riepilogo giornaliero)', null, 'Nuova circolare', true],
        'comunicazione' => ['Comunicazioni', null, 'Nuova comunicazione', false],
        'verifica' => ['Verifiche in agenda', 'famiglia', 'Verifica in agenda', true],
        'compito' => ['Compiti in agenda', 'famiglia', 'Compiti in agenda', true],
        'colloquio' => ['Colloqui con i docenti', null, 'Novità sui colloqui', false],
        'riunione' => ['Riunioni', null, 'Novità su una riunione', false],
        'sostituzione' => ['Sostituzioni assegnate', 'personale', 'Nuova sostituzione', false],
        'firma' => ['Verbali da firmare', null, 'Documento da firmare', false],
        'richiesta' => ['Richieste', null, 'Novità su una richiesta', false],
        'autorizzazione' => ['Autorizzazioni', null, 'Autorizzazione da vedere', false],
        'consultazione' => ['Consultazioni', null, 'Nuova consultazione', false],
        'elezione' => ['Elezioni', null, 'Novità sulle elezioni', false],
        'scrutinio' => ['Pagelle, recuperi e pagelline', 'famiglia', 'Nuovo documento di valutazione da leggere', false],
        'documento' => ['Documenti didattici e certificazioni', null, 'Novità su un documento', false],
        'protocollo' => ['Protocollo: documenti assegnati', 'personale', 'Documento da vedere nel protocollo', false],
        'magazzino' => ['Magazzino: richieste, scorte e beni affidati', 'magazzino', 'Novità dal magazzino', false],
        'mensa' => ['Mensa: diete e richieste', 'mensa', 'Novità sulla mensa', false],
        'sciopero' => ['Scioperi', 'lavora', 'Comunicazione per il personale', false],
        'erasmus' => ['Erasmus ed eTwinning', null, 'Novità su un progetto europeo', false],
        'osservazione' => ['Osservazioni dei docenti', 'famiglia', 'Nuova osservazione di un docente', false],
        'corso' => ['Classe virtuale', null, 'Novità nella classe virtuale', false],
        'contatto' => ['Messaggi dal sito', 'personale', 'Nuovo messaggio dal sito', false],
        'altro' => ['Altri avvisi', null, 'Nuovo avviso', false],
        'accesso' => ['Sicurezza dell\'accesso', null, 'Avviso di sicurezza sul tuo accesso', true],
    ];

    public function __construct(private Posta $posta, private Telegram $telegram, private Sms $sms) {}

    /** Evento conosciuto, oppure "altro" per quelli dei moduli che non hanno una voce propria. */
    public static function voce(string $evento): string
    {
        return isset(self::EVENTI[$evento]) ? $evento : 'altro';
    }

    /** Voci che l'utente può scegliere: gli avvisi di sicurezza partono sempre; l'email dei messaggi dal sito la decide chi prepara il modulo. */
    public static function scelte(User $u): array
    {
        return array_map(fn ($e) => $e[0], array_filter(self::EVENTI, fn ($e, $k) => ! in_array($k, ['accesso', 'contatto'], true) && match ($e[1]) {
            'famiglia' => $u->famiglia(), 'personale' => $u->personale(), 'lavora' => $u->personale() || $u->ata(), 'magazzino' => $u->usaMagazzino(), 'mensa' => $u->usaMensa() && ($u->famiglia() || $u->gestisceMensa()), default => true
        }, ARRAY_FILTER_USE_BOTH));
    }

    /** Posta e regole di accesso toccano anche l'utenza del dirigente: se le cambia un altro, lo viene a sapere. */
    public function cambiatoDaAltri(User $autore, string $cosa, string $url): void
    {
        if (! $autore->dirigente()) {
            $this->invia(User::where(['ruolo' => 'dirigente', 'attivo' => true])->pluck('id'), 'accesso', "Impostazioni cambiate: $cosa", "Le ha modificate {$autore->nominativo}.", $url);
        }
    }

    /**
     * L'avviso compare subito nel registro; email e Telegram partono dalla coda, dopo la risposta all'utente.
     * Un errore qui non interrompe mai l'azione che ha generato l'avviso.
     *
     * @param  iterable<User|int>  $utenti
     * @param  string  $evento  circolare, comunicazione, verifica, compito, richiesta, autorizzazione, consultazione, riunione, colloquio, firma, accesso
     */
    public function invia(iterable $utenti, string $evento, string $titolo, string $testo = '', ?string $url = null): void
    {
        try {
            $ids = collect($utenti)->map(fn ($u) => $u instanceof User ? $u->id : (int) $u)->filter()->unique()->values();
            $lotto = (string) Str::uuid();
            $base = [
                'evento' => $evento, 'titolo' => Str::limit(strip_tags($titolo), 195), 'testo' => Str::limit(trim(strip_tags($testo)), 495) ?: null,
                'url' => Collegamento::relativo($url), 'lotto' => $lotto, 'riepilogo' => $evento === 'circolare', 'created_at' => now(),
            ];
            foreach ($ids->chunk(500) as $gruppo) {
                Avviso::insert(User::whereIn('id', $gruppo)->where('attivo', true)->pluck('id')->map(fn ($id) => $base + ['user_id' => $id])->all());
            }
            if ($evento !== 'circolare') {
                DB::afterCommit(fn () => rescue(fn () => $this->accoda($lotto, $evento)));
            }
        } catch (Throwable $e) {
            report($e);
        }
    }

    private function accoda(string $lotto, string $evento): void
    {
        $canali = $this->canaliAttivi();
        if (! $canali) {
            return;
        }
        Avviso::where('lotto', $lotto)->select('id', 'user_id')->chunkById(500, function ($avvisi) use ($evento, $canali) {
            $utenti = $this->destinatari($avvisi->pluck('user_id'), $evento, $canali);
            $lavori = $avvisi->flatMap(fn ($a) => array_map(fn ($c) => new InviaAvviso($a->id, $c), $utenti[$a->user_id] ?? []));
            $this->inCoda($lavori);
        });
    }

    private function inCoda(Collection $lavori): void
    {
        // Senza coda (connessione "sync") un invio fallito non deve fermare i successivi.
        foreach ($lavori->chunk(config('queue.default') === 'sync' ? 1 : 200) as $gruppo) {
            rescue(fn () => Queue::bulk($gruppo->values()->all()));
        }
    }

    /** @return string[] */
    public function canaliAttivi(): array
    {
        return array_keys(array_filter(['email' => $this->posta->attiva(), 'telegram' => $this->telegram->attivo(), 'sms' => $this->sms->attivo()]));
    }

    /** @return array<int, string[]> canali di ogni utente che ha scelto l'evento */
    private function destinatari(Collection $ids, string $evento, array $canali): array
    {
        $verificati = User::whereIn('id', $ids)->whereNotNull('email')->whereNotNull('email_verificata_il')->pluck('id')->flip();
        if ($evento === 'contatto') {
            return []; // L'email, con il testo del messaggio, la manda InviaContatto.
        }
        if ($evento === 'accesso') {
            return in_array('email', $canali, true) ? $verificati->map(fn () => ['email'])->all() : [];
        }

        return PreferenzaNotifiche::whereIn('user_id', $ids)->get()->mapWithKeys(fn ($p) => [$p->user_id => array_values(array_filter($canali, fn ($c) => $p->vuole($c, $evento) && ($c !== 'email' || isset($verificati[$p->user_id]))))])->filter()->all();
    }

    /** Titolo che può uscire dal registro. */
    public static function titoloEsterno(Avviso $a): string
    {
        [, , $frase, $titolo] = self::EVENTI[self::voce($a->evento)];

        return $titolo ? $a->titolo : $frase;
    }

    /** Un solo messaggio al giorno con le circolari non ancora lette, dall'ora scelta dalla scuola in poi. */
    public function riepilogo(): int
    {
        if (now()->format('H:i') < impostazione('notifiche_ora_riepilogo', '14:00') || impostazione('notifiche_riepilogo_ultimo') === today()->format('Y-m-d')) {
            return 0;
        }

        return DB::transaction(function () {
            Impostazione::scrivi('notifiche_riepilogo_ultimo', today()->format('Y-m-d'));
            $ultimo = (int) Avviso::where('riepilogo', true)->max('id');
            $canali = $this->canaliAttivi();
            $lavori = collect();
            if ($canali && $ultimo) {
                $daInviare = Avviso::where('riepilogo', true)->where('id', '<=', $ultimo)->whereNull('letto_il')->orderBy('id')->toBase()->get(['id', 'user_id'])->groupBy('user_id');
                foreach ($daInviare->chunk(500) as $gruppo) {
                    foreach ($this->destinatari($gruppo->keys(), 'circolare', $canali) as $utente => $scelti) {
                        foreach ($scelti as $c) {
                            $lavori->push(new InviaRiepilogo($utente, $c, $daInviare[$utente]->pluck('id')->all()));
                        }
                    }
                }
            }
            Avviso::where('riepilogo', true)->where('id', '<=', $ultimo)->update(['riepilogo' => false]);
            DB::afterCommit(fn () => rescue(fn () => $this->inCoda($lavori)));

            return $lavori->count();
        });
    }
}
