<?php

namespace App\Services\Api;

use App\Http\Middleware\ControllaUtente;
use App\Models\Api\Dispositivo;
use App\Models\Api\Token;
use App\Models\LogAttivita;
use App\Models\Sso\Applicazione;
use App\Models\Sso\Concessione;
use App\Models\User;
use App\Services\Accesso;
use App\Services\AccessoUnico;
use Firebase\JWT\JWT;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Dispositivi collegati con un'app. Il token di accesso dura poco; quello di rinnovo vale una volta sola:
 * se torna una seconda volta qualcuno lo ha copiato e il dispositivo si scollega.
 */
class Dispositivi
{
    public const SECONDI_ACCESSO = 900;

    /** Senza usare l'app per questi giorni bisogna entrare di nuovo. */
    public const GIORNI_RINNOVO = 60;

    /** Dopo questi giorni si entra di nuovo in ogni caso. */
    public const GIORNI_MASSIMI = 180;

    /** Accese dal dirigente e, fuori dalle prove in locale, solo con un indirizzo https. */
    public static function attive(): bool
    {
        return impostazione('api_attive', '0') === '1' && AccessoUnico::utilizzabile();
    }

    /** Perché l'utenza non può usare l'app, con le stesse regole delle pagine web; null se può. */
    public static function rifiuto(Applicazione $app, User $u, string $versione): ?string
    {
        return match (true) {
            ! $app->attiva => 'L\'app non è più autorizzata dalla scuola.',
            ($motivo = ControllaUtente::bloccato($u)) !== null => $motivo,
            ! hash_equals(Accesso::versione($u), $versione) => 'La password è cambiata: accedi di nuovo.',
            default => $app->rifiuto($u),
        };
    }

    /**
     * Scambia il codice di autorizzazione con i token. PKCE è sempre obbligatorio: chi intercetta il codice non ha la verifica.
     *
     * @return array{0: Concessione, 1: array}|null
     */
    public function scambia(Applicazione $app, string $codice, string $ritorno, string $verifica, string $nome, ?string $ip): ?array
    {
        return DB::transaction(function () use ($app, $codice, $ritorno, $verifica, $nome, $ip) {
            $c = Concessione::with(['user', 'applicazione'])->where(['applicazione_id' => $app->id, 'codice' => hash('sha256', $codice)])->lockForUpdate()->first();
            if ($c?->usato) {
                // Codice riusato: forse intercettato, si scollega ciò che era nato da quel codice.
                if (($d = Dispositivo::find($c->dispositivo_id)) && $d->valido()) {
                    $this->revoca($d, 'Codice di accesso usato due volte: potrebbe essere stato copiato.');
                }

                return null;
            }
            if (! $c || $c->scade_il->isPast() || $c->ritorno !== $ritorno || ! $c->verifica || ! preg_match('/^[A-Za-z0-9._~-]{43,128}$/', $verifica)
                || ! hash_equals($c->verifica, JWT::urlsafeB64Encode(hash('sha256', $verifica, true))) || self::rifiuto($app, $c->user, (string) $c->versione)) {
                return null;
            }

            return Concessione::whereKey($c->id)->where('usato', false)->update(['usato' => true]) ? [$c, $this->apri($c, $nome, $ip)] : null;
        });
    }

    /** @return array{access_token: string, refresh_token: string} */
    private function apri(Concessione $c, string $nome, ?string $ip): array
    {
        $this->pulisci();
        $d = Dispositivo::create(['applicazione_id' => $c->applicazione_id, 'user_id' => $c->user_id, 'nome' => $nome !== '' ? Str::limit($nome, 97) : 'Dispositivo senza nome', 'ip' => $ip,
            'metodo' => $c->metodo ?? 'password', 'versione' => (string) $c->versione, 'ultimo_uso' => now(), 'scade_il' => now()->addDays(self::GIORNI_MASSIMI)]);
        $c->update(['dispositivo_id' => $d->id]);
        LogAttivita::scrivi('sicurezza', $c->user, ['evento' => 'app collegata', 'app' => $c->applicazione->nome, 'dispositivo' => $d->nome], $c->user_id);

        return $this->emetti($d);
    }

