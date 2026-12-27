<?php

namespace App\Mail;

use App\Models\Protocollo\Registrazione;
use Illuminate\Mail\Mailable;

/** Email scritta da una persona e registrata al protocollo in uscita. */
class Lettera extends Mailable
{
    public function __construct(public Registrazione $r, public string $testo, private string $identificativo, private ?string $rispostaA = null) {}

    public function build(): self
    {
        $this->subject($this->r->oggetto)->view('email.lettera')->text('email.lettera-testo');
        // Il primo file è la copia in PDF di questo stesso testo: si spediscono solo gli allegati.
        foreach ($this->r->documenti->where('principale', false) as $d) {
            $this->attachData($d->contenuto(), $d->nome, ['mime' => $d->mime]);
        }

        return $this->withSymfonyMessage(function ($m) {
            $h = $m->getHeaders();
            $h->remove('Message-ID');
            $h->addIdHeader('Message-ID', $this->identificativo);
            if ($this->rispostaA) {
                $h->addTextHeader('In-Reply-To', "<{$this->rispostaA}>");
                $h->addTextHeader('References', "<{$this->rispostaA}>");
            }
        });
    }

    /** Versione senza formattazione, per chi legge la posta come solo testo. */
    public static function semplice(string $html): string
    {
        $t = preg_replace(['#<br\s*/?>#i', '#<li[^>]*>#i', '#</(p|h2|h3|h4|li|tr|table|blockquote|ul|ol)>#i', '#</t[dh]>#i'], ["\n", '- ', "\n", ' '], preg_replace('/\s+/u', ' ', $html));

        return trim(preg_replace("/\n\\s*\n\\s*/", "\n\n", html_entity_decode(strip_tags($t), ENT_QUOTES | ENT_HTML5)));
    }
}
