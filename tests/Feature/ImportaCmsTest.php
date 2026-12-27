<?php

namespace Tests\Feature;

use App\Services\Importa\DaPagine;
use App\Services\Importa\Drupal;
use App\Services\Importa\Fonte;
use App\Services\Importa\Html;
use App\Services\Importa\Joomla;
use App\Services\Importa\Mappa;
use App\Services\Importa\PaginaHtml;
use App\Services\Importa\Voce;
use App\Services\Importa\WordPress;
use App\Services\RispostaWeb;
use RuntimeException;
use Tests\Support\WebFinto;
use Tests\TestCase;

/** Lettura di siti WordPress, Drupal e Joomla: pagine inventate, nessuna richiesta esce davvero. */
class ImportaCmsTest extends TestCase
{
    private const B = 'https://scuola.example';

    /** @return array{list<Voce>, int} voci trovate e passi fatti; il cursore passa sempre da JSON come nel motore */
    private function analisi(Fonte $fonte): array
    {
        $cursore = [];
        $voci = [];
        for ($passi = 1; $passi <= 300; $passi++) {
            $passo = $fonte->analizza($cursore);
            array_push($voci, ...$passo->voci);
            if ($passo->cursore === null) {
                $origini = array_map(fn ($v) => $v->origine, $voci);
                $this->assertSame($origini, array_values(array_unique($origini)), 'Voci doppie');

                return [$voci, $passi];
            }
            $json = json_encode($passo->cursore, JSON_THROW_ON_ERROR);
            $this->assertLessThan(100_000, strlen($json), 'Cursore troppo grande');
            $cursore = json_decode($json, true);
        }
        $this->fail('L\'analisi non finisce mai.');
    }

    /** @param list<Voce> $voci @return array<string, Voce> */
    private function perTitolo(array $voci): array
    {
        return array_column(array_map(fn ($v) => [$v->titolo, $v], $voci), 1, 0);
    }

    private function home(string $testa = '', string $corpo = '<p>Benvenuti</p>', array $intestazioni = []): RispostaWeb
    {
        return new RispostaWeb(self::B.'/', 200, "<!DOCTYPE html><html><head>$testa</head><body>$corpo</body></html>", $intestazioni + ['content-type' => 'text/html']);
    }

    private function html(string $corpo, string $testa = '', string $classi = ''): string
    {
        return "<!DOCTYPE html><html><head><title>Pagina | Scuola</title>$testa</head><body class=\"$classi\"><header><a href=\"/\">Scuola</a></header><nav><a href=\"/menu-finto.pdf\">Menu</a></nav><main>$corpo</main><footer><a href=\"/piede.pdf\">Piede</a></footer></body></html>";
    }

    private function mappa(array $indirizzi, string $radice = 'urlset'): string
    {
        $figlio = $radice === 'urlset' ? 'url' : 'sitemap';
        $voci = implode('', array_map(fn ($u) => "<$figlio><loc>".htmlspecialchars($u)."</loc><lastmod>2024-03-05T10:00:00+00:00</lastmod></$figlio>", $indirizzi));

        return "<?xml version=\"1.0\" encoding=\"UTF-8\"?><$radice xmlns=\"http://www.sitemaps.org/schemas/sitemap/0.9\">$voci</$radice>";
    }

    public function test_riconosce_solo_i_segni_certi(): void
    {
        $chi = fn (RispostaWeb $r) => [WordPress::riconosce($r), Drupal::riconosce($r), Joomla::riconosce($r)];

        $this->assertSame([0, 0, 0], $chi($this->home('', '<p>Corso su WordPress, Drupal e Joomla: wp-content, Drupal.settings, com_content, /sites/default/files</p><a href="https://altro.example/wp-content/x.png">fuori</a>')));
        $this->assertSame([95, 0, 0], $chi($this->home('<meta name="generator" content="WordPress 6.5">')));
        $this->assertSame([95, 0, 0], $chi($this->home('<link rel="https://api.w.org/" href="'.self::B.'/wp-json/">')));
        $this->assertSame([85, 0, 0], $chi($this->home('<link rel="stylesheet" href="/wp-content/themes/x/stile.css">')));
        $this->assertSame([0, 95, 0], $chi($this->home('<meta name="Generator" content="Drupal 10 (https://www.drupal.org)">')));
        $this->assertSame([0, 90, 0], $chi($this->home('<script>jQuery.extend(Drupal.settings, {});</script>')));
        $this->assertSame([0, 80, 0], $chi($this->home('', '<p>x</p><script src="/sites/default/files/js/a.js"></script>')));
        $this->assertSame([0, 0, 95], $chi($this->home('<meta name="generator" content="Joomla! - Open Source Content Management">')));
        $this->assertSame([0, 0, 85], $chi($this->home('<script src="/media/jui/js/jquery.min.js"></script>')));
        $this->assertSame([0, 0, 75], $chi($this->home('', '<a href="index.php?option=com_content&amp;view=article&amp;id=1">x</a>')));
    }

