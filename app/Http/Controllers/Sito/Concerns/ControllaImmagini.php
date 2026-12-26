<?php

namespace App\Http\Controllers\Sito\Concerns;

use Illuminate\Validation\ValidationException;

trait ControllaImmagini
{
    /** Ogni immagine nel testo ha bisogno di una descrizione (Linee guida AGID sull'accessibilità). */
    protected function controllaImmagini(array $testi): void
    {
        foreach ($testi as $t) {
            preg_match_all('/<img\b[^>]*>/i', $t, $m);
            foreach ($m[0] as $img) {
                if (! preg_match('/\balt="[^"]*\S[^"]*"/i', $img)) {
                    throw ValidationException::withMessages(['testo' => 'Un\'immagine nel testo non ha la descrizione: selezionala, premi il pulsante dell\'immagine e scrivi che cosa mostra.']);
                }
            }
        }
    }
}
