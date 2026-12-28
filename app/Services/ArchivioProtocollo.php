<?php

namespace App\Services;

use FirmaTessera\Contratti\Archivio;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/** File del protocollo: cifrati, fuori dalla cartella pubblica, riletti solo se l'impronta corrisponde. */
class ArchivioProtocollo implements Archivio
{
    private const CARTELLA = 'protocollo';

    public function scrivi(string $contenuto): string
    {
        $percorso = self::CARTELLA.'/'.now()->format('Y/m').'/'.Str::random(40);
        if (! Storage::put($percorso, Crypt::encryptString($contenuto))) {
            throw new RuntimeException('Il documento non è stato salvato.');
        }

        return $percorso;
    }

    public function leggi(string $percorso, string $sha256): string
    {
        $cifrato = Storage::get($percorso);
        if ($cifrato === null) {
            throw new RuntimeException('Il documento non si trova più nell\'archivio.');
        }
        try {
            $contenuto = Crypt::decryptString($cifrato);
        } catch (DecryptException) {
            throw new RuntimeException('Il documento non si può decifrare.');
        }
        if (! hash_equals($sha256, hash('sha256', $contenuto))) {
            throw new RuntimeException('Il documento non corrisponde più alla sua impronta.');
        }

        return $contenuto;
    }

    /** Solo per i file che non hanno ancora ricevuto un numero. */
    public function scarta(array $percorsi): void
    {
        Storage::delete($percorsi);
    }
}
