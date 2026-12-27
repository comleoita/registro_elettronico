<?php

namespace App\Services\Importa;

use App\Services\RispostaWeb;

/**
 * Joomla: le sue API chiedono una chiave, quindi si leggono solo le pagine pubbliche: il feed per le notizie
 * recenti con la data, poi la mappa del sito o i collegamenti.
 */
class Joomla extends DaPagine
{
    public const CHIAVE = 'joomla';

    public const NOME = 'Joomla';

    public static function riconosce(RispostaWeb $home): int
    {
        $p = new PaginaHtml($home->testo(), $home->url);
        if (stripos($p->meta('generator'), 'Joomla') === 0) {
            return 95;
        }
        if ($p->doc->querySelector('script.joomla-script-options')) {
            return 90;
        }
        foreach ($p->doc->querySelectorAll('script[src],link[href]') as $e) {
            $url = Html::assoluto($e->getAttribute('src') ?: (string) $e->getAttribute('href'), $p->base);
            if ($url && Html::stessoSito($url, $home->url) && preg_match('#/media/(jui/|system/(js|css)/|vendor/joomla|com_content/)|/components/com_[a-z]+/#', $url)) {
                return 85;
            }
        }
        foreach ($p->doc->querySelectorAll('a[href*="option=com_content"]') as $a) {
            $url = Html::assoluto($a->getAttribute('href'), $p->base);
            if ($url && Html::stessoSito($url, $home->url)) {
                return 75;
            }
        }

        return 0;
    }

    public function analizza(array $cursore): Passo
    {
        return ($cursore['fase'] ?? 'feed') === 'feed' ? $this->passoFeed() : $this->passoPagine($cursore);
    }

    /** Le notizie del feed hanno titolo e data giusti. Lettura delle pagine e mappa completano il resto. */
    private function passoFeed(): Passo
    {
        $r = $this->tenta($this->base.'/index.php?format=feed&type=rss');
        $voci = [];
        $xml = $r?->ok() ? ltrim($r->testo()) : '';
        if (str_contains($xml, '<rss') && stripos($xml, '<!DOCTYPE') === false && stripos($xml, '<!ENTITY') === false) {
            $prima = libxml_use_internal_errors(true);
            $feed = simplexml_load_string((string) preg_replace('/<\?xml[^>]*\?>/', '', $xml), options: LIBXML_NONET);
            libxml_clear_errors();
            libxml_use_internal_errors($prima);
            foreach ($feed?->channel->item ?? [] as $item) {
                $url = trim((string) $item->link);
                $titolo = Html::piano((string) $item->title);
                if (count($voci) >= 100 || $titolo === '' || ! $this->nostro($url)) {
                    continue;
                }
                $data = strtotime((string) $item->pubDate);
                $voci[] = new Voce($this->origine($url), $this->tipo($url) === 'pagina' ? 'notizia' : $this->tipo($url), $titolo, $url,
                    $data ? PaginaHtml::dataItaliana(gmdate('Y-m-d\TH:i:s\Z', $data)) : null, ['via' => 'html']);
            }
        }

        // Mappa e collegamenti non devono riproporre quello che il feed ha già dato.
        return new Passo($voci, ['fase' => 'robots', 'gia' => array_map(fn (Voce $v) => $this->impronta($v->url), $voci)]);
    }

    protected function parametri(): array
    {
        return [
            'option' => 'com_content', 'view' => 'article|category|featured|categories', 'layout' => 'blog', 'id' => '\d{1,9}(:[\w-]{0,200})?',
            'catid' => '\d{1,9}(:[\w-]{0,200})?', 'Itemid' => '\d{1,9}', 'start' => '[1-9]\d{0,2}', 'limitstart' => '[1-9]\d{0,2}',
        ];
    }

    protected function mappe(): array
    {
        return ['/sitemap.xml', '/sitemap_index.xml', '/index.php?option=com_jmap&view=sitemap&format=xml'];
    }
}