    /** @return array<string, mixed> */
    private function articoloWp(int $id, string $titolo, string $percorso): array
    {
        return ['id' => $id, 'date' => '2024-02-10T11:00:00', 'date_gmt' => '2024-02-10T10:00:00', 'link' => self::B.$percorso, 'title' => ['rendered' => $titolo]];
    }

    private function api(string $risorsa, int $pagina = 1): string
    {
        return self::B."/wp-json/wp/v2/$risorsa?per_page=100&page=$pagina&_fields=id%2Cdate%2Cdate_gmt%2Clink%2Ctitle%2Cslug";
    }

    public function test_word_press_con_piu_pagine_di_risultati_e_tipi_del_tema(): void
    {
        $pagina = fn (array $dati, int $totale) => new RispostaWeb('', 200, json_encode($dati), ['content-type' => 'application/json', 'x-wp-totalpages' => (string) $totale]);
        $web = new WebFinto([
            self::B.'/wp-json/wp/v2/types' => ['post' => ['rest_base' => 'posts'], 'page' => ['rest_base' => 'pages'], 'circolare' => ['rest_base' => 'circolare'], 'sconosciuto' => ['rest_base' => 'boh']],
            $this->api('posts') => $pagina([$this->articoloWp(1, 'L&#8217;orto &amp; la serra', '/orto/')], 2),
            $this->api('posts', 2) => $pagina([$this->articoloWp(2, 'Gita', '/gita/')], 2),
            $this->api('pages') => $pagina([$this->articoloWp(3, 'Storia', '/storia/'), ['id' => 4, 'link' => 'https://altro.example/x', 'title' => ['rendered' => 'Fuori']]], 1),
            $this->api('circolare') => $pagina([$this->articoloWp(5, 'Circolare 7', '/circolare/sette/')], 1),
            // I tipi non esposti si prendono dalla mappa del sito, e solo quelli.
            self::B.'/robots.txt' => "User-agent: *\nDisallow: /wp-admin/",
            self::B.'/wp-sitemap.xml' => $this->mappa([self::B.'/wp-sitemap-posts-post-1.xml', self::B.'/wp-sitemap-posts-servizio-1.xml', self::B.'/wp-sitemap-users-1.xml'], 'sitemapindex'),
            self::B.'/wp-sitemap-posts-servizio-1.xml' => $this->mappa([self::B.'/servizio/mensa-scolastica/']),
        ]);
        [$voci] = $this->analisi(new WordPress($web, self::B));
        $v = $this->perTitolo($voci);

        $this->assertSame(['L’orto & la serra', 'Gita', 'Storia', 'Circolare 7', 'Mensa scolastica'], array_keys($v));
        $this->assertSame(['notizia', 'notizia', 'pagina', 'documento', 'servizio'], array_column($voci, 'tipo'));
        $this->assertSame('wp-post-1', $v['Gita'] === null ? '' : $v['L’orto & la serra']->origine);
        $this->assertSame('2024-02-10 11:00:00', $v['Gita']->data);
        $this->assertNotContains(self::B.'/wp-sitemap-posts-post-1.xml', $web->richieste);
    }

