<?php

namespace App\Services\Importa;

use DateTimeImmutable;
use DateTimeZone;
use Dom\Element;
use Dom\HTMLDocument;
use Throwable;

/** Legge una pagina HTML qualsiasi: titolo, testo principale, data, allegati, immagini e argomenti. */
class PaginaHtml
{
    /** Dove sta di solito il testo, dal segno più preciso al più generico. */
    private const CORPO = ['[itemprop="articleBody"]', '.com-content-article__body', '.article-description-nomove', '.wysiwig-text', '.entry-content', '.post-content', '.field--name-body', '.field-name-body', '.node__content', '.node .node-content', '.item-page', '.node .content', '#block-system-main .content', 'article', 'main', '[role="main"]', '#main-content', '#content', '.content'];

    /** La zona dell'articolo, più larga del testo: vi si cercano gli allegati. */
    private const ZONA = ['.item-page', '.node', 'main', '[role="main"]', '#main-content', '#content', 'article'];

    /** Quello che sta nel testo ma non ne fa parte. */
    private const VIA = 'script,style,noscript,nav,header,footer,aside,form,.breadcrumb,.breadcrumbs,[class*="breadcrumb"],.share,.sharedaddy,.social-share,.a2a_kit,.addtoany_share_save_container,[class*="share-buttons"],#comments,.comments,.comment-wrapper,.pager,.pagination,.pagenav,.article-info,.tags,.submitted,.node-submitted,.node__meta,.node-links,.node__links,.field-name-field-categoria,.print_html,.print_pdf,ul.links,.icons,.print-icon,.email-icon,.page-header,[itemprop="headline"],.attachmentsContainer,.field--name-field-tags,.field-name-field-tags,.field--type-file,.field-name-field-allegati,.field--name-field-allegati,.field-type-file';

    private const TITOLO = ['.item-page [itemprop="headline"]', 'h1[itemprop="headline"]', 'h2[itemprop="headline"]', '.item-page .page-header h1', '.item-page .page-header h2', '.item-page h2', 'h2.contentheading', '#page-title', 'h1.page-header', 'h1.page-title', 'h1.entry-title', 'main h1', '[role="main"] h1', '#content h1', 'article h1', '.page-header h2', 'h1'];

    private const TESTATA = ['[class*="header-title" i]', '[class*="site-title"]', '[class*="site-name"]', '[class*="brand"]', '[class*="logo" i]', '#header', '#logo', 'nav', 'footer'];

    private const FUORI_ZONA = ['nav', 'header', 'footer', 'aside', '.sidebar', '#sidebar', '#comments', '.comments'];

    /** Indirizzi di file da copiare, anche quelli dei componenti più usati per gli allegati. */
    private const FILE = '#\.(pdf|docx?|odt|xlsx?|ods|pptx?|odp|csv|rtf|txt|zip|p7m|ics|mp3)$|[?&]task=(download|doc_download)\b|[?&]option=com_attachments\b#i';

    private const MESI = ['gen' => 1, 'feb' => 2, 'mar' => 3, 'apr' => 4, 'mag' => 5, 'giu' => 6, 'lug' => 7, 'ago' => 8, 'set' => 9, 'ott' => 10, 'nov' => 11, 'dic' => 12];

    public readonly HTMLDocument $doc;

    /** Indirizzo rispetto al quale si leggono i collegamenti della pagina. */
    public readonly string $base;

    public function __construct(string $html, public readonly string $url)
    {
        $this->doc = Html::documento($html);
        $base = $this->doc->querySelector('base[href]')?->getAttribute('href');
        $this->base = ($base ? Html::assoluto($base, $url) : null) ?? $url;
    }

    public function meta(string $nome): string
    {
        return trim((string) $this->doc->querySelector('meta[property="'.$nome.'" i],meta[name="'.$nome.'" i]')?->getAttribute('content'));
    }

    public function canonico(): ?string
    {
        $c = $this->doc->querySelector('link[rel="canonical"]')?->getAttribute('href');
        $c = $c ? Html::assoluto($c, $this->base) : null;

        return $c && Html::stessoSito($c, $this->url) ? $c : null;
    }

    public function classi(): string
    {
        return (string) $this->doc->body?->getAttribute('class');
    }

