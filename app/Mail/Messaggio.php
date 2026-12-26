<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;

/** Email del registro: titolo, poche righe e un collegamento. Mai voti o dati riservati. */
class Messaggio extends Mailable
{
    /** @param string[] $righe */
    public function __construct(public string $titolo, public array $righe = [], public ?string $collegamento = null, public string $pulsante = 'Apri il registro', public string $motivo = 'Ricevi questo messaggio perché hai scelto gli avvisi per email. Puoi cambiare la scelta dal tuo profilo.') {}

    public function build(): self
    {
        return $this->subject($this->titolo)->view('email.messaggio')->text('email.messaggio-testo');
    }
}