    public function test_word_press_legge_il_contenuto(): void
    {
        $web = new WebFinto([
            self::B.'/wp-json/wp/v2/pages/3?_embed=1' => [
                'id' => 3, 'date_gmt' => '2024-07-01T08:30:00', 'title' => ['rendered' => 'Orari &#8211; sede'], 'excerpt' => ['rendered' => '<p>Quando siamo aperti [&hellip;]</p>'],
                'content' => ['rendered' => '<p>Gli <a href="/wp-content/uploads/orari.pdf">orari</a> <img src="/wp-content/uploads/atrio.jpg" alt="Atrio"></p>', 'protected' => false],
                '_embedded' => [
                    'up' => [['title' => ['rendered' => 'La scuola']]],
                    'wp:featuredmedia' => [['source_url' => self::B.'/wp-content/uploads/grande.jpg']],
                    'wp:term' => [[['name' => 'Segreteria'], ['name' => 'Uncategorized']], [['name' => 'Famiglie']]],
                ],
            ],
            self::B.'/wp-json/wp/v2/media?parent=3&per_page=50&_fields=source_url%2Ctitle%2Cmime_type' => [
                ['source_url' => self::B.'/wp-content/uploads/orari.pdf', 'title' => ['rendered' => 'Orari'], 'mime_type' => 'application/pdf'],
                ['source_url' => self::B.'/wp-content/uploads/modulo-uscita.pdf', 'title' => ['rendered' => 'Modulo di uscita'], 'mime_type' => 'application/pdf'],
                ['source_url' => self::B.'/wp-content/uploads/atrio.jpg', 'title' => ['rendered' => 'atrio'], 'mime_type' => 'image/jpeg'],
            ],
        ]);
        $t = (new WordPress($web, self::B))->leggi(new Voce('wp-page-3', 'pagina', 'Orari', self::B.'/orari/', null, ['via' => 'api', 'modo' => '/wp-json', 'base' => 'pages', 'nome' => 'page', 'id' => 3]));

        $this->assertSame('Orari – sede', $t->titolo);
        $this->assertSame('2024-07-01 10:30:00', $t->data);
        $this->assertSame('La scuola', $t->sezione);
        $this->assertSame('Quando siamo aperti…', $t->sommario);
        $this->assertStringContainsString('src="'.self::B.'/wp-content/uploads/atrio.jpg"', $t->html);
        $this->assertSame(self::B.'/wp-content/uploads/grande.jpg', $t->copertina);
        $this->assertSame(['Segreteria', 'Famiglie'], $t->argomenti);
        $this->assertSame([['url' => self::B.'/wp-content/uploads/modulo-uscita.pdf', 'nome' => 'Modulo di uscita']], $t->allegati);
    }

    public function test_word_press_circolare_prende_gli_allegati_dalla_pagina(): void
    {
        $web = new WebFinto([
            self::B.'/wp-json/wp/v2/circolare/5?_embed=1' => ['id' => 5, 'title' => ['rendered' => 'Circolare 7'], 'content' => ['rendered' => '']],
            self::B.'/circolare/sette/' => $this->html('<article><h1>Circolare 7</h1><div class="wysiwig-text"><p>Domani le lezioni finiscono alle dodici.</p></div><h2>Documenti</h2><div class="card"><a href="/wp-content/uploads/c7.pdf">Scarica</a></div></article>'),
        ]);
        $t = (new WordPress($web, self::B))->leggi(new Voce('wp-circolare-5', 'documento', 'Circolare 7', self::B.'/circolare/sette/', '2024-01-01 09:00:00', ['via' => 'api', 'modo' => '/wp-json', 'base' => 'circolare', 'nome' => 'circolare', 'id' => 5]));

        $this->assertSame('<p>Domani le lezioni finiscono alle dodici.</p>', $t->html);
        $this->assertSame([['url' => self::B.'/wp-content/uploads/c7.pdf', 'nome' => 'c7']], $t->allegati);
        $this->assertSame(['Circolare'], $t->argomenti);
    }

    public function test_word_press_usa_rest_route(): void
    {
        $web = new WebFinto([
            self::B.'/?rest_route=/wp/v2/types' => ['post' => ['rest_base' => 'posts']],
            self::B.'/?rest_route=/wp/v2/posts&per_page=100&page=1&_fields=id%2Cdate%2Cdate_gmt%2Clink%2Ctitle%2Cslug' => [$this->articoloWp(1, 'Avviso', '/?p=1')],
        ]);
        [$voci] = $this->analisi(new WordPress($web, self::B));
        $this->assertSame(['Avviso'], array_column($voci, 'titolo'));
    }

