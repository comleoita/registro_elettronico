<?php

namespace App\Services\Importa;

/** Un contenuto trovato nell'altro sito durante l'analisi. Il testo può mancare: si legge dopo, con Fonte::leggi(). */
class Voce
{
    /**
     * @param  string  $origine  chiave stabile e unica nel sito di partenza, per esempio "post-123" o il percorso
     * @param  string  $tipo  uno dei tipi di config/sito.php
     * @param  ?string  $data  aaaa-mm-gg, con l'ora facoltativa
     * @param  array<string, mixed>  $dati  quello che serve a leggi(); può contenere anche il testo già ricevuto
     */
    public function __construct(public string $origine, public string $tipo, public string $titolo, public string $url, public ?string $data = null, public array $dati = []) {}
}
