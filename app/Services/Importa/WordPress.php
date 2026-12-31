<?php

namespace App\Services\Importa;

use App\Services\RispostaWeb;
use RuntimeException;

/**
 * WordPress: si usa l'interfaccia pubblica /wp-json/wp/v2. Se è chiusa si leggono le pagine pubbliche.
 * Riconosce anche i tipi del tema per le scuole di Designers Italia (design-scuole-wordpress-theme): di solito il
 * tema non li espone nell'interfaccia, quindi si prendono dalla mappa del sito.
 */
class WordPress extends DaPagine
{
    public const CHIAVE = 'wordpress';

    public const NOME = 'WordPress';

    /** Tipo di WordPress => nostro tipo. I nomi sono quelli registrati dal tema per le scuole. */
    private const TIPI = [
        'post' => 'notizia', 'page' => 'pagina', 'circolare' => 'documento', 'evento' => 'evento', 'servizio' => 'servizio', 'luogo' => 'luogo',
        'struttura' => 'struttura', 'documento' => 'documento', 'scheda_progetto' => 'progetto', 'scheda_didattica' => 'scheda', 'indirizzo' => 'percorso',
    ];

    /** Pagine di risultati lette al massimo per ogni tipo (100 voci ciascuna). */
    private const MAX_PAGINE_API = 200;

    public static function riconosce(RispostaWeb $home): int
    {
        $p = new PaginaHtml($home->testo(), $home->url);
        if (stripos($p->meta('generator'), 'WordPress') === 0 || $p->doc->querySelector('link[rel="https://api.w.org/"]') || str_contains($home->intestazione('link'), 'api.w.org')) {
            return 95;
        }
        foreach ($p->doc->querySelectorAll('script[src],link[href]') as $e) {
            $url = Html::assoluto($e->getAttribute('src') ?: (string) $e->getAttribute('href'), $p->base);
            if ($url && Html::stessoSito($url, $home->url) && preg_match('#/wp-(content/(themes|plugins)|includes)/#', $url)) {
                return 85;
            }
        }

        return 0;
    }

    public function analizza(array $cursore): Passo
    {
        return match ($cursore['fase'] ?? 'tipi') {
            'tipi' => $this->passoTipi(),
            'api' => $this->passoApi($cursore),
            default => $this->passoPagine($cursore),
        };
    }

    /** Quali raccolte offre il sito. */
    private function passoTipi(): Passo
    {
        foreach (['/wp-json', '?rest_route='] as $modo) {
            $r = $this->tenta($this->indirizzo($modo, 'types'));
            $tipi = $r?->ok() ? $this->json($r) : null;
            if (! is_array($tipi) || ! isset($tipi['post']) && ! isset($tipi['page'])) {
                continue;
            }
            $code = [];
            foreach (self::TIPI as $nome => $nostro) {
                $base = $tipi[$nome]['rest_base'] ?? null;
                if (is_string($base) && preg_match('/^[a-z0-9_-]{1,60}$/i', $base)) {
                    $code[] = [$nome, $base];
                }
            }
            if ($code) {
                return new Passo([], ['fase' => 'api', 'modo' => $modo, 'code' => $code, 'n' => 1, 'lette' => 0, 'mancanti' => $this->mancanti(array_column($code, 0))]);
            }
        }

        return new Passo([], ['fase' => 'robots']);
    }

    /**
     * I tipi del tema per le scuole che l'interfaccia non offre: solo se il sito usa quel tema.
     *
     * @param  list<string>  $offerti
     * @return list<string>
     */
    private function mancanti(array $offerti): array
    {
        $altri = array_values(array_diff(array_keys(self::TIPI), ['post', 'page'], $offerti));
        if (array_diff($offerti, ['post', 'page'])) {
            return $altri;
        }
        $home = $this->tenta($this->base.'/');

        return $home?->ok() && preg_match('#/themes/design-scuole#i', $home->corpo) ? $altri : [];
    }

