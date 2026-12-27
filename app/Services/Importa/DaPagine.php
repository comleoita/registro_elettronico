<?php

namespace App\Services\Importa;

use App\Services\RispostaWeb;
use RuntimeException;

/**
 * La parte comune delle fonti: quando il sito non offre altro si leggono le pagine pubbliche, a partire dalla
 * mappa del sito o, se manca, seguendo i collegamenti interni. Si rispetta robots.txt.
 */
abstract class DaPagine extends Fonte
{
    /** Tetti: voci trovate dalle mappe, file di mappa, pagine lette seguendo i collegamenti, indirizzi in attesa. */
    public const MAX_VOCI = 5000;

    public const MAX_MAPPE = 60;

    public const MAX_PAGINE = 600;

    public const MAX_CODA = 300;

    private const MAX_VISTI = 3000;

    /** Richieste e secondi di un passo. */
    private const RICHIESTE = 6;

    private const SECONDI = 5.0;

    private const ATTESA = 8;

    /** Pagine di servizio e giri senza fine: non si aprono. */
    private const EVITA = '#/(wp-admin|wp-login|wp-json|xmlrpc|admin|administrator|user|users|utente|login|logout|accedi|cerca|ricerca|search|component/(search|finder|users|mailto)|com_(search|users|finder|mailto)|feed|print|stampa|cart|carrello|node/add|comment|printpdf|printmail|en|fr|de|es)(/|\.html?$|$)|/calendar(io)?/|/\d{4}-\d{2}(-\d{2})?$#i';

    /** Elenchi: si aprono per trovare i contenuti, ma non si importano. */
    private const ELENCHI = '#/(author|autore|tag|tags|category|categorie?|taxonomy(/term)?)(/[^/]+)?(/page/\d+)?/?$|/(sitemap|mappa|mappa-del-sito|ricerca-[a-z-]+|contact|cookie|cookie-policy)(\.html?)?/?$#i';

    /** @return array<string, string> parametri ammessi nella scansione: nome => valori */
    protected function parametri(): array
    {
        return [];
    }

    /** @return list<string> dove cercare la mappa, se robots.txt non la indica */
    protected function mappe(): array
    {
        return ['/sitemap.xml', '/sitemap_index.xml'];
    }

    /** Il file di mappa interessa (le mappe di autori e categorie no). */
    protected function mappaUtile(string $url, array $cursore): bool
    {
        return ! preg_match('#(author|users|taxonom|categor|post_tag|-tag|attachment|local)[^/]*\.xml#i', (string) parse_url($url, PHP_URL_PATH));
    }

    /** Il tipo deciso dal file di mappa in cui sta l'indirizzo, se si capisce. */
    protected function tipoDaMappa(string $mappa): ?string
    {
        return null;
    }

    /** Notizia, pagina, evento o documento, secondo i segni dell'indirizzo e della pagina. */
    protected function tipo(string $url, ?PaginaHtml $pagina = null): string
    {
        // Contano le cartelle prima dell'ultimo pezzo: "/notizie" da sola è l'elenco, non una notizia.
        $cartelle = strtolower(dirname((string) parse_url($url, PHP_URL_PATH)));
        $segni = $cartelle.' '.strtolower((string) $pagina?->classi()).' '.strtolower((string) $pagina?->sezione());

        return match (true) {
            str_contains($segni, 'circolar') => 'documento',
            (bool) preg_match('#/event[oi](/|$| )#', $cartelle) || (bool) preg_match('/node-(type-)?event|node--type-event/', $segni) => 'evento',
            (bool) preg_match('#/(news|notizi[ae]|articol[oi]|avvisi|blog|comunicati|in-evidenza|ultime-notizie)(/|$)|/20\d\d/\d\d(/|$)#', $cartelle)
                || (bool) preg_match('/node-(type-)?(article|news|notizia)|node--type-(article|news|notizia)|notizi[ae]|\bnews\b/', $segni) => 'notizia',
            default => 'pagina',
        };
    }

    /** Un passo della lettura delle pagine: robots.txt, poi le mappe, poi (se serve) i collegamenti. */
    protected function passoPagine(array $c): Passo
    {
        return match ($c['fase'] ?? 'robots') {
            'mappe' => $this->passoMappe($c),
            'giro' => $this->passoGiro($c),
            default => $this->passoRobots($c),
        };
    }

