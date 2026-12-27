<?php

namespace App\Services\Importa;

use App\Services\RispostaWeb;
use RuntimeException;

/** Drupal: JSON:API se il sito lo tiene acceso (dalla versione 8), altrimenti le pagine pubbliche. */
class Drupal extends DaPagine
{
    public const CHIAVE = 'drupal';

    public const NOME = 'Drupal';

    private const MAX_TIPI = 15;

    private const MAX_PAGINE_API = 200;

    public static function riconosce(RispostaWeb $home): int
    {
        $p = new PaginaHtml($home->testo(), $home->url);
        if (stripos($p->meta('generator'), 'Drupal') === 0 || stripos($home->intestazione('x-generator'), 'Drupal') === 0) {
            return 95;
        }
        if ($home->intestazione('x-drupal-cache') !== '' || $home->intestazione('x-drupal-dynamic-cache') !== '' || $p->doc->querySelector('script[data-drupal-selector="drupal-settings-json"]')) {
            return 90;
        }
        foreach ($p->doc->querySelectorAll('script:not([src])') as $s) {
            if (str_contains($s->textContent, 'Drupal.settings')) {
                return 90;
            }
        }
        foreach ($p->doc->querySelectorAll('script[src],link[href]') as $e) {
            $url = Html::assoluto($e->getAttribute('src') ?: (string) $e->getAttribute('href'), $p->base);
            if ($url && Html::stessoSito($url, $home->url) && preg_match('#/sites/(default|all)/(files|themes|modules)/|/core/misc/drupal(\.min)?\.js#', $url)) {
                return 80;
            }
        }

        return 0;
    }

    public function analizza(array $cursore): Passo
    {
        return match ($cursore['fase'] ?? 'inizio') {
            'inizio' => $this->passoIndice(),
            'api' => $this->passoApi($cursore),
            default => $this->passoPagine($cursore),
        };
    }

    /** JSON:API elenca le raccolte disponibili: ci interessano i contenuti (node--qualcosa). */
    private function passoIndice(): Passo
    {
        $r = $this->tenta($this->base.'/jsonapi');
        $code = [];
        foreach (($r?->ok() ? $r->json()['links'] ?? null : null) ?: [] as $nome => $link) {
            $url = is_array($link) ? (string) ($link['href'] ?? '') : '';
            if (count($code) < self::MAX_TIPI && preg_match('/^node--([a-z0-9_]{1,40})$/', (string) $nome, $m) && $this->nostro($url)) {
                $code[] = [$m[1], $url];
            }
        }

        return new Passo([], $code ? ['fase' => 'api', 'code' => $code, 'url' => null, 'n' => 0, 'lette' => 0] : ['fase' => 'robots']);
    }

    private function passoApi(array $c): Passo
    {
        [$nome, $raccolta] = $c['code'][0];
        $url = $c['url'] ?? $raccolta.'?'.http_build_query(['page' => ['limit' => 50], 'fields' => ["node--$nome" => 'title,created,path,drupal_internal__nid'], 'sort' => '-created']);
        $r = $this->prendi($url);
        $this->riprovabile($r);
        $dati = $r->ok() ? $r->json() : null;
        if (! is_array($dati['data'] ?? null)) {
            if (! $c['lette'] && count($c['code']) === 1) {
                return new Passo([], ['fase' => 'robots']);
            }
            $dati = ['data' => []];
        }
        $voci = [];
        foreach ($dati['data'] as $x) {
            $a = $x['attributes'] ?? [];
            $id = (string) ($x['id'] ?? '');
            if (! preg_match('/^[a-f0-9-]{36}$/i', $id) || empty($a['title'])) {
                continue;
            }
            $percorso = ($a['path']['alias'] ?? null) ?: '/node/'.(int) ($a['drupal_internal__nid'] ?? 0);
            $voci[] = new Voce("drupal-$id", $this->tipoNodo($nome), mb_scrub(Html::piano($a['title'])), $this->base.'/'.ltrim((string) $percorso, '/'),
                PaginaHtml::dataItaliana($a['created'] ?? null), ['via' => 'api', 'risorsa' => $raccolta.'/'.$id, 'nome' => $nome]);
        }
        $c['lette'] += count($voci);
        $c['n']++;
        $avanti = $dati['links']['next']['href'] ?? null;
        if (is_string($avanti) && $avanti !== $url && $this->nostro($avanti) && $dati['data'] && $c['n'] < self::MAX_PAGINE_API) {
            $c['url'] = $avanti;
        } else {
            array_shift($c['code']);
            $c['url'] = null;
            $c['n'] = 0;
        }
        if (! $c['code'] && ! $c['lette']) {
            return new Passo([], ['fase' => 'robots']);
        }

        return new Passo($voci, $c['code'] ? $c : null);
    }

