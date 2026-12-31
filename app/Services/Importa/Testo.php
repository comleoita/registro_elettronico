<?php

namespace App\Services\Importa;

/** Un contenuto letto per intero dall'altro sito. L'HTML è quello originale: lo ripulisce Importatore. */
class Testo
{
    /**
     * @param  list<string>  $argomenti
     * @param  list<string>  $categorie  sezioni scelte da chi scriveva: in un giornalino corrispondono alle rubriche
     * @param  list<array{url: string, nome: ?string}>  $allegati
     * @param  ?string  $sezione  titolo della pagina che contiene questa, solo per il tipo "pagina"
     * @param  array<string, mixed>  $campi  altri campi del tipo, come in config/sito.php
     */
    public function __construct(
        public string $titolo,
        public string $html,
        public ?string $sommario = null,
        public ?string $data = null,
        public ?string $categoria = null,
        public array $argomenti = [],
        public ?string $copertina = null,
        public array $allegati = [],
        public ?string $sezione = null,
        public ?string $inizio = null,
        public ?string $fine = null,
        public array $campi = [],
        public array $categorie = [],
    ) {}
}
