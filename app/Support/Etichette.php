<?php

namespace App\Support;

use App\Models\Inventario\Registro;
use App\Models\Magazzino\Bene;
use BaconQrCode\Common\ErrorCorrectionLevel;
use BaconQrCode\Encoder\Encoder;
use FPDF;

/** Etichette con codice QR su fogli A4 adesivi. Misure in millimetri: qui la posizione deve essere esatta. */
class Etichette extends FPDF
{
    public const FORMATI = [
        '24' => ['nome' => '24 per foglio (70 x 37 mm)', 'colonne' => 3, 'righe' => 8, 'larga' => 70, 'alta' => 37],
        '40' => ['nome' => '40 per foglio (52,5 x 29,7 mm)', 'colonne' => 4, 'righe' => 10, 'larga' => 52.5, 'alta' => 29.7],
    ];

    /** @param iterable<Bene> $beni @param int $inizio prima etichetta libera, per riusare un foglio già cominciato */
    public static function beni(iterable $beni, string $formato = '24', int $inizio = 1): string
    {
        $f = self::FORMATI[$formato];
        $perFoglio = $f['colonne'] * $f['righe'];
        $pdf = new self('P', 'mm', 'A4');
        $pdf->SetAutoPageBreak(false);
        $pdf->SetMargins(0, 0);
        $pdf->SetTitle(self::testo('Etichette dei beni'));
        $scuola = self::testo((string) impostazione('istituto_nome', ''));
        $n = (max(1, $inizio) - 1) % $perFoglio;
        $primo = true;
        foreach ($beni as $b) {
            if ($primo || $n === $perFoglio) {
                $pdf->AddPage();
                $n = $primo ? $n : 0;
                $primo = false;
            }
            // Il margine che avanza sul foglio si divide in alto e in basso.
            $pdf->etichetta($b, $scuola, ($n % $f['colonne']) * $f['larga'], (297 - $f['righe'] * $f['alta']) / 2 + intdiv($n, $f['colonne']) * $f['alta'], $f['larga'], $f['alta']);
            $n++;
        }

        return $pdf->Output('S');
    }

    private static function testo(string $t): string
    {
        return (string) iconv('UTF-8', 'windows-1252//TRANSLIT//IGNORE', $t);
    }

    private function etichetta(Bene $b, string $scuola, float $x, float $y, float $larga, float $alta): void
    {
        // Le stampanti non coprono i bordi del foglio: si resta ad almeno 5 mm.
        $margine = 5;
        $lato = min($alta - 2 * $margine, 25);
        $this->codice(Collegamento::verso('magazzino.beni.show', $b), $x + $margine, $y + ($alta - $lato) / 2, $lato);
        $sx = $x + $margine + $lato + 2;
        $spazio = $larga - $margine - $lato - 2 - 4;
        $grande = $larga > 60;
        $this->SetTextColor(0);
        $this->SetXY($sx, $y + ($alta - $lato) / 2);
        // Sui beni inventariati va il numero d'inventario (art. 31, c. 3); fuori dai beni mobili della scuola anche quale inventario.
        $inv = $b->registro_id ? 'Inv. '.$b->numero_inventario.($b->registro->categoria === 'mobili' && ! $b->registro->concedente ? '' : ' - '.($b->registro->concedente ?? Registro::CATEGORIE[$b->registro->categoria])) : null;
        $righeTesto = [[$scuola, '', $grande ? 6.5 : 5.5, $inv && ! $grande ? 1 : 2], [$b->codice, 'B', $grande ? 12 : 9.5, 1], ...($inv ? [[$inv, 'B', $grande ? 11 : 9, 1]] : []), [self::testo($b->nome), '', $grande ? 8 : 6.5, $grande ? ($inv ? 2 : 3) : ($inv ? 1 : 2)]];
        foreach ($righeTesto as [$testo, $stile, $corpo, $righe]) {
            $this->SetFont('Helvetica', $stile, $corpo);
            $passo = $corpo * .3528 * 1.2;
            foreach ($this->spezza($testo, $spazio, $righe) as $r) {
                $this->SetX($sx);
                $this->Cell($spazio, $passo, $r, 0, 2);
            }
            $this->SetXY($sx, $this->GetY() + .8);
        }
    }

    /** Testo su poche righe; quello che non ci sta finisce con i puntini. @return list<string> */
    private function spezza(string $testo, float $larga, int $massimo): array
    {
        $larga -= 2.2; // margine interno della cella
        $righe = [];
        $riga = '';
        foreach (preg_split('/\s+/', trim($testo), -1, PREG_SPLIT_NO_EMPTY) as $p) {
            while ($this->GetStringWidth($p) > $larga && strlen($p) > 1) { // una parola sola più lunga della riga
                $p = substr($p, 0, -1);
            }
            if ($riga !== '' && $this->GetStringWidth("$riga $p") > $larga) {
                $righe[] = $riga;
                $riga = $p;
            } else {
                $riga = trim("$riga $p");
            }
        }
        $righe = $riga === '' ? $righe : [...$righe, $riga];
        if (count($righe) > $massimo) {
            $ultima = $righe[$massimo - 1];
            while ($ultima !== '' && $this->GetStringWidth("$ultima...") > $larga) {
                $ultima = substr($ultima, 0, -1);
            }
            $righe = [...array_slice($righe, 0, $massimo - 1), rtrim($ultima).'...'];
        }

        return $righe;
    }

    private function codice(string $testo, float $x, float $y, float $lato): void
    {
        $m = Encoder::encode($testo, ErrorCorrectionLevel::M(), 'UTF-8')->getMatrix();
        $q = $lato / $m->getWidth();
        $this->SetFillColor(0);
        for ($r = 0; $r < $m->getHeight(); $r++) {
            // Le caselle nere vicine si disegnano insieme: nessuna riga bianca in stampa.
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
    }
}
