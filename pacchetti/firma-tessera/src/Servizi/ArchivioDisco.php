<?php

namespace FirmaTessera\Servizi;

use FirmaTessera\Contratti\Archivio;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/** File su un disco di Laravel, cifrati e riletti solo se l'impronta corrisponde. */
class ArchivioDisco implements Archivio
{
    private const CIFRATO = "firma-tessera:cifrato\n";

    public function scrivi(string $contenuto): string
    {
        $percorso = config('firma-tessera.archivio.cartella').'/'.now()->format('Y/m').'/'.Str::random(40);
        $file = config('firma-tessera.archivio.cifra') ? self::CIFRATO.Crypt::encryptString($contenuto) : $contenuto;
        if (! Storage::disk(config('firma-tessera.archivio.disco'))->put($percorso, $file)) {
            throw new RuntimeException('Il documento non è stato salvato.');
        }

        return $percorso;
    }

    public function leggi(string $percorso, string $sha256): string
    {
        $file = Storage::disk(config('firma-tessera.archivio.disco'))->get($percorso);
        if ($file === null) {
            throw new RuntimeException('Il documento non si trova più nell\'archivio.');
        }
        // Il segno iniziale permette di cambiare idea sulla cifratura senza perdere i file già salvati.
        if (str_starts_with($file, self::CIFRATO)) {
            try {
                $file = Crypt::decryptString(substr($file, strlen(self::CIFRATO)));
            } catch (DecryptException) {
                throw new RuntimeException('Il documento non si può decifrare.');
            }
        }
        if (! hash_equals($sha256, hash('sha256', $file))) {
            throw new RuntimeException('Il documento non corrisponde più alla sua impronta.');
        }

        return $file;
    }
}
