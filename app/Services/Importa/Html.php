<?php

namespace App\Services\Importa;

use Dom\Element;
use Dom\HTMLDocument;
use GuzzleHttp\Psr7\Uri;
use GuzzleHttp\Psr7\UriResolver;
use Throwable;

/** Strumenti per leggere e semplificare l'HTML di altri siti. */
class Html
{
    /** Contenitori e abbellimenti: si toglie il segno e si tiene quello che contengono. */
    private const TOGLI_SEGNO = 'div,section,article,main,header,footer,aside,figure,figcaption,center,font,address,details,summary,dl,small,big,label,mark,abbr,cite,time,picture,tt,code,pre,button';

    private const VIA = 'script,style,noscript,form,input,select,textarea,nav,svg,canvas,template,object,embed,link,meta';

    public static function documento(string $html): HTMLDocument
    {
        return HTMLDocument::createFromString($html === '' ? '<p></p>' : $html, LIBXML_NOERROR, 'UTF-8');
    }

    /** Molti siti dichiarano UTF-8 ma contengono anche lettere accentate in Windows-1252: si convertono solo quelle. */
    public static function utf8(string $s, string $tipo = ''): string
    {
        $s = preg_replace('/^\xEF\xBB\xBF/', '', $s);
        if (mb_check_encoding($s, 'UTF-8')) {
            return $s;
        }

        return (string) preg_replace_callback('/((?:[\x00-\x7F]|[\xC2-\xDF][\x80-\xBF]|\xE0[\xA0-\xBF][\x80-\xBF]|[\xE1-\xEC\xEE\xEF][\x80-\xBF]{2}|\xED[\x80-\x9F][\x80-\xBF]|\xF0[\x90-\xBF][\x80-\xBF]{2}|[\xF1-\xF3][\x80-\xBF]{3}|\xF4[\x80-\x8F][\x80-\xBF]{2})++)|(.)/s',
            fn ($m) => isset($m[2]) ? mb_convert_encoding($m[2], 'UTF-8', 'Windows-1252') : $m[1], $s);
    }

    /** Testo leggibile, senza segni e su una riga. */
    public static function piano(?string $html): string
    {
        return trim((string) preg_replace('/[\s\x{A0}]+/u', ' ', html_entity_decode(strip_tags(str_replace('<', ' <', (string) $html)), ENT_QUOTES | ENT_HTML5)));
    }

    /** Indirizzo completo, oppure null se non è una pagina o un file del web. */
    public static function assoluto(string $url, string $pagina): ?string
    {
        $url = trim($url);
        if ($url === '' || $url[0] === '#' || preg_match('#^(?!https?:)[a-z][a-z0-9+.-]*:#i', $url)) {
            return null;
        }
        try {
            return (string) UriResolver::resolve(new Uri($pagina), new Uri(str_replace(' ', '%20', $url)));
        } catch (Throwable) {
            return null;
        }
    }

    /** Percorso con cui si confrontano gli indirizzi: senza dominio, "www", barra finale e ancora. */
    public static function percorso(string $url): string
    {
        $p = parse_url($url) ?: [];

        return (rtrim(rawurldecode($p['path'] ?? ''), '/') ?: '/').(isset($p['query']) ? '?'.$p['query'] : '');
    }

    /** I due indirizzi sono dello stesso sito, con o senza "www". */
    public static function stessoSito(string $a, string $b): bool
    {
        $h = fn ($u) => preg_replace('/^www\./', '', strtolower((string) parse_url($u, PHP_URL_HOST)));

        return $h($a) !== '' && $h($a) === $h($b);
    }

