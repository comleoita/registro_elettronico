<?php

namespace App\Services\Giornalino;

use App\Models\Sito\File;
use Dompdf\Cpdf;
use Illuminate\Support\Facades\Storage;

/** Disegna i segni del Compositore: il PDF del numero e l'immagine della prima pagina. */
class Stampa
{
    private const PT = 2.834646;

    /** Punti per pollice delle immagini nel PDF: bastano per la stampa e tengono il file leggero. */
    private const DPI = 200;

    /** @var list<string> */
    private array $provvisori = [];

    public function __construct(private array $doc, private Compositore $compositore) {}

    public function __destruct()
    {
        array_map(fn ($f) => @unlink($f), $this->provvisori);
    }

    public function pdf(string $titolo, string $autore): string
    {
        [$l, $a] = Documento::FORMATI[$this->doc['formato']];
        $cartella = storage_path('framework/cache/caratteri');
        if (! is_dir($cartella)) {
            @mkdir($cartella, 0775, true);
        }
        $pdf = new Cpdf([0, 0, $l * self::PT, $a * self::PT], true, $cartella, sys_get_temp_dir());
        $pdf->addInfo('Title', $titolo);
        $pdf->addInfo('Author', $autore);
        $pdf->addInfo('Creator', 'Registro elettronico');
        $y = fn (float $v) => ($a - $v) * self::PT;
        foreach ($this->compositore->pagine() as $n => $p) {
            if ($n) {
                $pdf->newPage();
            }
            foreach ($this->segni($p, $l, $a) as $s) {
                switch ($s[0]) {
                    case 't':
                        $pdf->selectFont(Caratteri::file($s[4]), '', true, true);
                        $pdf->setColor(self::rgb($s[6]), true);
                        $pdf->addText($s[1] * self::PT, $y($s[2]), $s[5], $s[3]);
                        break;
                    case 'r':
                        $pdf->setColor(self::rgb($s[5]), true);
                        $pdf->filledRectangle($s[1] * self::PT, $y($s[2] + $s[4]), $s[3] * self::PT, $s[4] * self::PT);
                        break;
                    case 'b':
                        $pdf->setStrokeColor(self::rgb($s[5]), true);
                        $pdf->setLineStyle($s[6] * self::PT, 'butt', 'miter', []);
                        $pdf->rectangle($s[1] * self::PT, $y($s[2] + $s[4]), $s[3] * self::PT, $s[4] * self::PT);
                        break;
                    case 'l':
                        $pdf->setStrokeColor(self::rgb($s[5]), true);
                        $pdf->setLineStyle($s[6] * self::PT, 'butt', 'miter', []);
                        $pdf->line($s[1] * self::PT, $y($s[2]), $s[3] * self::PT, $y($s[4]));
                        break;
                    case 'i':
                        if ($f = $this->perStampa($s[1], $s[8], $s[9])) {
                            $pdf->saveState();
                            $pdf->clippingRectangle($s[2] * self::PT, $y($s[3] + $s[5]), $s[4] * self::PT, $s[5] * self::PT);
                            $dove = [$s[6] * self::PT, $y($s[7] + $s[9]), $s[8] * self::PT, $s[9] * self::PT];
                            str_ends_with($f, '.png') ? $pdf->addPngFromFile($f, ...$dove) : $pdf->addJpegFromFile($f, ...$dove);
                            $pdf->restoreState();
                        }
                }
            }
        }

        return $pdf->output();
    }

    /** Lo sfondo, poi i riquadri nell'ordine in cui sono sovrapposti, infine testatina e piè di pagina. */
    private function segni(array $pagina, float $l, float $a): array
    {
        return array_merge($pagina['sfondo'] ? [['r', 0, 0, $l, $a, $pagina['sfondo']]] : [], ...array_column($pagina['blocchi'], 'segni'), ...[$pagina['fisse']]);
    }

    /** @return list<float> */
    private static function rgb(string $c): array
    {
        return array_map(fn ($i) => hexdec(substr($c, $i, 2)) / 255, [1, 3, 5]);
    }

    private function apri(int $id): ?\GdImage
    {
        /** @var File|null $f */
        $f = $this->compositore->immagini()->get($id);

        return $f && ($i = @imagecreatefromstring((string) Storage::get($f->percorso))) ? $i : null;
    }

