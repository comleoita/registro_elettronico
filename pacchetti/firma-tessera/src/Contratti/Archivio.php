<?php

namespace FirmaTessera\Contratti;

/** Dove si conservano i documenti. Per usarne uno proprio basta registrarlo nel contenitore di Laravel. */
interface Archivio
{
    /** @return string percorso con cui rileggere il file */
    public function scrivi(string $contenuto): string;

    /** Deve fallire se il contenuto non corrisponde all'impronta. */
    public function leggi(string $percorso, string $sha256): string;
}
