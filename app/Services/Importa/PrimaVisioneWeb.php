<?php

namespace App\Services\Importa;

use App\Services\RispostaWeb;
use Dom\Element;
use Dom\HTMLDocument;
use RuntimeException;

/**
 * Siti realizzati con Prima Visione Web. Non hanno un'esportazione né servizi pubblici: si leggono la mappa del sito,
 * gli archivi mensili delle notizie e le singole pagine.
 */
class PrimaVisioneWeb extends Fonte
{
    public const CHIAVE = 'primavisione';

    public const NOME = 'Prima Visione Web';

    /** Pagine da elencare per volta. */
    private const PEZZO = 200;

    /** L'archivio delle informazioni contiene le pagine del sito, quello delle news le notizie. */
    private const ARCHIVI = ['archivio-news' => 'notizia', 'archivio-info' => 'pagina'];

    public static function riconosce(RispostaWeb $home): int
    {
        $s = $home->testo();

        return match (true) {
            (bool) preg_match('/<meta[^>]+name="pvw-sede_codice"/i', $s) => 100,
            str_contains($s, '/pvw2/css/') || str_contains($s, '/pvw2/app/') => 90,
            default => 0,
        };
    }

    /** Prima i mesi degli archivi, che dicono quali pagine sono notizie; poi le altre pagine della mappa. */
    public function analizza(array $cursore): Passo
    {
        if (! $cursore) {
            $mesi = [];
            foreach (array_keys(self::ARCHIVI) as $a) {
                $r = $this->prendi($a);
                foreach ($r->ok() ? Html::documento($r->testo())->querySelectorAll('.menu-laterale a[href*="date="]') : [] as $e) {
                    // Accanto al mese c'è il numero delle notizie: i mesi vuoti si saltano.
                    if (preg_match("#/$a\?date=(\d{4}-\d{2})$#", (string) $e->getAttribute('href'), $m) && (int) Html::piano($e->querySelector('.badge')?->textContent) > 0) {
                        $mesi[] = [$a, $m[1]];
                    }
                }
            }

            // Le pagine aperte dal menu restano pagine, anche se la scuola le ha annunciate fra le notizie.
            $menu = [];
            foreach (Html::documento($this->pagina('')->testo())->querySelectorAll('[data-element="menu"] > li') as $li) {
                $voce = Html::piano($li->querySelector('a')?->textContent);
                foreach ($li->querySelectorAll('a[href^="/pagine/"]') as $e) {
                    $menu[(string) parse_url((string) $e->getAttribute('href'), PHP_URL_PATH)] ??= $voce;
                }
            }

            return new Passo([], ['mesi' => $mesi, 'da' => 0, 'menu' => $menu]);
        }
        if ($cursore['mesi']) {
            $mappa = $this->mappa();
            $voci = [];
            foreach (array_splice($cursore['mesi'], 0, 6) as [$archivio, $mese]) {
                array_push($voci, ...$this->mese($archivio, $mese, $mappa, $cursore['menu']));
            }

            return new Passo($voci, $cursore);
        }
        $pagine = array_slice($tutte = $this->mappa(), $cursore['da'], self::PEZZO, true);
        $voci = [];
        foreach ($pagine as $percorso => $data) {
            // Le notizie già trovate negli archivi hanno la stessa origine: chi salva tiene la prima.
            $voci[] = new Voce($percorso, 'pagina', self::titoloDa($percorso), $this->base.$percorso, $data);
        }
        $da = $cursore['da'] + self::PEZZO;

        return new Passo($voci, $da < count($tutte) ? ['da' => $da] + $cursore : null);
    }

    /** @return array<string, ?string> percorso => ultima modifica */
    private function mappa(): array
    {
        $r = $this->pagina('sitemap.xml');
        preg_match_all('#<url>\s*<loc>([^<]+)</loc>(?:\s*<lastmod>([^<]*)</lastmod>)?#', $r->testo(), $m, PREG_SET_ORDER);
        $pagine = [];
        foreach ($m as $x) {
            $p = (string) parse_url(html_entity_decode($x[1], ENT_QUOTES | ENT_XML1), PHP_URL_PATH);
            if (str_starts_with($p, '/pagine/')) {
                $pagine[$p] = preg_match('/^\d{4}-\d{2}-\d{2}/', $x[2] ?? '', $d) ? $d[0] : null;
            }
        }

        return $pagine;
    }

