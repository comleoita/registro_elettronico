<?php

namespace App\Services;

use App\Models\Sito\Contenuto;
use DOMDocument;
use DOMElement;
use DOMXPath;

/**
 * Cerca nei contenuti in linea ciò che dipende da chi scrive: descrizioni delle immagini, testo dei collegamenti,
 * ordine dei titoli e intestazioni delle tabelle (WCAG 2.1, livello AA).
 */
class AccessibilitaSito
{
    private const VAGHI = ['qui', 'clicca qui', 'cliccare qui', 'clicca', 'premi qui', 'vai', 'link', 'a questo link', 'questo link', 'leggi', 'leggi tutto', 'continua', 'scarica', 'apri', 'altro'];

    /** @return list<array{contenuto: Contenuto, problemi: list<string>}> */
    public function controlla(): array
    {
        $x = [];
        foreach (Contenuto::query()->inLinea()->with(['copertina', 'galleria'])->orderBy('titolo')->lazy(200) as $c) {
            if ($p = $this->problemi($c)) {
                $x[] = ['contenuto' => $c, 'problemi' => $p];
            }
        }

        return $x;
    }

    /** @return list<string> */
    public function problemi(Contenuto $c): array
    {
        $x = [];
        foreach (collect([$c->copertina])->concat($c->galleria)->filter() as $f) {
            if (self::descrizioneVuota($f->descrizione)) {
                $x[] = "La foto \"{$f->nome}\" non ha una descrizione che dica che cosa mostra.";
            }
        }
        // Nelle schede il testo sta sotto un titolo di secondo livello; notizie e pagine cominciano da lì.
        $x = [...$x, ...$this->testo((string) $c->testo, in_array($c->tipo, ['notizia', 'pagina'], true) ? 1 : 2)];
        foreach ($c->tipo('campi') ?? [] as $k => $campo) {
            if ($campo['tipo'] === 'editor') {
                $x = [...$x, ...$this->testo((string) $c->dato($k), 2)];
            }
        }

        return array_values(array_unique($x));
    }

    /** @return list<string> */
    public function testo(string $html, int $livello = 1): array
    {
        if (! preg_match('/<(img|a|h[2-6]|table)\b/i', $html)) {
            return [];
        }
        $dom = new DOMDocument;
        $prima = libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="utf-8"?><div>'.$html.'</div>');
        libxml_clear_errors();
        libxml_use_internal_errors($prima);
        $cerca = new DOMXPath($dom);
        $x = [];
        foreach ($cerca->query('//img') as $i) {
            if ($i instanceof DOMElement && self::descrizioneVuota($i->getAttribute('alt'))) {
                $x[] = 'Un\'immagine nel testo non ha una descrizione che dica che cosa mostra.';
            }
        }
        foreach ($cerca->query('//a[@href]') as $a) {
            $t = self::normale($a->textContent);
            if ($t === '' && $cerca->query('.//img', $a)->length === 0) {
                $x[] = 'C\'è un collegamento senza testo.';
            } elseif (in_array(mb_strtolower(trim($t, ' .:>»')), self::VAGHI, true)) {
                $x[] = "Il collegamento \"$t\" non dice dove porta: scrivi per esempio il nome della pagina o del documento.";
            }
        }
        foreach ($cerca->query('//h2|//h3|//h4|//h5|//h6') as $h) {
            $n = (int) substr($h->nodeName, 1);
            $t = self::normale($h->textContent);
            if ($t === '') {
                $x[] = 'C\'è un titolo vuoto: eliminalo.';

                continue;
            }
            if ($n > $livello + 1) {
                $x[] = "Il titolo \"$t\" salta un livello: usa \"".($livello === 1 ? 'Titolo' : 'Sottotitolo').'".';
            }
            $livello = $n;
        }
        foreach ($cerca->query('//table[count(.//tr) > 1][not(.//th)]') as $_) {
            $x[] = 'Una tabella non ha le intestazioni: nelle proprietà della riga scegli "Intestazione".';
        }

        return $x;
    }

    /** Vuota, oppure soltanto il nome del file. */
    private static function descrizioneVuota(?string $t): bool
    {
        $t = self::normale((string) $t);

        return $t === '' || preg_match('/\.(jpe?g|png|gif|webp|svg)$/i', $t) || preg_match('/^(img|dsc|dscn|pxl|foto|image|immagine|screenshot|whatsapp image)?[\s_\-\d().]*$/i', $t);
    }

    private static function normale(string $t): string
    {
        return trim(preg_replace('/[\s\x{A0}]+/u', ' ', $t));
    }
}