    private function emetti(Dispositivo $d): array
    {
        $crea = function (string $tipo, $scade) use ($d) {
            $t = Str::random(64);
            $d->token()->create(['tipo' => $tipo, 'impronta' => hash('sha256', $t), 'scade_il' => $scade->min($d->scade_il)]);

            return $t;
        };

        return ['access_token' => $crea('accesso', now()->addSeconds(self::SECONDI_ACCESSO)), 'refresh_token' => $crea('rinnovo', now()->addDays(self::GIORNI_RINNOVO))];
    }

    /** Scambia il token di rinnovo con una nuova coppia, o null se non si può. */
    public function rinnova(Applicazione $app, string $token, ?string $ip): ?array
    {
        $t = Token::with(['dispositivo.user.docente', 'dispositivo.applicazione'])->where(['impronta' => hash('sha256', $token), 'tipo' => 'rinnovo'])->first();
        $d = $t?->dispositivo;
        if (! $d || $d->applicazione_id !== $app->id || ! $d->valido()) {
            return null;
        }
        if ($t->usato_il !== null) {
            $this->riusato($d);

            return null;
        }
        if ($t->scade_il <= now()) {
            return null;
        }
        if ($motivo = self::rifiuto($app, $d->user, $d->versione)) {
            $this->revoca($d, $motivo);

            return null;
        }

        return DB::transaction(function () use ($t, $d, $ip) {
            // Condizione ripetuta nell'aggiornamento: di due richieste insieme ne passa una, l'altra è un riuso.
            if (! Token::whereKey($t->id)->whereNull('usato_il')->update(['usato_il' => now()])) {
                $this->riusato($d);

                return null;
            }
            $d->token()->where('tipo', 'accesso')->update(['scade_il' => now()]);
            $d->update(['ultimo_uso' => now(), 'ip' => $ip]);

            return $this->emetti($d);
        });
    }

    private function riusato(Dispositivo $d): void
    {
        $this->revoca($d, 'Codice di rinnovo usato due volte: potrebbe essere stato copiato.');
    }

    /** Token di accesso con il suo dispositivo; null se non esiste. La scadenza la controlla chi chiama. */
    public function trova(string $token): ?Token
    {
        return Token::with(['dispositivo.user', 'dispositivo.applicazione'])->where(['impronta' => hash('sha256', $token), 'tipo' => 'accesso'])->first();
    }

    /** Uscita chiesta dall'app: vale con uno qualsiasi dei due token. */
    public function esci(Applicazione $app, string $token): void
    {
        $d = Token::with('dispositivo')->where('impronta', hash('sha256', $token))->first()?->dispositivo;
        if ($d && $d->applicazione_id === $app->id && $d->valido()) {
            $this->revoca($d, 'Uscita dall\'app.');
        }
    }

    public function revoca(Dispositivo $d, string $motivo): void
    {
        $this->chiudi(Dispositivo::whereKey($d->id), $motivo);
        $d->refresh();
        LogAttivita::scrivi('sicurezza', $d->user, ['evento' => 'app scollegata', 'dispositivo' => $d->nome, 'motivo' => $motivo], auth()->id() ?? $d->user_id);
    }

    public function revocaUtente(User $u, string $motivo): int
    {
        return $this->chiudi(Dispositivo::where('user_id', $u->id), $motivo);
    }

    public function revocaTutti(string $motivo, ?Applicazione $app = null): int
    {
        return $this->chiudi(Dispositivo::when($app, fn ($q) => $q->where('applicazione_id', $app->id)), $motivo);
    }

    private function chiudi($q, string $motivo): int
    {
        $ids = $q->whereNull('revocato_il')->pluck('id');
        foreach ($ids->chunk(500) as $gruppo) {
            Dispositivo::whereIn('id', $gruppo)->update(['revocato_il' => now(), 'motivo' => $motivo, 'spinta_piattaforma' => null, 'spinta_token' => null]);
            Token::whereIn('dispositivo_id', $gruppo)->where('tipo', 'accesso')->delete();
        }

        return $ids->count();
    }

    /** I token scaduti non servono più; un dispositivo chiuso resta visibile un mese. */
    private function pulisci(): void
    {
        Token::where('scade_il', '<', now()->subDay())->delete();
        Dispositivo::where('revocato_il', '<', now()->subMonth())->orWhere('scade_il', '<', now()->subMonth())->delete();
    }
}