    /** @return list<Voce> */
    private function mese(string $archivio, string $mese, array $mappa, array $menu): array
    {
        $r = $this->prendi("$archivio?date=$mese");
        $voci = [];
        foreach ($r->ok() ? Html::documento($r->testo())->querySelectorAll('#maincontent .media') : [] as $e) {
            $a = $e->querySelector('.media-body a[href^="/pagine/"]');
            if (! $a) {
                continue;
            }
            $p = (string) parse_url((string) $a->getAttribute('href'), PHP_URL_PATH);
            // L'elenco dice solo il mese. L'ultima modifica vale come data se cade in quel mese, altrimenti si usa il primo giorno.
            $data = str_starts_with((string) ($mappa[$p] ?? ''), $mese) ? $mappa[$p] : "$mese-01";
            // Senza immagine il sito ne mette una generica, uguale per tutte: non si copia.
            $img = $e->querySelector('img');
            $src = trim((string) $img?->getAttribute('src'));
            $src = str_contains($src, '/pvw2/img/') ? '' : $src;
            $nelMenu = $menu[$p] ?? null;
            $voci[] = new Voce($p, $nelMenu ? 'pagina' : self::ARCHIVI[$archivio], Html::piano($a->textContent) ?: self::titoloDa($p), $this->base.$p, $data, array_filter(['copertina' => $src, 'copertina_alt' => $src ? $img->getAttribute('alt') : null, 'menu' => $nelMenu]));
        }

        return $voci;
    }

    public function leggi(Voce $voce): Testo
    {
        $doc = Html::documento($this->pagina($voce->url)->testo());
        $zona = $doc->querySelector('#maincontent .contenuto-sito') ?? throw new RuntimeException('La pagina non ha un testo riconoscibile.');
        $corpo = $zona->querySelector('.pagina') ?? $zona;
        $h1 = $zona->querySelector('h1');
        $titolo = Html::piano($h1?->textContent) ?: $voce->titolo;
        $allegati = $this->allegati($zona);
        $sezione = $voce->tipo === 'pagina' ? $this->sezione($doc, $voce) : null;
        foreach ($corpo->querySelectorAll('h1, h6, .box-allegato-new, [data-element="topic-list"], [data-element="metadata"], .menu-laterale') as $e) {
            if (strtolower($e->localName) !== 'h6' || Html::piano($e->textContent) === 'Allegati') {
                $e->remove();
            }
        }

        return new Testo($titolo, $corpo->innerHTML, data: $voce->data, categoria: $voce->tipo === 'notizia' ? 'Notizie' : null, copertina: $voce->dati['copertina'] ?? null, allegati: $allegati, sezione: $sezione);
    }

    /** @return list<array{url: string, nome: ?string}> */
    private function allegati(Element $zona): array
    {
        $allegati = [];
        foreach ($zona->querySelectorAll('.box-allegato-new') as $e) {
            $a = $e->querySelector('a[href*="downloadFile"]') ?? $e->querySelector('a[href*="viewFile"]') ?? $e->querySelector('a[href]');
            if ($a && ($url = Html::assoluto((string) $a->getAttribute('href'), $this->base.'/'))) {
                $allegati[$url] = ['url' => $url, 'nome' => Html::piano($e->querySelector('.box-allegato-titolo')?->textContent) ?: null];
            }
        }

        return array_values($allegati);
    }

    /** La voce che precede la pagina nelle briciole; quelle fuori da ogni menu stanno insieme. */
    private function sezione(HTMLDocument $doc, Voce $voce): ?string
    {
        $briciole = $doc->querySelectorAll('ol.breadcrumb .breadcrumb-item');
        $madre = $briciole->length > 2 ? $briciole->item($briciole->length - 2)->querySelector('a') : null;
        if ($madre && ! str_starts_with((string) $madre->getAttribute('href'), '/archivio-')) {
            return Html::piano($madre->textContent) ?: null;
        }

        return ($voce->dati['menu'] ?? null) ?: 'Altre informazioni';
    }

    public function eFile(string $url): bool
    {
        return parent::eFile($url) || (bool) preg_match('#/tools\.php\?(?:.*&)?act=(viewFile|downloadFile)&#', $url);
    }

    private static function titoloDa(string $percorso): string
    {
        return ucfirst(trim(str_replace('-', ' ', basename($percorso)))) ?: 'Pagina';
    }
}