    public function test_word_press_con_api_chiusa_legge_mappa_e_pagine(): void
    {
        $web = new WebFinto([
            self::B.'/wp-json/wp/v2/types' => new RispostaWeb('', 401, '{"code":"rest_forbidden"}'),
            self::B.'/?rest_route=/wp/v2/types' => '<!DOCTYPE html><p>La pagina iniziale</p>',
            self::B.'/wp-sitemap.xml' => $this->mappa([self::B.'/wp-sitemap-posts-post-1.xml', self::B.'/wp-sitemap-taxonomies-category-1.xml'], 'sitemapindex'),
            self::B.'/wp-sitemap-posts-post-1.xml' => $this->mappa([self::B.'/2024/03/festa-di-primavera/', self::B.'/2024/03/festa-di-primavera/']),
        ]);
        [$voci] = $this->analisi(new WordPress($web, self::B));

        $this->assertSame(['Festa di primavera'], array_column($voci, 'titolo'));
        $this->assertSame('notizia', $voci[0]->tipo);
        $this->assertSame('2024-03-05 11:00:00', $voci[0]->data);
        $this->assertSame('html', $voci[0]->dati['via']);
    }

    public function test_errore_passeggero_si_puo_ripetere(): void
    {
        $web = new WebFinto([$this->api('posts') => new RispostaWeb('', 503, '')]);
        $this->expectException(RuntimeException::class);
        (new WordPress($web, self::B))->analizza(['fase' => 'api', 'modo' => '/wp-json', 'code' => [['post', 'posts']], 'n' => 1, 'lette' => 0, 'mancanti' => []]);
    }

    public function test_mappa_a_indice_compressa_robots_e_indirizzi_senza_parole(): void
    {
        $nodi = array_map(fn ($i) => self::B."/node/$i", range(1, 9));
        $pagine = [
            self::B.'/robots.txt' => "User-agent: altro\nDisallow: /\n\nUser-agent: *\nDisallow: /riservato\nSitemap: ".self::B.'/indice.xml',
            self::B.'/indice.xml' => $this->mappa([self::B.'/uno.xml.gz', 'https://altro.example/m.xml', self::B.'/indice.xml'], 'sitemapindex'),
            self::B.'/uno.xml.gz' => new RispostaWeb('', 200, gzencode($this->mappa([...$nodi, self::B.'/riservato/segreto', self::B.'/offerta-formativa', self::B.'/file.pdf', 'https://altro.example/x', self::B.'/']))),
        ];
        foreach ($nodi as $i => $u) {
            $pagine[$u] = $this->html('<article><h1>Pagina numero '.($i + 1).'</h1><p>Testo della pagina di prova.</p></article>', '', 'page-node-type-article');
        }
        $web = new WebFinto($pagine);
        [$voci, $passi] = $this->analisi(new Drupal($web, self::B));
        $v = $this->perTitolo($voci);

        $this->assertCount(10, $voci);
        $this->assertSame('notizia', $v['Pagina numero 9']->tipo);
        $this->assertSame('pagina', $v['Offerta formativa']->tipo);
        $this->assertNotContains(self::B.'/riservato/segreto', $web->richieste);
        $this->assertNotContains('https://altro.example/m.xml', $web->richieste);
        $this->assertGreaterThan(4, $passi);
    }

    public function test_xml_ostile(): void
    {
        $bomba = '<?xml version="1.0"?><!DOCTYPE urlset [<!ENTITY x SYSTEM "file:///etc/passwd">]><urlset><url><loc>https://scuola.example/&x;</loc></url></urlset>';
        $this->assertNull(Mappa::leggi($bomba));
        $this->assertNull(Mappa::leggi(mb_convert_encoding($bomba, 'UTF-16', 'UTF-8')));
        $this->assertNull(Mappa::leggi(gzencode($bomba)));
        $this->assertNull(Mappa::leggi(gzencode(str_repeat(' ', Mappa::MASSIMO + 10))));
        $this->assertNull(Mappa::leggi('<html><body>Non trovata</body></html>'));
        $this->assertNull(Mappa::leggi('<urlset><url>'));
    }

    public function test_robots(): void
    {
        $r = Mappa::robots("User-agent: a\nUser-agent: *\nDisallow: /privato/\nAllow: /privato/aperto\nDisallow: /*.php$\nUser-agent: b\nDisallow: /")['regole'];
        $si = fn (string $p) => Mappa::permesso($r, self::B.$p);
        $this->assertTrue($si('/pagina'));
        $this->assertFalse($si('/privato/x'));
        $this->assertTrue($si('/privato/aperto'));
        $this->assertFalse($si('/a/index.php'));
        $this->assertTrue($si('/a/index.php?x=1'));
    }

