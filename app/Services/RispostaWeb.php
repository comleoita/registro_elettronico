<?php

namespace App\Services;

use App\Services\Importa\Html;

/** Quello che un altro sito ha risposto: il contenuto è sempre da controllare. */
class RispostaWeb
{
    /** @param array<string, string> $intestazioni nomi in minuscolo */
    public function __construct(public readonly string $url, public readonly int $stato, public readonly string $corpo, public readonly array $intestazioni = []) {}

    public function ok(): bool
    {
        return $this->stato >= 200 && $this->stato < 300;
    }

    public function intestazione(string $nome): string
    {
        return $this->intestazioni[strtolower($nome)] ?? '';
    }

    public function json(): mixed
    {
        return json_decode($this->corpo, true);
    }

    /** Testo sempre in UTF-8, anche se la pagina mescola le codifiche. */
    public function testo(): string
    {
        return Html::utf8($this->corpo, $this->intestazione('content-type'));
    }
}
