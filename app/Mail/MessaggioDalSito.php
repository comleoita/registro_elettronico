<?php

namespace App\Mail;

use App\Models\Sito\MessaggioContatto;
use App\Support\Collegamento;
use Illuminate\Mail\Mailable;

/** Contatto dal sito: rispondendo all'email si scrive direttamente al visitatore. */
class MessaggioDalSito extends Mailable
{
    public function __construct(public MessaggioContatto $m) {}

    public function build(): self
    {
        $m = $this->m;

        return $this->subject('Messaggio dal sito: '.$m->contatto->titolo)->replyTo($m->email, $m->nome)->view('email.messaggio')->text('email.messaggio-testo')->with([
            'titolo' => 'Messaggio dal sito: '.$m->contatto->titolo,
            'righe' => array_values(array_filter([
                "Da: {$m->nome}, {$m->email}", $m->telefono ? "Telefono: {$m->telefono}" : null, $m->argomento ? "Argomento: {$m->argomento}" : null,
                ...preg_split('/\R+/', $m->testo),
            ], 'filled')),
            'collegamento' => Collegamento::verso('messaggi-sito.mostra', $m), 'pulsante' => 'Apri nel registro',
            'motivo' => 'Ricevi questo messaggio perché sei fra i destinatari del modulo di contatto. Se rispondi, scrivi a chi lo ha inviato: la sua identità non è verificata.',
        ]);
    }
}