    public function test_scansione_con_collegamenti_circolari_finisce(): void
    {
        $menu = '<a href="/">Home</a> <a href="/a">A</a> <a href="/b">B</a> <a href="/a?print=1">Stampa</a> <a href="/user/login">Accedi</a> <a href="/search/x">Cerca</a> <a href="/vietata">V</a> <a href="https://altro.example/">Fuori</a> <a href="/eventi?month=2030-01">Mese</a> <a href="/notizie">Notizie</a> <a href="/sparita">Sparita</a> <a href="/en/a">EN</a>';
        $articolo = fn (string $t, string $extra = '') => $this->html("<article class=\"node node--view-mode-full\"><h1>$t</h1><div class=\"field--name-body\"><p>Un testo abbastanza lungo per contare.</p></div>$extra</article><aside>$menu</aside>");
        $web = new WebFinto([
            self::B.'/robots.txt' => "User-agent: *\nDisallow: /vietata",
            self::B.'/' => $this->html($menu),
            self::B.'/a' => $articolo('Pagina A'),
            self::B.'/b' => $articolo('Pagina B', '<a href="/notizie?page=1">Avanti</a>'),
            self::B.'/notizie' => $this->html('<div class="views-row"><a href="/notizie/uno">Uno</a></div><div class="views-row"><a href="/notizie/due">Due</a></div><a href="/notizie?page=1">2</a><a href="/notizie?page=999">ultima</a>'),
            self::B.'/notizie?page=1' => $this->html('<div class="views-row"><a href="/notizie/uno">Uno</a></div><div class="views-row">x</div><a href="/notizie">1</a>'),
            self::B.'/notizie/uno' => $articolo('Prima notizia'),
            self::B.'/notizie/due' => $articolo('Seconda notizia'),
        ]);
        [$voci] = $this->analisi(new Drupal($web, self::B));
        $v = $this->perTitolo($voci);

        $this->assertEqualsCanonicalizing(['Pagina A', 'Pagina B', 'Prima notizia', 'Seconda notizia'], array_keys($v));
        $this->assertSame('notizia', $v['Prima notizia']->tipo);
        $this->assertSame([], array_diff_assoc($web->richieste, array_unique($web->richieste)), 'Nessun indirizzo letto due volte');
        foreach (['?print=1', '/user/', '/search/', '/vietata', 'altro.example', 'month=', 'page=999', '/en/'] as $no) {
            $this->assertEmpty(array_filter($web->richieste, fn ($u) => str_contains($u, $no)), $no);
        }
    }

    public function test_scansione_con_tetto(): void
    {
        // Ogni pagina ne promette altre due, senza fine.
        $web = new class([]) extends WebFinto
        {
            public function prendi(string $url, int $massimo = 10_485_760, array $intestazioni = [], int $secondi = 15): RispostaWeb
            {
                $this->richieste[] = $url;
                $n = (int) preg_replace('/\D/', '', (string) parse_url($url, PHP_URL_PATH));
                $corpo = '<main><h1>P</h1><a href="/p'.($n * 2 + 1).'">a</a><a href="/p'.($n * 2 + 2).'">b</a></main>';

                return preg_match('#\.(xml|txt)|jsonapi#', $url) ? new RispostaWeb($url, 404, '') : new RispostaWeb($url, 200, $corpo, ['content-type' => 'text/html']);
            }
        };
        $this->analisi(new Drupal($web, self::B));
        $this->assertLessThanOrEqual(DaPagine::MAX_PAGINE + 10, count($web->richieste));
    }