    private function passoRobots(array $c): Passo
    {
        $r = $this->tenta($this->base.'/robots.txt');
        $origine = preg_replace('#^(https?://[^/]+).*#i', '$1', $this->base);
        if ($origine !== $this->base && ! $r?->ok()) {
            $r = $this->tenta($origine.'/robots.txt');
        }
        $robots = Mappa::robots($r?->ok() && ! str_starts_with(ltrim($r->testo()), '<') ? $r->testo() : '');
        $candidati = [];
        foreach ([...$robots['mappe'], ...$this->mappe()] as $m) {
            $url = preg_match('#^https?://#i', $m) ? $m : $this->base.$m;
            if ($this->nostro($url)) {
                $candidati[$url] = true;
            }
        }

        return new Passo([], ['fase' => 'mappe', 'regole' => $robots['regole'], 'candidati' => array_keys($candidati), 'code' => [], 'letti' => 0, 'da' => 0, 'visti' => $c['gia'] ?? [], 'trovate' => 0] + $c);
    }

    /** Un file di mappa per passo. Le mappe candidate sono alternative: la prima valida esclude le altre. */
    private function passoMappe(array $c): Passo
    {
        $candidato = ! $c['code'];
        $url = $candidato ? array_shift($c['candidati']) : $c['code'][0];
        if ($url === null) {
            return $this->fineMappe($c);
        }
        $r = $this->tenta($url);
        $mappa = $r?->ok() ? Mappa::leggi($r->corpo) : null;
        if ($mappa && $candidato) {
            $c['candidati'] = [];
            $c['code'] = [$url];
        }
        $voci = [];
        if (! $mappa) {
            array_shift($c['code']);
        } elseif ($mappa['indice']) {
            array_shift($c['code']);
            foreach ($mappa['voci'] as $v) {
                if ($c['letti'] + count($c['code']) < self::MAX_MAPPE && $this->nostro($v['url']) && ! in_array($v['url'], $c['code'], true) && $v['url'] !== $url && $this->mappaUtile($v['url'], $c)) {
                    $c['code'][] = $v['url'];
                }
            }
            $c['letti']++;
        } else {
            $voci = $this->dallaMappa($url, $mappa['voci'], $c);
        }

        return $c['code'] || $c['candidati'] ? new Passo($voci, $c) : $this->fineMappe($c, $voci);
    }

    /** @param list<Voce> $voci */
    private function fineMappe(array $c, array $voci = []): Passo
    {
        if ($c['trovate'] > 0 || ! ($c['giro'] ?? true)) {
            return new Passo($voci, null);
        }
        $inizio = $this->base.'/';
        if (! Mappa::permesso($c['regole'], $inizio)) {
            throw new RuntimeException('Il sito chiede ai programmi di non leggere le sue pagine (robots.txt).');
        }

        return new Passo($voci, ['fase' => 'giro', 'regole' => $c['regole'], 'coda' => [$inizio], 'visti' => [$this->impronta($inizio)], 'lette' => 0, 'trovati' => $c['gia'] ?? []]);
    }

    /**
     * Le voci di un file di mappa. Gli indirizzi senza parole (node/12) chiedono di leggere la pagina per il
     * titolo, quindi un file grande si consuma in più passi.
     *
     * @param  list<array{url: string, data: ?string}>  $elenco
     * @return list<Voce>
     */
    private function dallaMappa(string $mappa, array $elenco, array &$c): array
    {
        $visti = array_flip($c['visti']);
        $tipoMappa = $this->tipoDaMappa($mappa);
        $voci = [];
        $richieste = 0;
        $inizio = microtime(true);
        for ($i = $c['da']; $i < count($elenco) && $c['trovate'] < self::MAX_VOCI; $i++) {
            $url = explode('#', $elenco[$i]['url'])[0];
            $impronta = $this->impronta($url);
            if (isset($visti[$impronta]) || ! $this->nostro($url) || $this->daSaltare($url) || ! Mappa::permesso($c['regole'], $url)) {
                continue;
            }
            $titolo = $this->titoloDaUrl($url);
            $data = $elenco[$i]['data'];
            $tipo = $tipoMappa;
            if ($titolo === null) {
                if ($richieste >= self::RICHIESTE || ($richieste && microtime(true) - $inizio > self::SECONDI)) {
                    $c['da'] = $i;
                    $c['visti'] = array_keys($visti);

                    return $voci;
                }
                $richieste++;
                if (! $p = $this->apri($url)) {
                    continue;
                }
                $titolo = $p->titolo();
                $data = $p->data($data);
                $tipo ??= $this->tipo($url, $p);
                if ($titolo === '') {
                    continue;
                }
            }
            $visti[$impronta] = true;
            $c['trovate']++;
            $voci[] = new Voce($this->origine($url), $tipo ?? $this->tipo($url), $titolo, $url, $data, ['via' => 'html']);
        }
        array_shift($c['code']);
        $c['letti']++;
        $c['da'] = 0;
        $c['visti'] = array_keys($visti);

        return $voci;
    }

