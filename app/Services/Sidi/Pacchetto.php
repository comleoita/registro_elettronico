<?php

namespace App\Services\Sidi;

use RuntimeException;
use ZipArchive;

/** File compresso con la forma chiesta dal Ministero: un ".dat" vuoto che dà il nome alla trasmissione e un testo per ogni struttura. */
class Pacchetto
{
    /** @return array{nome: string, dati: string} */
    public static function crea(Flusso $f, string $scuola, string $anno): array
    {
        $momento = now()->format('YmdHi');
        $prefisso = $f->prefisso($scuola, $anno, $momento);
        $percorso = tempnam(sys_get_temp_dir(), 'sidi');
        try {
            $zip = new ZipArchive;
            if ($zip->open($percorso, ZipArchive::OVERWRITE) !== true) {
                throw new RuntimeException('Impossibile creare il file compresso.');
            }
            $zip->addFromString("##$prefisso.dat", '');
            foreach ($f->strutture as $nome => $s) {
                $zip->addFromString($prefisso.$nome, implode('', array_map(Flusso::riga(...), $s['righe'])));
            }
            $zip->close();
            $dati = file_get_contents($percorso);
        } finally {
            @unlink($percorso);
        }

        return ['nome' => ($f::archivio() ? $f::archivio()."_{$scuola}_$momento" : $prefisso).'.zip', 'dati' => $dati];
    }
}