    public function test_drupal_con_json_api(): void
    {
        $id = '11111111-2222-3333-4444-555555555555';
        $risorsa = self::B."/jsonapi/node/article/$id";
        $elenco = self::B.'/jsonapi/node/article?page%5Blimit%5D=50&fields%5Bnode--article%5D=title%2Ccreated%2Cpath%2Cdrupal_internal__nid&sort=-created';
        $voce = fn (string $i, string $t, int $n, ?string $alias) => ['type' => 'node--article', 'id' => $i, 'attributes' => ['title' => $t, 'created' => '2024-01-15T08:00:00+00:00', 'path' => ['alias' => $alias], 'drupal_internal__nid' => $n]];
        $web = new WebFinto([
            self::B.'/jsonapi' => ['links' => ['self' => ['href' => self::B.'/jsonapi'], 'node--article' => ['href' => self::B.'/jsonapi/node/article'], 'user--user' => ['href' => self::B.'/jsonapi/user/user']]],
            $elenco => ['data' => [$voce($id, 'Festa', 7, '/notizie/festa')], 'links' => ['next' => ['href' => self::B.'/jsonapi/node/article?pagina=2']]],
            self::B.'/jsonapi/node/article?pagina=2' => ['data' => [$voce('22222222-2222-3333-4444-555555555555', 'Gara', 8, null)], 'links' => []],
            $risorsa => ['data' => ['attributes' => ['title' => 'Festa', 'body' => ['processed' => '<p>Tutti in <a href="/sites/default/files/invito.pdf">cortile</a>.</p>']],
                'relationships' => ['field_allegati' => ['data' => [['type' => 'file--file', 'id' => 'a']]], 'field_tags' => ['data' => [['type' => 'taxonomy_term--tags', 'id' => 'b']]], 'uid' => ['data' => ['type' => 'user--user', 'id' => 'c']]]]],
            $risorsa.'?include=field_allegati,field_tags' => ['included' => [
                ['type' => 'file--file', 'attributes' => ['filename' => 'invito.pdf', 'filemime' => 'application/pdf', 'uri' => ['url' => '/sites/default/files/invito.pdf']]],
                ['type' => 'file--file', 'attributes' => ['filename' => 'programma_festa.pdf', 'filemime' => 'application/pdf', 'uri' => ['url' => '/sites/default/files/programma_festa.pdf']]],
                ['type' => 'file--file', 'attributes' => ['filename' => 'cortile.jpg', 'filemime' => 'image/jpeg', 'uri' => ['url' => '/sites/default/files/cortile.jpg']]],
                ['type' => 'taxonomy_term--tags', 'attributes' => ['name' => 'Feste']],
            ]],
        ]);
        $fonte = new Drupal($web, self::B);
        [$voci] = $this->analisi($fonte);

        $this->assertSame([self::B.'/notizie/festa', self::B.'/node/8'], array_column($voci, 'url'));
        $this->assertSame('2024-01-15 09:00:00', $voci[0]->data);
        $t = $fonte->leggi($voci[0]);
        $this->assertSame([['url' => self::B.'/sites/default/files/programma_festa.pdf', 'nome' => 'programma festa']], $t->allegati);
        $this->assertSame(self::B.'/sites/default/files/cortile.jpg', $t->copertina);
        $this->assertSame(['Feste'], $t->argomenti);
    }

    public function test_drupal_legge_la_pagina(): void
    {
        $web = new WebFinto([self::B.'/notizie/orto' => $this->html(
            '<div class="breadcrumb"><ul><li><a href="/">Home</a></li></ul></div><article class="node node--view-mode-full"><h1 class="page-header">L&rsquo;orto</h1>'
            .'<div class="submitted">Inviato da Redazione il Mar, 05/03/2024 - 14:30</div>'
            .'<div class="field--name-field-image"><img src="/sites/default/files/styles/medium/public/orto.jpg?itok=abc"></div>'
            .'<div class="field--name-body"><p>Abbiamo piantato <a href="semi.pdf">i semi</a>.</p><div class="share">Condividi</div></div>'
            .'<div class="field--name-field-allegati"><span><a href="/sites/default/files/semi%20e%20piante.pdf">Scarica</a></span><a href="/notizie/semi.pdf">i semi</a></div>'
            .'<div class="field--name-field-tags"><a href="/t/1">Ambiente</a></div></article>', '<meta name="description" content="Il nostro orto">')]);
        $t = (new Drupal($web, self::B))->leggi(new Voce('/notizie/orto', 'notizia', 'Orto', self::B.'/notizie/orto', null, ['via' => 'html']));

        $this->assertSame('L’orto', $t->titolo);
        $this->assertSame('<p>Abbiamo piantato <a href="'.self::B.'/notizie/semi.pdf">i semi</a>.</p>', $t->html);
        $this->assertSame('2024-03-05 14:30:00', $t->data);
        $this->assertSame(self::B.'/sites/default/files/orto.jpg', $t->copertina);
        $this->assertSame([['url' => self::B.'/sites/default/files/semi%20e%20piante.pdf', 'nome' => 'semi e piante']], $t->allegati);
        $this->assertSame(['Ambiente'], $t->argomenti);
        $this->assertSame('Il nostro orto', $t->sommario);
    }