    /** Segue i collegamenti interni, poche pagine per volta, con un tetto alle pagine lette. */
    private function passoGiro(array $c): Passo
    {
        $visti = array_flip($c['visti']);
        $trovati = array_flip($c['trovati']);
        $voci = [];
        $inizio = microtime(true);
        for ($n = 0; $n < self::RICHIESTE && $c['coda'] && $c['lette'] < self::MAX_PAGINE && (! $n || microtime(true) - $inizio < self::SECONDI); $n++) {
            $url = array_shift($c['coda']);
            $c['lette']++;
            if (! $p = $this->apri($url)) {
                continue;
            }
            foreach ($p->collegamenti() as $altro) {
                $impronta = $this->impronta($altro);
                if (! isset($visti[$impronta]) && count($visti) < self::MAX_VISTI && count($c['coda']) < self::MAX_CODA && $this->daSeguire($altro) && Mappa::permesso($c['regole'], $altro)) {
                    $visti[$impronta] = true;
                    $c['coda'][] = $altro;
                }
            }
            $vero = $p->canonico() ?? $p->url;
            $impronta = $this->impronta($vero);
            $titolo = $p->titolo();
            if (isset($trovati[$impronta]) || isset($trovati[$this->impronta($url)]) || $this->daSaltare($vero) || $p->elenco() || $titolo === '' || ! $p->haContenuto()) {
                continue;
            }
            $trovati[$impronta] = true;
            $voci[] = new Voce($this->origine($vero), $this->tipo($vero, $p), $titolo, $vero, $p->data(), ['via' => 'html']);
        }
        $c['visti'] = array_keys($visti);
        $c['trovati'] = array_keys($trovati);

        return new Passo($voci, $c['coda'] && $c['lette'] < self::MAX_PAGINE ? $c : null);
    }

    public function leggi(Voce $voce): Testo
    {
        if (! $this->nostro($voce->url)) {
            throw new RuntimeException('La pagina non fa parte del sito di partenza.');
        }
        $r = $this->pagina($voce->url);
        if (! $this->html($r)) {
            throw new RuntimeException('L\'indirizzo non è una pagina web.');
        }

        return $this->testoDa(new PaginaHtml($r->testo(), $r->url), $voce);
    }

    protected function testoDa(PaginaHtml $p, Voce $voce): Testo
    {
        $corpo = $p->corpo();
        $inizio = $fine = null;
        if ($voce->tipo === 'evento') {
            foreach (['inizio' => '[itemprop="startDate"]', 'fine' => '[itemprop="endDate"]'] as $nome => $s) {
                $e = $p->doc->querySelector($s);
                $$nome = $e ? PaginaHtml::dataItaliana($e->getAttribute('content') ?: $e->getAttribute('datetime') ?: $e->textContent) : null;
            }
        }

        return new Testo(
            titolo: $p->titolo() ?: $voce->titolo,
            html: $corpo,
            sommario: mb_substr(Html::piano($p->meta('description') ?: $p->meta('og:description') ?: $p->doc->querySelector('.section-title > p')?->innerHTML), 0, 500) ?: null,
            data: $p->data($voce->data),
            argomenti: $p->argomenti(),
            // Nei documenti l'immagine della pagina è quasi sempre il logo della scuola.
            copertina: $voce->tipo === 'documento' ? null : $p->copertina(),
            allegati: $p->allegati($corpo),
            sezione: $voce->tipo === 'pagina' ? $p->sezione() : null,
            inizio: $inizio,
            fine: $fine,
        );
    }

    /** Un errore passeggero ferma il passo, che si può ripetere: saltare in silenzio farebbe perdere contenuti. */
    protected function riprovabile(RispostaWeb $r): void
    {
        if ($r->stato === 429 || $r->stato >= 500) {
            throw new RuntimeException("Il sito di partenza ha risposto con l'errore {$r->stato}: riprova fra poco.");
        }
    }

