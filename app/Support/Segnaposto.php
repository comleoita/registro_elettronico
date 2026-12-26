<?php

namespace App\Support;

use Illuminate\Support\HtmlString;

/** Sostituisce nei modelli i segnaposto fra parentesi quadre, ad esempio [classe]. */
class Segnaposto
{
    /** @param array<string, string|HtmlString|null> $valori testo semplice, oppure HtmlString per elenchi e paragrafi */
    public static function applica(string $modello, array $valori): string
    {
        $valori += ['anno_scolastico' => anno_corrente()?->nome, 'istituto' => impostazione('istituto_nome'), 'dirigente' => impostazione('istituto_dirigente'), 'oggi' => today()->format('d/m/Y')];
        foreach ($valori as $k => $v) {
            if ($v instanceof HtmlString) {
                // Un elenco non può stare dentro un paragrafo: se il segnaposto è da solo, sostituisce tutto il paragrafo.
                $modello = preg_replace_callback('#<p[^>]*>\s*(?:<(?:span|strong|em)[^>]*>)*\s*\['.$k.'\]\s*(?:</(?:span|strong|em)>)*\s*</p>#u', fn () => (string) $v, $modello);
            }
        }

        return TestoFormattato::pulisci(preg_replace_callback('/\[([a-z_]+)\]/', function ($m) use ($valori) {
            if (! array_key_exists($m[1], $valori)) {
                return $m[0];
            }

            return $valori[$m[1]] instanceof HtmlString ? (string) $valori[$m[1]] : e((string) $valori[$m[1]]);
        }, $modello)) ?? '';
    }
}