    /** Una pagina di risultati per passo. */
    private function passoApi(array $c): Passo
    {
        [$nome, $base] = $c['code'][0];
        $r = $this->prendi($this->indirizzo($c['modo'], $base, ['per_page' => 100, 'page' => $c['n'], '_fields' => 'id,date,date_gmt,link,title,slug']));
        $this->riprovabile($r);
        $elenco = $r->ok() ? $this->json($r) : null;
        if (! is_array($elenco) || ! array_is_list($elenco)) {
            // Oltre l'ultima pagina WordPress risponde 400: non è un errore.
            if (! ($r->stato === 400 && $c['n'] > 1) && ! $c['lette']) {
                return new Passo([], ['fase' => 'robots']);
            }
            $elenco = [];
        }
        $voci = [];
        foreach ($elenco as $x) {
            $id = (int) ($x['id'] ?? 0);
            $url = (string) ($x['link'] ?? '');
            if (! $id || ! $this->nostro($url)) {
                continue;
            }
            $titolo = Html::piano($x['title']['rendered'] ?? '') ?: 'Senza titolo';
            $voci[] = new Voce("wp-$nome-$id", self::TIPI[$nome], mb_scrub($titolo), $url, $this->dataApi($x), ['via' => 'api', 'modo' => $c['modo'], 'base' => $base, 'nome' => $nome, 'id' => $id]);
        }
        $c['lette'] += count($voci);
        $totale = (int) $r->intestazione('x-wp-totalpages');
        $altra = $totale ? $c['n'] < $totale : count($elenco) === 100;
        if ($elenco && $altra && $c['n'] < self::MAX_PAGINE_API) {
            $c['n']++;
        } else {
            array_shift($c['code']);
            $c['n'] = 1;
        }
        if ($c['code']) {
            return new Passo($voci, $c);
        }

        return new Passo($voci, $c['mancanti'] ? ['fase' => 'robots', 'solo' => $c['mancanti'], 'giro' => false] : null);
    }

    public function leggi(Voce $voce): Testo
    {
        if (($voce->dati['via'] ?? '') !== 'api') {
            return parent::leggi($voce);
        }
        ['modo' => $modo, 'base' => $base, 'nome' => $nome, 'id' => $id] = $voce->dati;
        $r = $this->prendi($this->indirizzo($modo, $base.'/'.(int) $id, ['_embed' => '1']));
        $x = $r->ok() ? $this->json($r) : null;
        if (! isset($x['id'])) {
            throw new RuntimeException($r->stato === 404 ? 'La pagina non esiste più nel sito di partenza.' : 'Il sito di partenza non ha dato il contenuto.');
        }
        if (! empty($x['content']['protected'])) {
            throw new RuntimeException('Il contenuto è protetto da password.');
        }
        $html = PaginaHtml::assoluti((string) ($x['content']['rendered'] ?? ''), $voce->url);
        $allegati = [];
        $copertina = $x['_embedded']['wp:featuredmedia'][0]['source_url'] ?? null;

        // Nei tipi del tema per le scuole gran parte del contenuto e gli allegati sono solo nella pagina.
        if (! in_array($nome, ['post', 'page'], true) || Html::piano($html) === '' && ! str_contains($html, '<img')) {
            $pagina = $this->tenta($voce->url);
            if ($pagina?->ok()) {
                $p = new PaginaHtml($pagina->testo(), $pagina->url);
                $html = Html::piano($html) !== '' ? $html : $p->corpo();
                $allegati = $p->allegati($html);
                $copertina ??= self::TIPI[$nome] === 'documento' ? null : $p->copertina();
            }
        }
        $allegati = $this->media($modo, (int) $id, $html, $voce->url, $allegati);

        $argomenti = $categorie = [];
        foreach ($x['_embedded']['wp:term'] ?? [] as $gruppo) {
            foreach (is_array($gruppo) ? $gruppo : [] as $t) {
                $n = Html::piano($t['name'] ?? '');
                if ($n !== '' && ! in_array(mb_strtolower($n), ['uncategorized', 'senza categoria'], true)) {
                    $argomenti[mb_strtolower($n)] = $n;
                    if (($t['taxonomy'] ?? '') === 'category') {
                        $categorie[] = $n;
                    }
                }
            }
        }
        if ($nome === 'circolare') {
            $argomenti['circolare'] ??= 'Circolare';
        }
        $madre = $x['_embedded']['up'][0]['title']['rendered'] ?? null;

        return new Testo(
            titolo: Html::piano($x['title']['rendered'] ?? '') ?: $voce->titolo,
            html: $html,
            sommario: mb_substr(trim((string) preg_replace('/\s*(\[(…|\.\.\.|&hellip;)\]|…)\s*$/u', '…', Html::piano($x['excerpt']['rendered'] ?? ''))), 0, 500) ?: null,
            data: $this->dataApi($x) ?? $voce->data,
            argomenti: array_slice(array_values($argomenti), 0, 10),
            copertina: is_string($copertina) ? Html::assoluto($copertina, $voce->url) : null,
            allegati: $allegati,
            sezione: $nome === 'page' && is_string($madre) ? (Html::piano($madre) ?: null) : null,
            categorie: $categorie,
        );
    }