    /** Come prendi(), ma un sito muto o un indirizzo rifiutato non fermano l'analisi. */
    protected function tenta(string $url): ?RispostaWeb
    {
        try {
            return $this->prendi($url, self::ATTESA);
        } catch (RuntimeException) {
            return null;
        }
    }

    private function html(RispostaWeb $r): bool
    {
        $tipo = strtolower($r->intestazione('content-type'));

        return $tipo === '' || str_contains($tipo, 'html');
    }

    private function apri(string $url): ?PaginaHtml
    {
        $r = $this->tenta($url);

        return $r?->ok() && $this->html($r) && $this->nostro($r->url) ? new PaginaHtml($r->testo(), $r->url) : null;
    }

    /** Stesso sito e, se il sito sta in una cartella, dentro quella cartella. */
    protected function nostro(string $url): bool
    {
        $cartella = rtrim((string) parse_url($this->base, PHP_URL_PATH), '/');

        return preg_match('#^https?://#i', $url) && Html::stessoSito($url, $this->base)
            && ($cartella === '' || str_starts_with(((string) parse_url($url, PHP_URL_PATH)).'/', $cartella.'/'));
    }

    /** Indirizzo che non è un contenuto: la pagina iniziale, un file, un'immagine, una pagina di servizio. */
    private function daSaltare(string $url): bool
    {
        $percorso = (string) parse_url($url, PHP_URL_PATH);
        $query = (string) parse_url($url, PHP_URL_QUERY);
        $relativo = substr($percorso, strlen(rtrim((string) parse_url($this->base, PHP_URL_PATH), '/')));

        return (in_array($relativo, ['', '/', '/index.php'], true) && $query === '')
            || preg_match('#\.(jpe?g|png|gif|webp|svg|css|js|xml|json|gz|mp4|avi|mov)$#i', $percorso) || PaginaHtml::file($url)
            || preg_match(self::EVITA, $relativo) || preg_match(self::ELENCHI, $relativo) || strlen($url) > 300;
    }

    /** Nella scansione si accettano solo pochi parametri conosciuti: gli altri moltiplicano le pagine senza fine. */
    private function daSeguire(string $url): bool
    {
        if (! $this->nostro($url)) {
            return false;
        }
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
        foreach ($query as $nome => $valore) {
            $ammessi = $this->parametri()[$nome] ?? null;
            if ($ammessi === null || ! is_string($valore) || ! preg_match('#^(?:'.$ammessi.')$#', $valore)) {
                return false;
            }
        }
        $percorso = (string) parse_url($url, PHP_URL_PATH);
        $relativo = substr($percorso, strlen(rtrim((string) parse_url($this->base, PHP_URL_PATH), '/')));

        return ! preg_match('#\.(jpe?g|png|gif|webp|svg|css|js|xml|json|gz|mp4|avi|mov)$#i', $percorso) && ! PaginaHtml::file($url)
            && ! preg_match(self::EVITA, $relativo) && strlen($url) <= 300;
    }

    protected function impronta(string $url): int
    {
        return crc32(rtrim(Html::percorso((string) preg_replace('/([?&])Itemid=\d+&?/', '$1', $url)), '?&'));
    }

    protected function origine(string $url): string
    {
        $p = Html::percorso($url);

        return mb_check_encoding($p, 'UTF-8') && strlen($p) <= 180 ? $p : 'p-'.sha1($p);
    }

    /** Un titolo provvisorio dall'indirizzo; null se l'indirizzo non contiene parole. */
    private function titoloDaUrl(string $url): ?string
    {
        if (parse_url($url, PHP_URL_QUERY)) {
            return null;
        }
        $pezzo = rawurldecode(basename(rtrim((string) parse_url($url, PHP_URL_PATH), '/')));
        $pezzo = preg_replace(['/\.(html?|php|aspx?)$/i', '/^\d+-(?=\D)/', '/[-_+]+/'], ['', '', ' '], mb_scrub($pezzo));

        return preg_match('/\p{L}{3}/u', (string) $pezzo) && ! preg_match('/^(node|index)$/i', (string) $pezzo) ? mb_strtoupper(mb_substr($pezzo, 0, 1)).mb_substr($pezzo, 1) : null;
    }
}