    public function test_joomla_feed_scansione_e_lettura(): void
    {
        $articolo = $this->html('<div class="item-page"><div class="page-header"><h2 itemprop="headline">Open day</h2></div>'
            .'<dl class="article-info"><dd class="published"><time datetime="2024-11-20T09:00:00+01:00" itemprop="datePublished">20 Novembre 2024</time></dd></dl>'
            .'<ul class="actions"><li class="print-icon"><a href="?tmpl=component&amp;print=1">Stampa</a></li></ul>'
            .'<div itemprop="articleBody"><p>Vi aspettiamo sabato mattina nella sede centrale.</p></div>'
            .'<div class="attachmentsContainer"><a href="/index.php?option=com_attachments&amp;task=download&amp;id=4">Volantino.pdf (120 KB)</a></div></div>');
        $web = new WebFinto([
            self::B.'/index.php?format=feed&type=rss' => new RispostaWeb('', 200, '<?xml version="1.0" encoding="utf-8"?><rss version="2.0"><channel><item><title>Open day &amp; visite</title><link>'.self::B.'/index.php/notizie/1-open-day</link><pubDate>Wed, 20 Nov 2024 08:00:00 GMT</pubDate></item><item><title>Fuori</title><link>https://altro.example/x</link></item></channel></rss>'),
            self::B.'/' => $this->html('<a href="/index.php/notizie">Notizie</a><a href="/index.php?option=com_content&amp;view=article&amp;id=9&amp;Itemid=2">Chi siamo</a><a href="/index.php?option=com_content&amp;view=article&amp;id=9&amp;Itemid=3">Chi siamo</a><a href="/index.php?option=com_users&amp;view=login">Accedi</a>'),
            self::B.'/index.php/notizie' => $this->html('<div class="blog"><div><a href="/index.php/notizie/1-open-day">Open day</a></div><a href="/index.php/notizie?start=5">2</a></div>'),
            self::B.'/index.php/notizie?start=5' => $this->html('<div class="blog"><p>Niente</p></div>'),
            self::B.'/index.php/notizie/1-open-day' => $articolo,
            self::B.'/index.php?option=com_content&view=article&id=9&Itemid=2' => $this->html('<div class="item-page"><h2>Chi siamo</h2><p>Una scuola di prova, con tante classi.</p></div>'),
        ]);
        $fonte = new Joomla($web, self::B);
        [$voci] = $this->analisi($fonte);

        $this->assertSame(['Open day & visite', 'Chi siamo'], array_column($voci, 'titolo'));
        $this->assertSame(['notizia', 'pagina'], array_column($voci, 'tipo'));
        $this->assertSame('2024-11-20 09:00:00', $voci[0]->data);
        $t = $fonte->leggi($voci[0]);
        $this->assertSame('Open day', $t->titolo);
        $this->assertSame('<p>Vi aspettiamo sabato mattina nella sede centrale.</p>', $t->html);
        $this->assertSame([['url' => self::B.'/index.php?option=com_attachments&task=download&id=4', 'nome' => 'Volantino']], $t->allegati);
    }

    public function test_pagina_sparita_e_di_un_altro_sito(): void
    {
        $fonte = new Joomla(new WebFinto([]), self::B);
        try {
            $fonte->leggi(new Voce('/x', 'pagina', 'X', self::B.'/x', null, ['via' => 'html']));
            $this->fail();
        } catch (RuntimeException $e) {
            $this->assertSame('La pagina non esiste più nel sito di partenza.', $e->getMessage());
        }
        $this->expectExceptionMessage('non fa parte del sito');
        $fonte->leggi(new Voce('/x', 'pagina', 'X', 'https://altro.example/x', null, ['via' => 'html']));
    }

