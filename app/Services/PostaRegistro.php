<?php

namespace App\Services;

use App\Models\Impostazione;
use App\Models\LogAttivita;
use App\Services\Google\Directory;
use App\Services\Google\ErroreGoogle;
use App\Support\Segreti;
use App\Support\TrasportoGmail;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/** Indirizzo riservato alle comunicazioni del registro: con un server SMTP oppure creato e usato da solo in Google Workspace. */
class PostaRegistro
{
    public const MODI = ['smtp' => 'Con un server SMTP', 'google' => 'Fa tutto il registro, con Google Workspace'];

    /** Nome dato all'account in Google: serve anche a riconoscerlo. */
    private const NOME = ['givenName' => 'Registro', 'familyName' => 'elettronico'];

    public function __construct(private Directory $google) {}

    public static function modo(): string
    {
        return impostazione('registro_posta_modo') === 'google' ? 'google' : 'smtp';
    }

    /** Prepara l'indirizzo in Google. Se esiste già ed è di qualcun altro, si ferma. */
    public function preparaGoogle(string $nome): void
    {
        $indirizzo = $nome.'@'.impostazione('sso_dominio');
        if ($indirizzo === impostazione('registro_posta_google')) {
            return;
        }
        $errore = fn (string $m) => ValidationException::withMessages(['registro.google' => $m]);
        try {
            // Se manca l'autorizzazione a spedire lo si scopre prima di creare l'indirizzo.
            $this->google->gettone(impostazione('google_admin'), [TrasportoGmail::AMBITO]);
        } catch (RuntimeException $e) {
            throw $errore('Google non permette ancora al registro di spedire: nella delega a livello di dominio aggiungi l\'ambito '.TrasportoGmail::AMBITO.'. ('.$e->getMessage().')');
        }
        try {
            $gia = $this->cerca($indirizzo);
            if ($gia && (Str::lower($gia['primaryEmail'] ?? '') !== $indirizzo || ($gia['name']['givenName'] ?? '') !== self::NOME['givenName'] || ($gia['name']['familyName'] ?? '') !== self::NOME['familyName'] || ! empty($gia['isAdmin']))) {
                throw $errore("In Google $indirizzo esiste già e non è stato creato dal registro: scegli un altro indirizzo.");
            }
            if (! $gia) {
                // Nessuno entra con questo account: la password è casuale e non si conserva.
                $this->google->chiama('POST', 'users', ['primaryEmail' => $indirizzo, 'name' => self::NOME, 'password' => Str::password(40, symbols: false), 'changePasswordAtNextLogin' => false, 'includeInGlobalAddressList' => false]);
                LogAttivita::scrivi('impostazioni', null, ['sezione' => 'Posta del registro', 'account Google creato' => $indirizzo]);
            }
        } catch (ValidationException $e) {
            throw $e;
        } catch (RuntimeException $e) {
            throw $errore('Google non ha creato l\'indirizzo: '.$e->getMessage());
        }
        Impostazione::scrivi('registro_posta_google', $indirizzo);
        Impostazione::scrivi('registro_posta_google_pronta', '0');
    }

    private function cerca(string $indirizzo): ?array
    {
        try {
            return $this->google->chiama('GET', "users/$indirizzo");
        } catch (ErroreGoogle $e) {
            return $e->getCode() === 404 ? null : throw $e;
        }
    }

    /** @param array<string, ?string> $d server, porta, protezione, utente, password e mittente */
    public function salvaSmtp(array $d): void
    {
        foreach (['host', 'porta', 'protezione', 'utente', 'mittente'] as $c) {
            Impostazione::scrivi(Posta::chiave('registro', $c), isset($d[$c]) ? (string) $d[$c] : null);
        }
        if (! empty($d['password'])) {
            Segreti::scrivi(Posta::chiave('registro', 'password'), $d['password']);
        }
    }
}
