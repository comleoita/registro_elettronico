<?php

namespace App\Services\Importa;

/** Esito di un passo dell'analisi: le voci trovate e da dove riprendere (null: finita). */
class Passo
{
    /** @param list<Voce> $voci */
    public function __construct(public array $voci, public ?array $cursore) {}
}