    public function test_codifica_mista_e_date(): void
    {
        $p = new PaginaHtml(Html::utf8("<main><h1>Citt\xE0 e città</h1><p>Perch\xE9 sì</p></main>"), self::B.'/x');
        $this->assertSame('Città e città', $p->titolo());
        $this->assertStringContainsString('Perché sì', $p->corpo());
        $this->assertSame('2024-03-01 00:00:00', PaginaHtml::dataItaliana('Venerdì 1° Marzo 2024'));
        $this->assertSame('2024-08-31 23:59:00', PaginaHtml::dataItaliana('31/08/2024 alle 23:59'));
        $this->assertNull(PaginaHtml::dataItaliana('31/02/2024'));
        $this->assertNull(PaginaHtml::dataItaliana('2024-99-99'));
    }

    public function test_modelli_con_il_nome_della_scuola_come_primo_titolo_ed_elenchi(): void
    {
        $testata = '<div class="Header-title"><h1>Liceo di Prova</h1></div>';
        $p = new PaginaHtml('<title>Gita a Roma - Liceo di Prova</title><body>'.$testata.'<div itemprop="articleBody"><h3>Programma</h3><p>Si parte al mattino presto.</p></div></body>', self::B.'/gita');
        $this->assertSame('Gita a Roma', $p->titolo());
        $this->assertFalse($p->elenco());

        $elenco = new PaginaHtml($testata.'<div itemprop="articleBody">Uno</div><div itemprop="articleBody">Due</div>', self::B.'/circolari');
        $this->assertTrue($elenco->elenco());

        // Di un modulo di contatto, senza i campi, non resta niente da importare.
        $this->assertFalse((new PaginaHtml('<main><h1>Scrivici</h1><form><label>Il tuo nome e il tuo messaggio per la segreteria</label><input></form></main>', self::B.'/contatti'))->haContenuto());
    }

    public function test_pagine_con_estensione_copie_per_la_stampa_e_date_nel_testo(): void
    {
        $circolare = $this->html('<div class="node"><h1>Circolare 3</h1><div class="node-content"><div class="field-name-field-categoria"><a href="/categoria/circolari.html">Circolari</a></div><p>Numero di protocollo 12</p>'
            .'<a href="/printpdf/circolare_3.pdf">Salva .pdf</a><a href="/system/files/c3.pdf">c3.pdf</a></div><div class="node-submitted">Inviato da segreteria il <time datetime="2024-09-24T12:22:00+02:00">24/09/2024</time></div></div>');
        $web = new WebFinto([
            self::B.'/' => $this->html('<a href="/categoria/circolari.html">Circolari</a> <a href="/sitemap.html">Mappa</a> <a href="/user.html">Accedi</a>'),
            self::B.'/categoria/circolari.html' => $this->html('<div class="views-row"><a href="/categoria/circolari/tre.html">Tre</a></div><div class="views-row">x</div>'),
            self::B.'/sitemap.html' => $this->html('<h1>Mappa del sito</h1><p>Tutte le pagine del sito della scuola.</p>'),
            self::B.'/categoria/circolari/tre.html' => $circolare,
        ]);
        $fonte = new Drupal($web, self::B);
        [$voci] = $this->analisi($fonte);

        $this->assertSame(['Circolare 3'], array_column($voci, 'titolo'));
        $this->assertSame('documento', $voci[0]->tipo);
        $this->assertSame('2024-09-24 12:22:00', $voci[0]->data);
        $this->assertNotContains(self::B.'/user.html', $web->richieste);
        $t = $fonte->leggi($voci[0]);
        $this->assertStringContainsString('Numero di protocollo 12', $t->html);
        $this->assertStringNotContainsString('Inviato da', $t->html);
        $this->assertSame(['Circolari'], $t->argomenti);
        $this->assertNull($t->copertina);
        // La copia per la stampa non è un allegato; il file è già collegato nel testo.
        $this->assertSame([], $t->allegati);
    }

    public function test_tema_scuole_data_di_pubblicazione_e_modelli_nel_testo(): void
    {
        $p = new PaginaHtml('<main><h1>Regolamento</h1><p data-element="metadata"><strong>Pubblicato:</strong> 06.09.2023</p></main>', self::B.'/documento/regolamento/');
        $this->assertSame('2023-09-06 00:00:00', $p->data());
        $this->assertSame('<p>Elenco</p>', PaginaHtml::assoluti('<script type="text/x-template"><a href="{{link}}">x</a></script><p>Elenco</p>', self::B));
    }
}