    public function titolo(): string
    {
        foreach (self::TITOLO as $s) {
            foreach ($this->doc->querySelectorAll($s) as $e) {
                // In molti modelli il primo titolo è il nome della scuola, nella testata.
                if (! $this->dentro($e, self::TESTATA) && ($t = Html::piano($e->innerHTML)) !== '') {
                    return $t;
                }
            }
        }
        $t = $this->meta('og:title') ?: Html::piano($this->doc->querySelector('title')?->textContent);

        // "Titolo | Nome della scuola": resta la prima parte.
        return trim((string) (preg_split('/\s+[|–—-]\s+/u', $t)[0] ?? $t));
    }

    /** La pagina è un elenco di altri contenuti, non un contenuto. */
    public function elenco(): bool
    {
        if ($this->doc->querySelector('.item-page,.node--view-mode-full,.com-content-article')) {
            return false;
        }
        if ($this->doc->querySelectorAll('[itemprop="articleBody"]')->length >= 2 || $this->doc->querySelector('.com-content-category-blog,.com-content-category,.category-list,div.blog,div.blog-featured')) {
            return true;
        }

        return $this->doc->querySelectorAll('.node--view-mode-teaser,.node-teaser,.views-row')->length >= 2
            || $this->doc->querySelectorAll('main article,#content article')->length >= 3;
    }

    /** C'è un testo da importare. */
    public function haContenuto(): bool
    {
        $corpo = $this->corpo();

        // Di una pagina con il solo modulo, senza i campi, non resta niente.
        return mb_strlen(Html::piano($corpo)) >= 20 || str_contains($corpo, '<img') || $this->allegati('') !== [];
    }

    /** HTML originale del solo contenuto, con gli indirizzi completi. */
    public function corpo(): string
    {
        $titolo = $this->titolo();
        $pezzi = [];
        foreach ($this->elementi() as $e) {
            $copia = $e->cloneNode(true);
            foreach (iterator_to_array($copia->querySelectorAll(self::VIA)) as $x) {
                $x->remove();
            }
            foreach (iterator_to_array($copia->querySelectorAll('h1,h2')) as $x) {
                if (Html::piano($x->innerHTML) === $titolo) {
                    $x->remove();
                }
            }
            $pezzi[] = trim($copia->innerHTML);
        }

        return self::assoluti(implode("\n", array_filter($pezzi)), $this->base);
    }

    /** @return list<Element> */
    private function elementi(): array
    {
        foreach (self::CORPO as $s) {
            $trovati = [];
            foreach ($this->doc->querySelectorAll($s) as $e) {
                if (! array_filter($trovati, fn ($t) => $t->contains($e)) && ! $this->dentro($e, self::FUORI_ZONA)) {
                    $trovati[] = $e;
                }
            }
            if ($trovati) {
                return $trovati;
            }
        }

        return [];
    }

    public function data(?string $ripiego = null): ?string
    {
        $prove = [$this->meta('article:published_time')];
        foreach (['[itemprop="datePublished"]', '.article-info time', '.submitted time', '.submitted [content]', '.node-submitted time', '.node__meta time', '[property="dc:date dc:created"]', '.field--name-created', 'main time[datetime]', 'article time[datetime]'] as $s) {
            $e = $this->doc->querySelector($s);
            $prove[] = $e ? ($e->getAttribute('datetime') ?: $e->getAttribute('content') ?: $e->textContent) : '';
        }
        foreach ($this->doc->querySelectorAll('script[type="application/ld+json"]') as $s) {
            if (preg_match('/"datePublished"\s*:\s*"([^"]{8,40})"/', $s->textContent, $m)) {
                $prove[] = $m[1];
            }
        }
        foreach (['[data-element="metadata"]', '.article-info', '.submitted', '.node-submitted', '.node__submitted', '.create', '.published', '.entry-date'] as $s) {
            $prove[] = (string) $this->doc->querySelector($s)?->textContent;
        }
        foreach ($prove as $p) {
            if ($d = self::dataItaliana($p)) {
                return $d;
            }
        }

        return $ripiego;
    }

