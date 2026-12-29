<?php

namespace App\Support;

use setasign\Fpdi\Fpdi;
use setasign\Fpdi\PdfParser\StreamReader;

/** Tabelle molto lunghe in PDF: con migliaia di righe il motore delle altre stampe finisce la memoria. */
class ElencoPdf extends Fpdi
{
    /** Righe oltre le quali conviene questo formato. */
    public const SOGLIA = 400;

    private const RIGA = 4;

    /** @var list<string> */
    private array $colonne = [];

    /** @var list<float> */
    private array $larghezze = [];

    private string $titolo = '';

    private string $scuola = '';

    /**
     * @param  array<string, array{colonne: list<string>, righe: list<list<string>>}>  $tabelle  titolo => tabella
     * @param  ?string  $prima  PDF le cui pagine vanno davanti agli elenchi
     */
    public static function crea(array $tabelle, ?string $prima = null, bool $orizzontale = true): string
    {
        $pdf = new self($orizzontale ? 'L' : 'P', 'mm', 'A4');
        $pdf->SetAutoPageBreak(false);
        $pdf->SetMargins(10, 10);
        $pdf->AliasNbPages();
        $pdf->scuola = self::testo((string) impostazione('istituto_nome', ''));
        if ($prima !== null) {
            $n = $pdf->setSourceFile(StreamReader::createByString($prima));
            for ($i = 1; $i <= $n; $i++) {
                $pagina = $pdf->importPage($i);
                $misure = $pdf->getTemplateSize($pagina);
                $pdf->AddPage($misure['orientation'], [$misure['width'], $misure['height']]);
                $pdf->useTemplate($pagina);
            }
        }
        foreach ($tabelle as $titolo => $t) {
            $pdf->tabella($titolo, $t['colonne'], $t['righe'], $orizzontale ? 'L' : 'P');
        }

        return $pdf->Output('S');
    }

    private static function testo(string $t): string
    {
        return (string) iconv('UTF-8', 'windows-1252//TRANSLIT//IGNORE', $t);
    }

    private function tabella(string $titolo, array $colonne, array $righe, string $verso): void
    {
        $this->titolo = self::testo($titolo.' ('.count($righe).')');
        $this->colonne = array_map(self::testo(...), $colonne);
        $righe = array_map(fn ($r) => array_map(fn ($v) => self::testo((string) $v), array_values($r)), $righe);
        $this->misura($righe, $verso === 'L' ? 277 : 190);
        $this->pagina($verso);
        foreach ($righe as $r) {
            $celle = array_map(fn ($v, $l) => $this->spezza($v, $l - 2), $r, $this->larghezze);
            $alta = max(array_map('count', $celle)) * self::RIGA + 1.5;
            if ($this->GetY() + $alta > $this->GetPageHeight() - 14) {
                $this->pagina($verso);
            }
            $this->riga($celle, $alta);
        }
    }

    /** Ogni colonna prende spazio secondo i testi che contiene, senza che una sola occupi tutto. */
    private function misura(array $righe, float $totale): void
    {
        $this->SetFont('Helvetica', '', 8);
        $campione = count($righe) > 600 ? array_intersect_key($righe, array_flip((array) array_rand($righe, 600))) : $righe;
        $serve = [];
        foreach ($this->colonne as $i => $c) {
            $serve[$i] = min(85, max($this->GetStringWidth($c) * 1.15, ...[0, ...array_map(fn ($r) => $this->GetStringWidth($r[$i] ?? ''), $campione)]) + 4);
        }
        $somma = array_sum($serve);
        $this->larghezze = array_map(fn ($l) => $l * $totale / $somma, $serve);
    }

    private function pagina(string $verso): void
    {
        $this->AddPage($verso, 'A4');
        $this->SetTextColor(0);
        $this->SetFont('Helvetica', '', 8);
        $this->SetXY(10, 8);
        $this->Cell($this->GetPageWidth() - 20, 4, $this->scuola, 0, 1);
        $this->SetFont('Helvetica', 'B', 11);
        $this->Cell($this->GetPageWidth() - 20, 6, $this->titolo, 0, 1);
        $y = $this->GetY();
        $this->SetFont('Helvetica', '', 8);
        $this->SetXY(10, $this->GetPageHeight() - 9);
        $this->Cell($this->GetPageWidth() - 20, 4, self::testo('Pagina ').$this->PageNo().' di {nb}', 0, 0, 'R');
        $this->SetXY(10, $y + 1);
        $this->SetFillColor(232, 236, 241);
        $this->SetFont('Helvetica', 'B', 8);
        $celle = array_map(fn ($c, $l) => $this->spezza($c, $l - 2), $this->colonne, $this->larghezze);
        $this->riga($celle, max(array_map('count', $celle)) * self::RIGA + 1.5, true);
        $this->SetFont('Helvetica', '', 8);
    }

    private function riga(array $celle, float $alta, bool $fondo = false): void
    {
        [$x, $y] = [10, $this->GetY()];
        $this->SetDrawColor(180);
        foreach ($celle as $i => $linee) {
            $this->Rect($x, $y, $this->larghezze[$i], $alta, $fondo ? 'DF' : 'D');
            foreach ($linee as $n => $t) {
                $this->SetXY($x, $y + .75 + $n * self::RIGA);
                $this->Cell($this->larghezze[$i], self::RIGA, $t);
            }
            $x += $this->larghezze[$i];
        }
        $this->SetXY(10, $y + $alta);
    }

    /** @return list<string> */
    private function spezza(string $t, float $larga): array
    {
        $t = trim((string) preg_replace('/\s+/', ' ', $t));
        if ($this->GetStringWidth($t) <= $larga) {
            return [$t];
        }
        [$righe, $ora] = [[], ''];
        foreach (explode(' ', $t) as $p) {
            if ($ora !== '' && $this->GetStringWidth("$ora $p") > $larga) {
                $righe[] = $ora;
                $ora = '';
            }
            $ora = $ora === '' ? $p : "$ora $p";
            // Una parola più lunga della colonna si taglia, non esce dalla cella.
            while (strlen($ora) > 1 && $this->GetStringWidth($ora) > $larga) {
                $n = strlen($ora) - 1;
                while ($n > 1 && $this->GetStringWidth(substr($ora, 0, $n)) > $larga) {
                    $n--;
                }
                $righe[] = substr($ora, 0, $n);
                $ora = substr($ora, $n);
            }
        }

        return [...$righe, $ora];
    }
}
