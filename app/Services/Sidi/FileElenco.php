<?php

namespace App\Services\Sidi;

use DOMDocument;
use DOMXPath;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\Reader\Csv;
use PhpOffice\PhpSpreadsheet\Reader\Xls;
use PhpOffice\PhpSpreadsheet\Reader\Xlsx;
use PhpOffice\PhpSpreadsheet\Reader\Xml;
use Throwable;
use ZipArchive;

/** Legge gli elenchi scaricati dal SIDI: CSV, Excel, le tabelle HTML che si chiamano ".xls" e gli archivi ZIP che li contengono. */
class FileElenco
{
    public const MAX_RIGHE = 6000;

    private const MAX_COLONNE = 200;

    private const MAX_BYTE = 40 * 1024 * 1024;

    /** @return array<string, array{colonne: list<string>, righe: list<list<string>>}> tabelle per nome di file */
    public function leggi(string $percorso, string $nome): array
    {
        $inizio = (string) file_get_contents($percorso, false, null, 0, 4);
        if (str_starts_with($inizio, 'PK') && ! preg_match('/\.xlsx$/i', $nome)) {
            return $this->zip($percorso);
        }

        return [basename($nome) => $this->tabella($percorso)];
    }

    private function zip(string $percorso): array
    {
        $zip = new ZipArchive;
        if ($zip->open($percorso) !== true) {
            $this->errore('L\'archivio ZIP non si apre. Se ha una password, estrai i file e caricane uno.');
        }
        $trovate = [];
        $totale = 0;
        try {
            for ($i = 0; $i < min(50, $zip->numFiles); $i++) {
                $s = $zip->statIndex($i);
                if (! preg_match('/\.(csv|txt|xls|xlsx)$/i', $s['name'])) {
                    continue;
                }
                $totale += $s['size'];
                if ($totale > self::MAX_BYTE) {
                    $this->errore('L\'archivio contiene file troppo grandi.');
                }
                $dati = $zip->getFromIndex($i, self::MAX_BYTE);
                if ($dati === false) {
                    $this->errore('L\'archivio è protetto da una password: estrai i file e caricane uno.');
                }
                $f = tempnam(sys_get_temp_dir(), 'sidi');
                try {
                    file_put_contents($f, $dati);
                    $trovate[mb_substr(basename(str_replace('\\', '/', mb_scrub($s['name']))), 0, 100)] = $this->tabella($f);
                } finally {
                    @unlink($f);
                }
            }
        } finally {
            $zip->close();
        }
        if (! $trovate) {
            $this->errore('Nell\'archivio non ci sono file CSV o Excel.');
        }

        return $trovate;
    }

    /** @return array{colonne: list<string>, righe: list<list<string>>} */
    private function tabella(string $percorso): array
    {
        try {
            $dati = $this->celle($percorso);
        } catch (ValidationException $e) {
            throw $e;
        } catch (Throwable) {
            $this->errore('Il file non è leggibile: verifica che sia un CSV o un foglio Excel scaricato dal SIDI.');
        }
        $dati = array_values(array_filter(array_map(fn ($r) => array_map(fn ($c) => trim(mb_scrub((string) $c)), array_slice(array_values($r), 0, self::MAX_COLONNE)), $dati), fn ($r) => implode('', $r) !== ''));
        // Prima dei nomi delle colonne può esserci un titolo: vale la riga che ne riconosce di più.
        $testa = 0;
        $meglio = 0;
        foreach (array_slice($dati, 0, 15) as $n => $r) {
            $quante = count(array_filter(Confronto::riconosci($r)));
            if ($quante > $meglio) {
                [$testa, $meglio] = [$n, $quante];
            }
        }
        $colonne = $dati[$testa] ?? [];
        while ($colonne && end($colonne) === '') {
            array_pop($colonne);
        }
        $righe = array_slice($dati, $testa + 1);
        if (! $colonne || ! $righe) {
            $this->errore('Il file è vuoto o non ha una riga con i nomi delle colonne.');
        }
        if (count($righe) > self::MAX_RIGHE) {
            $this->errore('Il file supera le '.self::MAX_RIGHE.' righe: dividilo in più parti.');
        }
        $n = count($colonne);

        return ['colonne' => $colonne, 'righe' => array_map(fn ($r) => array_pad(array_slice($r, 0, $n), $n, ''), $righe)];
    }

    /** @return list<list<mixed>> il tipo si riconosce dal contenuto, non dal nome */
    private function celle(string $percorso): array
    {
        $inizio = ltrim((string) file_get_contents($percorso, false, null, 0, 2048), "\xEF\xBB\xBF \r\n\t");
        if (str_starts_with($inizio, '<') && ! str_contains($inizio, 'urn:schemas-microsoft-com:office:spreadsheet')) {
            return $this->html((string) file_get_contents($percorso));
        }
        $lettore = match (true) {
            str_starts_with($inizio, 'PK') => new Xlsx,
            str_starts_with($inizio, "\xD0\xCF\x11\xE0") => new Xls,
            str_starts_with($inizio, '<') => new Xml,
            default => new Csv,
        };
        $lettore->setReadDataOnly(true);
        if ($lettore instanceof Csv) {
            $lettore->setInputEncoding(Csv::guessEncoding($percorso, 'CP1252'));
        }

        return $lettore->load($percorso)->getSheet(0)->toArray(null, false, false);
    }

    /** @return list<list<string>> righe della tabella più lunga; niente collegamenti o risorse esterne */
    private function html(string $testo): array
    {
        $doc = new DOMDocument;
        $prima = libxml_use_internal_errors(true);
        $doc->loadHTML((mb_check_encoding($testo, 'UTF-8') ? '<?xml encoding="UTF-8">' : '').$testo, LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($prima);
        $x = new DOMXPath($doc);
        $scelta = [];
        foreach ($x->query('//table') as $t) {
            $righe = [];
            foreach ($x->query('./tr|./thead/tr|./tbody/tr', $t) as $r) {
                $righe[] = array_map(fn ($c) => $c->textContent, iterator_to_array($x->query('./td|./th', $r)));
            }
            $scelta = count($righe) > count($scelta) ? $righe : $scelta;
        }

        return $scelta;
    }

    private function errore(string $testo): never
    {
        throw ValidationException::withMessages(['file' => $testo]);
    }
}