    /**
     * Riduce l'HTML agli elementi del nostro editor. Le funzioni ricevono l'indirizzo completo e restituiscono
     * quello nuovo; con null l'immagine si toglie e il collegamento resta com'è.
     *
     * @param  callable(string $url, string $alt): ?string  $immagine
     * @param  callable(string $url, string $testo): ?string  $collegamento
     */
    public static function semplifica(string $html, string $pagina, callable $immagine, callable $collegamento): string
    {
        $doc = self::documento('<!DOCTYPE html><body>'.$html.'</body>');
        $corpo = $doc->body;
        foreach (iterator_to_array($corpo->querySelectorAll('iframe,video,audio')) as $e) {
            $src = self::assoluto($e->getAttribute('src') ?: ($e->querySelector('source')?->getAttribute('src') ?? '') ?: ($e->getAttribute('data-src') ?? ''), $pagina);
            if ($src) {
                $p = $doc->createElement('p');
                $a = $doc->createElement('a');
                $a->setAttribute('href', $src);
                $a->textContent = $e->getAttribute('title') ?: 'Apri il contenuto multimediale';
                $p->append($a);
                $e->replaceWith($p);
            } else {
                $e->remove();
            }
        }
        foreach (iterator_to_array($corpo->querySelectorAll(self::VIA)) as $e) {
            $e->remove();
        }
        foreach (iterator_to_array($corpo->querySelectorAll('img')) as $e) {
            $src = self::assoluto(($e->getAttribute('data-src') ?: $e->getAttribute('data-lazy-src') ?: $e->getAttribute('src')) ?? '', $pagina);
            $nuovo = $src ? $immagine($src, trim((string) $e->getAttribute('alt'))) : null;
            if (! $nuovo) {
                $e->remove();

                continue;
            }
            $alt = trim((string) $e->getAttribute('alt'));
            foreach (iterator_to_array($e->attributes) as $x) {
                $e->removeAttribute($x->name);
            }
            $e->setAttribute('src', $nuovo);
            $e->setAttribute('alt', $alt);
        }
        foreach (iterator_to_array($corpo->querySelectorAll('a')) as $e) {
            $href = trim((string) $e->getAttribute('href'));
            foreach (iterator_to_array($e->attributes) as $x) {
                $e->removeAttribute($x->name);
            }
            if (preg_match('/^(mailto|tel):/i', $href)) {
                $e->setAttribute('href', $href);
            } elseif (($url = self::assoluto($href, $pagina)) && (trim($e->textContent) !== '' || $e->querySelector('img'))) {
                $e->setAttribute('href', $collegamento($url, trim($e->textContent)) ?? $url);
            } else {
                $e->replaceWith(...iterator_to_array($e->childNodes));
            }
        }
        foreach (['h1' => 'h2', 'h5' => 'h4', 'h6' => 'h4', 'dt' => 'p', 'dd' => 'p', 'ins' => 'u', 'del' => 's', 'strike' => 's'] as $da => $a) {
            foreach (iterator_to_array($corpo->querySelectorAll($da)) as $e) {
                $n = $doc->createElement($a);
                $n->append(...iterator_to_array($e->childNodes));
                $e->replaceWith($n);
            }
        }
        // Il testo scritto direttamente in un contenitore diventa un paragrafo.
        foreach (array_reverse(iterator_to_array($corpo->querySelectorAll(self::TOGLI_SEGNO))) as $e) {
            $figli = iterator_to_array($e->childNodes);
            $blocco = in_array(strtolower($e->localName), ['div', 'figcaption', 'address', 'summary', 'pre'], true);
            if ($blocco && trim($e->textContent) !== '' && ! $e->querySelector('p,ul,ol,table,h2,h3,h4,blockquote,hr,div') && ! self::dentro($e, ['p', 'li', 'td', 'th', 'a', 'h2', 'h3', 'h4'])) {
                $n = $doc->createElement('p');
                $n->append(...$figli);
                $e->replaceWith($n);
            } else {
                $e->replaceWith(...$figli);
            }
        }
        $pulito = (string) preg_replace(['#<!--.*?-->#s', '#<(p|h2|h3|h4|li|strong|em|span|b|i|u)>(?:\s|&nbsp;|\x{A0}|<br>)*</\1>#u'], '', $corpo->innerHTML);

        return trim((string) preg_replace('/\n\s*\n+/', "\n", $pulito));
    }

    /** @param list<string> $nomi */
    private static function dentro(Element $e, array $nomi): bool
    {
        for ($p = $e->parentElement; $p; $p = $p->parentElement) {
            if (in_array(strtolower($p->localName), $nomi, true)) {
                return true;
            }
        }

        return false;
    }
}
