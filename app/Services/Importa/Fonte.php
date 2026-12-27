<?php

namespace App\Services\Importa;

use App\Services\RispostaWeb;
use App\Services\ScaricaWeb;
use RuntimeException;

/** Un tipo di sito da cui importare. Legge soltanto pagine pubbliche: non chiede mai credenziali. */
abstract class Fonte
{
    public const CHIAVE = '';

    public const NOME = '';

    /** @param string $base indirizzo del sito senza barra finale, per esempio https://www.scuola.edu.it */
    public function __construct(protected ScaricaWeb $rete, protected string $base) {}

    /** Quanto la pagina iniziale somiglia a questo tipo di sito, da 0 a 100. */
    abstract public static function riconosce(RispostaWeb $home): int;

    /** Un passo breve dell'analisi, con poche richieste. La prima volta il cursore è vuoto. */
    abstract public function analizza(array $cursore): Passo;

    /** Legge per intero una voce trovata prima. */
    abstract public function leggi(Voce $voce): Testo;

    /** Il collegamento apre un file da copiare, e non una pagina. */
    public function eFile(string $url): bool
    {
        return (bool) preg_match('/\.(pdf|docx?|odt|xlsx?|ods|pptx?|odp|csv|txt|zip|p7m|ics|mp3)$/i', (string) parse_url($url, PHP_URL_PATH));
    }

    protected function prendi(string $percorso, int $secondi = 15): RispostaWeb
    {
        return $this->rete->prendi(preg_match('#^https?://#i', $percorso) ? $percorso : $this->base.'/'.ltrim($percorso, '/'), secondi: $secondi);
    }

    /** Come prendi(), ma una pagina che manca è un errore da mostrare. */
    protected function pagina(string $percorso): RispostaWeb
    {
        $r = $this->prendi($percorso);
        if (! $r->ok()) {
            throw new RuntimeException($r->stato === 404 ? 'La pagina non esiste più nel sito di partenza.' : "Il sito di partenza ha risposto con l'errore {$r->stato}.");
        }

        return $r;
    }
}
