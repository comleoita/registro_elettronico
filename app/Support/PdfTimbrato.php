<?php

namespace App\Support;

use BaconQrCode\Common\ErrorCorrectionLevel;
use BaconQrCode\Encoder\Encoder;
use setasign\Fpdi\Fpdi;
use setasign\Fpdi\PdfParser\StreamReader;

/** Copia di un PDF con il timbro di protocollo e, se richiesto, i codici di verifica. Misure in millimetri. */
class PdfTimbrato extends Fpdi
{
    /** Spazio per i codici in fondo all'ultima pagina, compresi 9 mm che le stampanti non coprono. */
    private const FASCIA = 36;

    /**
     * @param  array{posizione: string, corpo: float, colore: string, distanza: int, cornice: bool, pagine: string}|null  $timbro
     * @param  array{testo: string, codici: list<string>}|null  $glifo
     * @param  int  $firme  righe da lasciare libere in fondo all'ultima pagina per chi firma digitalmente
     */
    public static function crea(string $file, ?string $riga, ?array $timbro, ?array $glifo = null, int $firme = 0): string
    {
        $pdf = new self;
        $pdf->SetAutoPageBreak(false);
        $pdf->SetMargins(0, 0);
        $pagine = $pdf->setSourceFile(StreamReader::createByString($file));
        for ($n = 1; $n <= $pagine; $n++) {
            $p = $pdf->importPage($n);
            ['width' => $w, 'height' => $h, 'orientation' => $o] = $pdf->getTemplateSize($p);
            $pdf->AddPage($o, [$w, $h]);
            if (($glifo || $firme) && $n === $pagine) {
                $fondo = $firme ? 6 + 3 * $firme : 0;
                // La pagina si riduce un poco: così i codici non coprono mai il testo.
                $su = $glifo ? max(0, $fondo - 9) : 0;
                $f = ($h - ($glifo ? self::FASCIA + $su : $fondo)) / $h;
                $pdf->useTemplate($p, $w * (1 - $f) / 2, 0, $w * $f, $h * $f);
                $glifo && $pdf->codici($glifo, $w, $h - $su);
            } else {
                $pdf->useTemplate($p);
            }
            if ($riga && $timbro && ($n === 1 || $timbro['pagine'] === 'tutte')) {
                $pdf->timbro($riga, $timbro, $w, $h);
            }
        }

        return $pdf->Output('S');
    }

    /** @param list<string> $file */
    public static function unisci(array $file): string
    {
        $pdf = new self;
        $pdf->SetAutoPageBreak(false);
        foreach ($file as $f) {
            $pagine = $pdf->setSourceFile(StreamReader::createByString($f));
            for ($n = 1; $n <= $pagine; $n++) {
                $p = $pdf->importPage($n);
                $m = $pdf->getTemplateSize($p);
                $pdf->AddPage($m['orientation'], [$m['width'], $m['height']]);
                $pdf->useTemplate($p);
            }
        }

        return $pdf->Output('S');
    }

    private function timbro(string $riga, array $t, float $w, float $h): void
    {
        $verticale = in_array($t['posizione'], ['sinistra', 'destra'], true);
        $corpo = (float) $t['corpo'];
        $this->SetFont('Helvetica', 'B', $corpo);
        // Una scritta più lunga della pagina si rimpicciolisce.
        while ($this->GetStringWidth($riga) > ($verticale ? $h : $w) - 20 && $corpo > 4) {
            $this->SetFont('Helvetica', 'B', $corpo -= .5);
        }
        $larga = $this->GetStringWidth($riga) + 5;
        $alta = $corpo * .3528 * 1.7;
        $d = (float) $t['distanza'];
        [$r, $g, $b] = sscanf($t['colore'], '#%02x%02x%02x');
        $this->SetTextColor($r, $g, $b);
        $this->SetDrawColor($r, $g, $b);
        $this->SetFillColor(255);
        $this->SetLineWidth(.3);
        [$x, $y, $gira] = match ($t['posizione']) {
            'sinistra' => [$d, ($h + $larga) / 2, 90],
            'destra' => [$w - $d, ($h - $larga) / 2, -90],
            'alto-sinistra' => [$d, $d, 0],
            'alto-centro' => [($w - $larga) / 2, $d, 0],
            default => [$w - $d - $larga, $d, 0],
        };
        if ($gira) {
            [$s, $c] = [sin(deg2rad($gira)), cos(deg2rad($gira))];
            [$cx, $cy] = [$x * $this->k, ($this->h - $y) * $this->k];
            $this->_out(sprintf('q %.5F %.5F %.5F %.5F %.2F %.2F cm 1 0 0 1 %.2F %.2F cm', $c, $s, -$s, $c, $cx, $cy, -$cx, -$cy));
        }
        $this->SetXY($x, $y);
        $this->Cell($larga, $alta, $riga, $t['cornice'] ? 1 : 0, 0, 'C', true);
        if ($gira) {
            $this->_out('Q');
        }
    }

    private function codici(array $glifo, float $w, float $h): void
    {
        $n = count($glifo['codici']);
        $lato = min(19, ($w - 24 - ($n - 1) * 3) / $n);
        $passo = $n > 1 ? min($lato + 8, ($w - 24 - $lato) / ($n - 1)) : 0;
        $x = ($w - $passo * ($n - 1) - $lato) / 2;
        $y = $h - self::FASCIA + 1;
        $this->SetTextColor(40);
        $this->SetFillColor(0);
        foreach ($glifo['codici'] as $testo) {
            $m = Encoder::encode($testo, ErrorCorrectionLevel::M(), 'UTF-8')->getMatrix();
            $q = $lato / $m->getWidth();
            for ($r = 0; $r < $m->getHeight(); $r++) {
                // Le caselle nere vicine si disegnano insieme: file più piccolo e nessuna riga bianca in stampa.
                for ($c = 0; $c < $m->getWidth(); $c++) {
                    $da = $c;
                    while ($c < $m->getWidth() && $m->get($c, $r) === 1) {
                        $c++;
                    }
                    if ($c > $da) {
                        $this->Rect($x + $da * $q, $y + $r * $q, ($c - $da) * $q, $q, 'F');
                    }
                }
            }
            $x += $passo;
        }
        $this->SetFont('Helvetica', '', 6.5);
        $this->SetXY(8, $y + $lato + 1);
        $this->MultiCell($w - 16, 2.8, $glifo['testo'], 0, 'C');
    }
}