    /** Qualunque scrittura di una data, in "aaaa-mm-gg hh:mm:ss" ora italiana. */
    public static function dataItaliana(?string $s): ?string
    {
        $s = trim((string) preg_replace('/[\s\x{A0}]+/u', ' ', mb_scrub((string) $s)));
        $roma = new DateTimeZone('Europe/Rome');
        $ore = '(?:\D{0,6}(\d{1,2})[:.](\d{2}))?';
        try {
            if (preg_match('/\b\d{4}-\d{2}-\d{2}(?:[T ]\d{2}:\d{2}(?::\d{2}(?:\.\d+)?)?(?:Z|[+-]\d{2}:?\d{2})?)?/', $s, $m)) {
                $d = (new DateTimeImmutable($m[0], $roma))->setTimezone($roma);
            } elseif (preg_match('#\b(\d{1,2})[/.-](\d{1,2})[/.-](\d{4})\b'.$ore.'#', $s, $m)) {
                $d = self::giorno((int) $m[3], (int) $m[2], (int) $m[1], $m, $roma);
            } elseif (preg_match('/\b(\d{1,2})°? (gen|feb|mar|apr|mag|giu|lug|ago|set|ott|nov|dic)[a-z]*\.? (\d{4})\b'.$ore.'/iu', $s, $m)) {
                $d = self::giorno((int) $m[3], self::MESI[strtolower($m[2])], (int) $m[1], $m, $roma);
            } else {
                return null;
            }
        } catch (Throwable) {
            return null;
        }

        return $d && $d->format('Y') >= 1990 && $d->format('Y') <= (int) date('Y') + 3 ? $d->format('Y-m-d H:i:s') : null;
    }

    /** @param array<int, string> $m le ore, se ci sono, sono in posizione 4 e 5 */
    private static function giorno(int $anno, int $mese, int $giorno, array $m, DateTimeZone $zona): ?DateTimeImmutable
    {
        if (! checkdate($mese, $giorno, $anno)) {
            return null;
        }

        return (new DateTimeImmutable('now', $zona))->setDate($anno, $mese, $giorno)->setTime(min(23, (int) ($m[4] ?? 0)), min(59, (int) ($m[5] ?? 0)));
    }

    /**
     * I file dell'articolo che non sono già collegati nel testo dato.
     *
     * @return list<array{url: string, nome: ?string}>
     */
    public function allegati(string $testo): array
    {
        $zona = null;
        foreach (self::ZONA as $s) {
            if ($zona = $this->doc->querySelector($s)) {
                break;
            }
        }
        $gia = self::collegati($testo, $this->base);
        $trovati = [];
        foreach (($zona ?? $this->doc->body)?->querySelectorAll('a[href]') ?? [] as $a) {
            $url = Html::assoluto($a->getAttribute('href'), $this->base);
            // Le copie per la stampa della pagina stessa non sono allegati.
            if (! $url || ! self::file($url) || preg_match('#/(printpdf|print)/#', $url) || isset($gia[Html::percorso($url)]) || isset($trovati[Html::percorso($url)]) || $this->dentro($a, self::FUORI_ZONA)) {
                continue;
            }
            $trovati[Html::percorso($url)] = ['url' => $url, 'nome' => self::nomeFile(Html::piano($a->innerHTML), (string) $a->getAttribute('title'), $url)];
        }

        return array_slice(array_values($trovati), 0, 40);
    }

    public static function file(string $url): bool
    {
        $p = parse_url($url) ?: [];

        return (bool) preg_match(self::FILE, ($p['path'] ?? '').(isset($p['query']) ? '?'.$p['query'] : ''));
    }

    /** Un nome leggibile: il testo del collegamento, se dice qualcosa, altrimenti il nome del file. */
    public static function nomeFile(string $testo, string $titolo, string $url): string
    {
        foreach ([$testo, $titolo] as $t) {
            $t = trim((string) preg_replace('/\s*\(?\b\d+([.,]\d+)?\s*[KMG]i?B\b\)?/iu', '', $t));
            if (mb_strlen($t) > 2 && ! preg_match('/^(scarica|download|salva|stampa|apri|leggi|allegato|visualizza|file|pdf|clicca qui|qui)( (il )?(file|documento|allegato|pdf))?\.?$/iu', $t)) {
                return mb_substr(self::senzaEstensione($t), 0, 200);
            }
        }
        $nome = self::senzaEstensione(mb_scrub(rawurldecode(basename((string) parse_url($url, PHP_URL_PATH)))));

        return mb_substr($nome ?: 'Allegato', 0, 200);
    }

    /** "modulo_uscita.pdf" si legge meglio come "modulo uscita". */
    private static function senzaEstensione(string $nome): string
    {
        $senza = (string) preg_replace('/\.(pdf|docx?|odt|xlsx?|ods|pptx?|odp|csv|rtf|txt|zip|p7m|ics|mp3|php)$/i', '', $nome);

        return $senza === $nome ? $nome : trim((string) preg_replace('/_+/', ' ', $senza));
    }

