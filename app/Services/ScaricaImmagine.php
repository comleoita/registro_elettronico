<?php

namespace App\Services;

use RuntimeException;

/** Scarica l'immagine di un altro sito, quando chi scrive la incolla insieme al testo. */
class ScaricaImmagine extends ScaricaWeb
{
    private const MESSAGGI = [
        self::GRANDE => 'L\'immagine supera i 10 MB.', self::MUTO => 'Il sito da cui proviene l\'immagine non risponde.', self::INDIRIZZO => 'L\'indirizzo dell\'immagine non è valido.',
        self::INTERNO => 'L\'indirizzo dell\'immagine non è raggiungibile.', self::RINVIATO => 'L\'indirizzo dell\'immagine rinvia troppe volte.',
    ];

    /** @return string contenuto ricevuto, ancora da controllare */
    public function scarica(string $url): string
    {
        try {
            $r = $this->prendi($url, 10_485_760, ['Accept' => 'image/webp,image/png,image/jpeg,image/gif', 'User-Agent' => 'Mozilla/5.0 (compatible; anteprima)'], 12);
        } catch (RuntimeException $e) {
            throw new RuntimeException(self::MESSAGGI[$e->getCode()] ?? 'Non è stato possibile copiare l\'immagine.');
        }
        if (! $r->ok()) {
            throw new RuntimeException('Il sito da cui proviene l\'immagine non permette di copiarla.');
        }

        return $r->corpo;
    }
}