    /**
     * Aggiunge i documenti caricati insieme al contenuto e non collegati nel testo.
     *
     * @param  list<array{url: string, nome: ?string}>  $allegati
     * @return list<array{url: string, nome: ?string}>
     */
    private function media(string $modo, int $id, string $html, string $pagina, array $allegati): array
    {
        $r = $this->tenta($this->indirizzo($modo, 'media', ['parent' => $id, 'per_page' => 50, '_fields' => 'source_url,title,mime_type']));
        $elenco = $r?->ok() ? $this->json($r) : null;
        $gia = PaginaHtml::collegati($html, $pagina);
        foreach ($allegati as $a) {
            $gia[Html::percorso($a['url'])] = true;
        }
        foreach (is_array($elenco) && array_is_list($elenco) ? $elenco : [] as $m) {
            $url = Html::assoluto((string) ($m['source_url'] ?? ''), $pagina);
            if (! $url || str_starts_with((string) ($m['mime_type'] ?? ''), 'image/') || isset($gia[Html::percorso($url)])) {
                continue;
            }
            $gia[Html::percorso($url)] = true;
            $allegati[] = ['url' => $url, 'nome' => PaginaHtml::nomeFile(Html::piano($m['title']['rendered'] ?? ''), '', $url)];
        }

        return $allegati;
    }

    /** @param array<string, mixed> $query */
    private function indirizzo(string $modo, string $risorsa, array $query = []): string
    {
        $url = $modo === '?rest_route=' ? $this->base.'/?rest_route=/wp/v2/'.$risorsa : $this->base.'/wp-json/wp/v2/'.$risorsa;

        return $query ? $url.(str_contains($url, '?') ? '&' : '?').http_build_query($query) : $url;
    }

    /** Alcuni siti scrivono avvisi prima dei dati. */
    private function json(RispostaWeb $r): mixed
    {
        $t = $r->testo();
        $dati = json_decode($t, true);
        if ($dati === null && preg_match('/^[\[{]/m', $t, $m, PREG_OFFSET_CAPTURE)) {
            $dati = json_decode(substr($t, $m[0][1]), true);
        }

        return $dati;
    }

    /** @param array<string, mixed> $x */
    private function dataApi(array $x): ?string
    {
        return PaginaHtml::dataItaliana(! empty($x['date_gmt']) ? $x['date_gmt'].'Z' : ($x['date'] ?? null));
    }

    protected function parametri(): array
    {
        return ['p' => '\d{1,9}', 'page_id' => '\d{1,9}', 'paged' => '[1-9]|[1-4]\d'];
    }

    protected function mappe(): array
    {
        return ['/wp-sitemap.xml', '/sitemap_index.xml', '/sitemap.xml'];
    }

    /** Dal nome del file di mappa: "wp-sitemap-posts-circolare-1.xml" o "circolare-sitemap.xml". */
    private function tipoWordPress(string $mappa): ?string
    {
        return preg_match('#/(?:wp-sitemap-posts-([a-z_]+)-\d+|([a-z_]+)-sitemap\d*)\.xml#i', $mappa, $m) ? strtolower(($m[1] ?? '') ?: $m[2]) : null;
    }

    protected function mappaUtile(string $url, array $cursore): bool
    {
        return isset($cursore['solo']) ? in_array($this->tipoWordPress($url), $cursore['solo'], true) : parent::mappaUtile($url, $cursore);
    }

    protected function tipoDaMappa(string $mappa): ?string
    {
        return self::TIPI[$this->tipoWordPress($mappa) ?? ''] ?? null;
    }
}