    public function copertina(): ?string
    {
        $url = null;
        foreach (['.field--name-field-image img', '.field-name-field-image img', '.item-image img', '[itemprop="image"] img', 'img.wp-post-image'] as $s) {
            if ($img = $this->doc->querySelector($s)) {
                $grande = $img->closest('a[href]')?->getAttribute('href');
                $url = $grande && preg_match('/\.(jpe?g|png|gif|webp)(\?|$)/i', $grande) ? $grande : ($img->getAttribute('data-src') ?: $img->getAttribute('src'));
                break;
            }
        }
        $url = Html::assoluto((string) ($url ?: $this->meta('og:image')), $this->base);
        // Il logo ripetuto in ogni pagina non è una copertina.
        if (! $url || preg_match('/logo|placeholder|default[-_]?(image|share)|stemma/i', basename((string) parse_url($url, PHP_URL_PATH)))) {
            return null;
        }

        return self::immaginePiena($url);
    }

    /** Toglie il riferimento alle copie ridotte che alcuni siti generano. */
    public static function immaginePiena(string $url): string
    {
        return preg_match('#/files/styles/[^/]+/(public|private)/#', $url)
            ? (string) preg_replace(['#/files/styles/[^/]+/(public|private)/#', '#\?itok=[^&]*$#'], ['/files/', ''], $url)
            : $url;
    }

    /** @return list<string> */
    public function argomenti(): array
    {
        $nomi = [];
        foreach ($this->doc->querySelectorAll('[rel="tag"],.field--name-field-tags a,.field-name-field-tags a,.field--name-field-argomenti a,.field-name-field-categoria a,ul.tags a,.tags a,meta[property="article:tag"]') as $e) {
            $t = $e->localName === 'meta' ? trim((string) $e->getAttribute('content')) : Html::piano($e->innerHTML);
            if ($t !== '' && mb_strlen($t) <= 60) {
                $nomi[mb_strtolower($t)] = $t;
            }
        }

        return array_slice(array_values($nomi), 0, 10);
    }

    /** Il titolo della pagina che contiene questa, secondo le briciole. */
    public function sezione(): ?string
    {
        $voci = [];
        foreach ($this->doc->querySelectorAll('.breadcrumb li,.breadcrumbs li,nav[aria-label*="readcrumb"] li,.breadcrumb__item') as $li) {
            $t = trim(Html::piano($li->innerHTML), " /»>›\t");
            if ($t !== '' && ! preg_match('/^(sei qui|home( ?page)?|tu sei qui)\s*:?$/iu', $t)) {
                $voci[] = $t;
            }
        }
        if ($voci && end($voci) === $this->titolo()) {
            array_pop($voci);
        }

        return $voci ? mb_substr((string) end($voci), 0, 200) : null;
    }

    /** @return list<string> indirizzi completi di tutti i collegamenti */
    public function collegamenti(): array
    {
        $tutti = [];
        foreach ($this->doc->querySelectorAll('a[href]') as $a) {
            if ($url = Html::assoluto($a->getAttribute('href'), $this->base)) {
                $tutti[explode('#', $url)[0]] = true;
            }
        }

        return array_keys($tutti);
    }

    /** @return array<string, true> percorsi già collegati o mostrati dentro un pezzo di HTML */
    public static function collegati(string $html, string $pagina): array
    {
        $percorsi = [];
        foreach (Html::documento('<!DOCTYPE html><body>'.$html)->querySelectorAll('a[href],[src]') as $e) {
            if ($url = Html::assoluto($e->getAttribute('href') ?: (string) $e->getAttribute('src'), $pagina)) {
                $percorsi[Html::percorso($url)] = true;
            }
        }

        return $percorsi;
    }

    /** Completa gli indirizzi scritti a metà. */
    public static function assoluti(string $html, string $pagina): string
    {
        if (trim($html) === '') {
            return '';
        }
        $corpo = Html::documento('<!DOCTYPE html><body>'.$html)->body;
        // Programmi e modelli che alcuni componenti lasciano dentro il testo.
        foreach (iterator_to_array($corpo->querySelectorAll('script,style')) as $e) {
            $e->remove();
        }
        foreach (['href', 'src', 'data-src', 'data-lazy-src'] as $attributo) {
            foreach ($corpo->querySelectorAll('['.$attributo.']') as $e) {
                if ($url = Html::assoluto((string) $e->getAttribute($attributo), $pagina)) {
                    $e->setAttribute($attributo, $url);
                }
            }
        }

        return trim($corpo->innerHTML);
    }

    /** @param list<string> $selettori */
    private function dentro(Element $e, array $selettori): bool
    {
        return $e->closest(implode(',', $selettori)) !== null;
    }
}
