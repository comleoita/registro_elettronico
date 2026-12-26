<?php

namespace App\Support;

use App\Services\Segnatura;
use FPDF;
use LogicException;

/** Elenchi lunghi in PDF: migliaia di righe con poca memoria, dove la stampa abituale non basta. */
class PdfRegistro extends FPDF
{
    private array $colonne = [];

    private array $larghezze = [];

    private string $titolo;

    private string $sotto;

    /** @param array<string, float|int> $colonne nome => larghezza in millimetri (269 in tutto) */
    public static function crea(string $titolo, string $sotto, array $colonne, iterable $righe, array $chiusura = []): string
    {
        $p = new self('L', 'mm', 'A4');
        $p->titolo = Segnatura::latino($titolo);
        $p->sotto = Segnatura::latino($sotto);
        $p->colonne = array_map(Segnatura::latino(...), array_keys($colonne));
        $p->larghezze = array_values($colonne);
        $p->SetTitle($titolo, true);
        $p->SetMargins(14, 12);
        $p->SetAutoPageBreak(true, 14);
        $p->AliasNbPages();
        $p->AddPage();
        $n = 0;
        foreach ($righe as $r) {
            $p->riga(array_map(fn ($v) => Segnatura::latino((string) $v), array_values($r)));
            $n++;
        }
        if (! $n) {
            $p->Cell(0, 8, Segnatura::latino('Nessuna registrazione.'), 0, 1);
        }
        $p->Ln(3);
        $p->SetFont('Helvetica', '', 8);
        foreach ($chiusura as $t) {
            $p->MultiCell(0, 4.5, Segnatura::latino($t));
        }

        return $p->Output('S');
    }

    public function Header(): void
    {
        $this->SetFont('Helvetica', 'B', 11);
        $this->Cell(0, 5, Segnatura::latino(impostazione('istituto_nome', 'Istituto scolastico').(impostazione('istituto_codice') ? ' - '.impostazione('istituto_codice') : '')), 0, 1);
        $this->SetFont('Helvetica', 'B', 10);
        $this->Cell(0, 5, $this->titolo, 0, 1);
        $this->SetFont('Helvetica', '', 8);
        $this->Cell(0, 5, $this->sotto, 0, 1);
        $this->Ln(1);
        $this->SetFont('Helvetica', 'B', 7.5);
        $this->SetFillColor(232, 240, 249);
        foreach ($this->colonne as $i => $c) {
            $this->Cell($this->larghezze[$i], 6, $c, 1, 0, 'L', true);
        }
        $this->Ln();
        $this->SetFont('Helvetica', '', 7.5);
    }

    public function Footer(): void
    {
        $this->SetY(-11);
        $this->SetFont('Helvetica', '', 7);
        $this->Cell(0, 5, 'Pagina '.$this->PageNo().' di {nb}', 0, 0, 'C');
    }

    private function riga(array $celle): void
    {
        if (count($celle) !== count($this->larghezze)) {
            throw new LogicException('La riga non ha le stesse colonne della tabella.');
        }
        $righe = array_map(fn ($t, $l) => $this->spezza($t, $l - 2), $celle, $this->larghezze);
        $alta = max(array_map('count', $righe)) * 3.6 + 1.6;
        if ($this->GetY() + $alta > $this->PageBreakTrigger) {
            $this->AddPage();
        }
        [$x, $y] = [$this->GetX(), $this->GetY()];
        foreach ($righe as $i => $testi) {
            $this->Rect($x, $y, $this->larghezze[$i], $alta);
            foreach ($testi as $k => $t) {
                $this->SetXY($x, $y + .8 + $k * 3.6);
                $this->Cell($this->larghezze[$i], 3.6, $t);
            }
            $x += $this->larghezze[$i];
        }
        $this->SetXY($this->lMargin, $y + $alta);
    }

    /** @return list<string> */
    private function spezza(?string $testo, float $larga): array
    {
        $testo = (string) $testo;
        $righe = [];
        foreach (explode("\n", str_replace("\r", '', $testo)) as $capo) {
            $riga = '';
            foreach (explode(' ', $capo) as $parola) {
                while ($this->GetStringWidth($parola) > $larga) { // parola più larga della colonna, come un'impronta
                    $n = max(1, (int) floor(strlen($parola) * $larga / $this->GetStringWidth($parola)) - 1);
                    if ($riga !== '') {
                        $righe[] = $riga;
                        $riga = '';
                    }
                    $righe[] = substr($parola, 0, $n);
                    $parola = substr($parola, $n);
                }
                $prova = $riga === '' ? $parola : "$riga $parola";
                if ($this->GetStringWidth($prova) > $larga) {
                    $righe[] = $riga;
                    $riga = $parola;
                } else {
                    $riga = $prova;
                }
            }
            $righe[] = $riga;
        }

        return $righe;
    }
}