    /** Copia provvisoria alla misura giusta. Resta PNG solo se ha parti trasparenti, come molti loghi. */
    private function perStampa(int $id, float $mmLarga, float $mmAlta): ?string
    {
        $chiave = $id.'-'.round($mmLarga).'x'.round($mmAlta);
        if (isset($this->provvisori[$chiave])) {
            return $this->provvisori[$chiave];
        }
        if (! $i = $this->apri($id)) {
            return null;
        }
        if (! imageistruecolor($i)) {
            imagepalettetotruecolor($i);
        }
        $l = min(imagesx($i), max(1, (int) round($mmLarga / 25.4 * self::DPI)));
        if ($l < imagesx($i)) {
            imagealphablending($i, false);
            $i = imagescale($i, $l, max(1, (int) round(imagesy($i) * $l / imagesx($i))), IMG_BICUBIC) ?: $i;
        }
        $trasparente = self::trasparente($i);
        $file = tempnam(sys_get_temp_dir(), 'gio');
        @unlink($file);
        $file .= $trasparente ? '.png' : '.jpg';
        if ($trasparente) {
            imagesavealpha($i, true);
            imagepng($i, $file);
        } else {
            imageinterlace($i, false);
            imagejpeg($i, $file, 85);
        }

        return $this->provvisori[$chiave] = $file;
    }

    private static function trasparente(\GdImage $i): bool
    {
        [$l, $a] = [imagesx($i), imagesy($i)];
        for ($r = 0; $r < 40; $r++) {
            for ($c = 0; $c < 40; $c++) {
                if ((imagecolorat($i, (int) (($l - 1) * $c / 39), (int) (($a - 1) * $r / 39)) >> 24 & 127) > 3) {
                    return true;
                }
            }
        }

        return false;
    }

    /** La prima pagina come immagine JPEG, per l'elenco dei numeri. Null se il server non sa disegnare i caratteri. */
    public function copertina(int $larga = 900): ?string
    {
        if (! function_exists('imagettftext')) {
            return null;
        }
        [$l, $a] = Documento::FORMATI[$this->doc['formato']];
        $k = $larga / $l;
        $g = imagecreatetruecolor($larga, (int) round($a * $k));
        $colore = fn (string $c) => imagecolorallocate($g, ...array_map(fn ($v) => (int) round($v * 255), self::rgb($c)));
        imagefill($g, 0, 0, $colore('#ffffff'));
        $q = fn (float $v) => (int) round($v * $k);
        foreach ($this->segni($this->compositore->pagine()[0], $l, $a) as $s) {
            switch ($s[0]) {
                case 't':
                    imagettftext($g, $s[5] * Caratteri::MM * $k * .75, 0, $q($s[1]), $q($s[2]), $colore($s[6]), Caratteri::file($s[4]).'.ttf', $s[3]);
                    break;
                case 'r':
                    imagefilledrectangle($g, $q($s[1]), $q($s[2]), $q($s[1] + $s[3]) - 1, $q($s[2] + $s[4]) - 1, $colore($s[5]));
                    break;
                case 'b':
                    imagesetthickness($g, max(1, $q($s[6])));
                    imagerectangle($g, $q($s[1]), $q($s[2]), $q($s[1] + $s[3]), $q($s[2] + $s[4]), $colore($s[5]));
                    break;
                case 'l':
                    imagesetthickness($g, max(1, $q($s[6])));
                    imageline($g, $q($s[1]), $q($s[2]), $q($s[3]), $q($s[4]), $colore($s[5]));
                    break;
                case 'i':
                    if ($i = $this->apri($s[1])) {
                        // Solo la parte che si vede nel riquadro.
                        [$x, $y] = [max($s[2], $s[6]), max($s[3], $s[7])];
                        [$w, $h] = [min($s[2] + $s[4], $s[6] + $s[8]) - $x, min($s[3] + $s[5], $s[7] + $s[9]) - $y];
                        [$px, $py] = [imagesx($i) / $s[8], imagesy($i) / $s[9]];
                        imagecopyresampled($g, $i, $q($x), $q($y), (int) (($x - $s[6]) * $px), (int) (($y - $s[7]) * $py), max(1, $q($w)), max(1, $q($h)), max(1, (int) ($w * $px)), max(1, (int) ($h * $py)));
                    }
            }
        }
        ob_start();
        imagejpeg($g, null, 85);

        return (string) ob_get_clean();
    }
}
