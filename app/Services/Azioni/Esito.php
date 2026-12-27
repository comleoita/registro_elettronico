<?php

namespace App\Services\Azioni;

use Illuminate\Database\Eloquent\Model;

/** Risultato di un'azione riuscita: le pagine ne fanno un rinvio con messaggio, le API una risposta JSON. */
final class Esito
{
    /** @param string[] $avvisi */
    public function __construct(public readonly string $messaggio, public readonly ?string $rotta = null, public readonly mixed $parametri = [], public readonly array $avvisi = []) {}

    /** Riuscita solo in parte: gli avvisi dicono che cosa non è andato. */
    public function conAvvisi(string|array $avvisi): self
    {
        return new self($this->messaggio, $this->rotta, $this->parametri, (array) $avvisi);
    }

    /** Numero dell'oggetto creato o modificato, se l'azione ne ha uno. */
    public function id(): ?int
    {
        return $this->parametri instanceof Model ? $this->parametri->getKey() : null;
    }
}
