<?php

namespace App\Support;

use App\Models\Impostazione;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;

/** Password, chiavi e token delle impostazioni: cifrati nel database e mai rimandati alla pagina. */
class Segreti
{
    public static function leggi(string $chiave): ?string
    {
        try {
            return ($v = impostazione($chiave)) ? Crypt::decryptString($v) : null;
        } catch (DecryptException) {
            return null; // APP_KEY cambiata: il segreto va inserito di nuovo.
        }
    }

    public static function scrivi(string $chiave, ?string $valore): void
    {
        Impostazione::scrivi($chiave, $valore === null || $valore === '' ? null : Crypt::encryptString($valore));
    }
}
