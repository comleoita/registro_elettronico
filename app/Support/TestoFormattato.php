<?php

namespace App\Support;

use Symfony\Component\HtmlSanitizer\HtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;
use Symfony\Component\HtmlSanitizer\Visitor\AttributeSanitizer\AttributeSanitizerInterface;

/** Testi scritti con l'editor: si conserva solo la formattazione utile a un documento, mai codice o contenuti esterni. */
class TestoFormattato
{
    private const ELEMENTI = ['p', 'br', 'strong', 'b', 'em', 'i', 'u', 's', 'sub', 'sup', 'span', 'ul', 'ol', 'li', 'h2', 'h3', 'h4', 'blockquote', 'hr', 'table', 'thead', 'tbody', 'tr', 'caption'];

    /** @var array<int, HtmlSanitizer> */
    private static array $filtri = [];

    /**
     * Le immagini sono solo quelle caricate qui: nei documenti quelle riservate ai loro lettori,
     * con $sito quelle del sito della scuola o dei minisiti. Mai quelle di altri siti, né scritte dentro il testo.
     */
    public static function pulisci(?string $testo, bool $sito = false): ?string
    {
        if ($testo === null || trim($testo) === '') {
            return null;
        }
        if (! preg_match('/<\/?[a-z][^>]*>/i', $testo)) {
            // Testo semplice: diventa un paragrafo per ogni riga vuota, conservando gli a capo.
            $paragrafi = preg_split('/\R{2,}/u', trim($testo));

            return implode("\n", array_map(fn ($p) => '<p>'.preg_replace('/\R/u', '<br>', e($p, false)).'</p>', $paragrafi));
        }
        // Delle immagini non ammesse resterebbe il segno vuoto.
        $html = trim(preg_replace('#<img(?![^>]*\ssrc=)[^>]*>#', '', self::filtro($sito)->sanitizeFor('div', $testo)));

        // Un titolo senza testo confonde chi naviga con il lettore di schermo.
        $html = preg_replace('#<(h[234])\b[^>]*>(?:\s|&nbsp;|&\#160;|\x{A0}|<br\s*/?>)*</\1>#iu', '', $html) ?? $html;

        return self::vuoto($html) && ! str_contains($html, '<img') ? null : $html;
    }

    public static function vuoto(?string $html): bool
    {
        return trim(str_replace("\u{A0}", ' ', html_entity_decode(strip_tags((string) $html), ENT_QUOTES | ENT_HTML5))) === '';
    }

    private static function filtro(bool $sito): HtmlSanitizer
    {
        if (isset(self::$filtri[(int) $sito])) {
            return self::$filtri[(int) $sito];
        }
        $c = (new HtmlSanitizerConfig)->withMaxInputLength(200000)->allowLinkSchemes(['http', 'https', 'mailto'])
            ->allowElement('a', ['href', 'title'])->forceAttribute('a', 'rel', 'noopener noreferrer');
        foreach (self::ELEMENTI as $e) {
            $c = $c->allowElement($e, ['style']);
        }
        foreach (['td', 'th'] as $e) {
            $c = $c->allowElement($e, ['style', 'colspan', 'rowspan', 'scope']);
        }
        foreach (['div', 'font', 'section', 'article'] as $e) {
            $c = $c->blockElement($e);
        }
        $c = $c->allowRelativeMedias()->allowMediaHosts([])->allowElement('img', ['src', 'alt', 'width', 'height'])->withAttributeSanitizer(self::immagini($sito));
        if ($sito) {
            $c = $c->allowRelativeLinks()->allowLinkSchemes(['http', 'https', 'mailto', 'tel'])->allowElement('a', ['href', 'title', 'class']);
        }

        return self::$filtri[(int) $sito] = new HtmlSanitizer($c->withAttributeSanitizer(self::stili()));
    }

    /** Solo immagini di questo registro, e collegamenti con l'aspetto di un pulsante. */
    private static function immagini(bool $sito): AttributeSanitizerInterface
    {
        return new class($sito) implements AttributeSanitizerInterface
        {
            public function __construct(private bool $sito) {}

            public function getSupportedElements(): ?array
            {
                return ['a', 'img'];
            }

            public function getSupportedAttributes(): ?array
            {
                return ['class', 'src'];
            }

            public function sanitizeAttribute(string $element, string $attribute, string $value, HtmlSanitizerConfig $config): ?string
            {
                if ($attribute === 'class') {
                    return in_array($value, ['btn btn-primary', 'btn btn-outline-primary'], true) ? $value : null;
                }

                // Il percorso davanti serve se il registro sta in una sottocartella; "//" e "\" porterebbero su un altro sito.
                $qui = $this->sito ? 'file/\d+/[^/?\#\\\\\s]+' : 'immagini-testo/[A-Za-z0-9]{40}';

                return preg_match("#^/?(?:[\w-][\w.-]*/)*$qui$#", $value) ? $value : null;
            }
        };
    }

    /** Degli stili si tengono solo allineamento, rientro, sottolineato e larghezza. */
    private static function stili(): AttributeSanitizerInterface
    {
        return new class implements AttributeSanitizerInterface
        {
            private const AMMESSI = [
                'text-align' => '/^(left|right|center|justify)$/',
                'text-decoration' => '/^(underline|line-through)$/',
                'padding-left' => '/^\d{1,3}px$/',
                'width' => '/^\d{1,3}(\.\d+)?%$/',
            ];

            public function getSupportedElements(): ?array
            {
                return null;
            }

            public function getSupportedAttributes(): ?array
            {
                return ['style'];
            }

            public function sanitizeAttribute(string $element, string $attribute, string $value, HtmlSanitizerConfig $config): ?string
            {
                $ok = [];
                foreach (explode(';', strtolower($value)) as $regola) {
                    [$nome, $v] = array_map('trim', explode(':', $regola.':', 2));
                    $v = rtrim($v, ': ');
                    if (isset(self::AMMESSI[$nome]) && preg_match(self::AMMESSI[$nome], $v)) {
                        $ok[] = "$nome: $v";
                    }
                }

                return $ok ? implode('; ', $ok) : null;
            }
        };
    }
}