    private function tipoNodo(string $nome): string
    {
        return match (true) {
            str_contains($nome, 'circolar') => 'documento',
            str_contains($nome, 'event') => 'evento',
            (bool) preg_match('/article|news|notizi|avvis|blog|comunicat/', $nome) => 'notizia',
            (bool) preg_match('/document|allegat|modul|regolament/', $nome) => 'documento',
            str_contains($nome, 'progett') => 'progetto',
            default => 'pagina',
        };
    }

    public function leggi(Voce $voce): Testo
    {
        if (($voce->dati['via'] ?? '') !== 'api') {
            return parent::leggi($voce);
        }
        $risorsa = (string) $voce->dati['risorsa'];
        if (! $this->nostro($risorsa)) {
            throw new RuntimeException('La pagina non fa parte del sito di partenza.');
        }
        $x = $this->pagina($risorsa)->json()['data'] ?? null;
        $corpo = $x['attributes']['body']['processed'] ?? '';
        // Il testo può stare in campi diversi dal solito: allora si legge la pagina.
        if (! is_string($corpo) || Html::piano($corpo) === '') {
            return parent::leggi($voce);
        }
        $html = PaginaHtml::assoluti($corpo, $voce->url);

        // I nomi dei campi con file e argomenti cambiano da sito a sito: si guarda che cosa contengono.
        $campi = [];
        foreach ($x['relationships'] ?? [] as $campo => $r) {
            $dati = $r['data'] ?? null;
            $tipo = (string) (isset($dati['type']) ? $dati['type'] : ($dati[0]['type'] ?? ''));
            if (preg_match('/^[a-z0-9_]{1,60}$/', (string) $campo) && preg_match('/^(file--|media--|taxonomy_term--)/', $tipo)) {
                $campi[] = $campo;
            }
        }
        $inclusi = [];
        if ($campi) {
            $r = $this->tenta($risorsa.'?include='.implode(',', array_slice($campi, 0, 12)));
            $inclusi = ($r?->ok() ? $r->json()['included'] ?? [] : []);
        }
        $allegati = $argomenti = [];
        $copertina = null;
        $gia = PaginaHtml::collegati($html, $voce->url);
        foreach ($inclusi as $i) {
            $a = $i['attributes'] ?? [];
            if (str_starts_with((string) ($i['type'] ?? ''), 'taxonomy_term--')) {
                $argomenti[] = Html::piano($a['name'] ?? '');
            } elseif (($i['type'] ?? '') === 'file--file' && ($url = Html::assoluto((string) ($a['uri']['url'] ?? ''), $voce->url))) {
                if (str_starts_with((string) ($a['filemime'] ?? ''), 'image/')) {
                    $copertina ??= isset($gia[Html::percorso($url)]) ? null : $url;
                } elseif (! isset($gia[Html::percorso($url)])) {
                    $allegati[] = ['url' => $url, 'nome' => PaginaHtml::nomeFile('', (string) ($a['filename'] ?? ''), $url)];
                }
            }
        }
        // I campi "media" tengono il file un passaggio più in là: in quel caso si guarda la pagina.
        if (! $allegati && ! $copertina && array_filter($inclusi, fn ($i) => str_starts_with((string) ($i['type'] ?? ''), 'media--'))) {
            $pagina = $this->tenta($voce->url);
            if ($pagina?->ok()) {
                $p = new PaginaHtml($pagina->testo(), $pagina->url);
                [$allegati, $copertina] = [$p->allegati($html), $p->copertina()];
            }
        }

        return new Testo(
            titolo: Html::piano($x['attributes']['title'] ?? '') ?: $voce->titolo,
            html: $html,
            sommario: mb_substr(Html::piano($x['attributes']['body']['summary'] ?? ''), 0, 500) ?: null,
            data: $voce->data,
            argomenti: array_slice(array_values(array_unique(array_filter($argomenti))), 0, 10),
            copertina: $copertina,
            allegati: $allegati,
        );
    }

    protected function parametri(): array
    {
        return ['page' => '[1-9]|[1-4]\d', 'q' => 'node/\d{1,9}'];
    }
}
