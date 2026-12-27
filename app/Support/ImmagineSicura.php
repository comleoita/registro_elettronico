<?php

namespace App\Support;

use RuntimeException;
use Throwable;

/**
 * Ogni immagine ricevuta si decodifica e si ridisegna da capo: del file originale restano solo i punti.
 * Codice nascosto, dati aggiunti in fondo, posizione e apparecchio non arrivano mai nell'archivio.
 * Se qualcosa non torna l'immagine si rifiuta: l'originale non si conserva in nessun caso.
 */
class ImmagineSicura
{
    private const TIPI = [IMAGETYPE_JPEG => 'image/jpeg', IMAGETYPE_PNG => 'image/png', IMAGETYPE_GIF => 'image/gif', IMAGETYPE_WEBP => 'image/webp'];

    /** Un file di pochi kB può dichiarare dimensioni enormi per esaurire la memoria. */
    private const PUNTI = 40_000_000;

    private const LATO_MASSIMO = 12000;

    /** @return array{dati: string, mime: string, estensione: string} */
    public static function rifai(string $dati, int $lato): array
    {
        $info = @getimagesizefromstring($dati);
        $mime = self::TIPI[$info[2] ?? 0] ?? null;
        if (! $mime || (new \finfo(FILEINFO_MIME_TYPE))->buffer($dati) !== $mime) {
            throw new RuntimeException('Il file non è un\'immagine valida: si accettano JPG, PNG, GIF e WebP.');
        }
        [$l, $a] = $info;
        if ($l < 1 || $a < 1 || max($l, $a) > self::LATO_MASSIMO || $l * $a > self::PUNTI) {
            throw new RuntimeException('L\'immagine è troppo grande: riducila sotto i 40 milioni di punti.');
        }
        self::memoria($l * $a * 9);
        try {
            $img = @imagecreatefromstring($dati);
        } catch (Throwable) {
            $img = false;
        }
        if (! $img) {
            throw new RuntimeException('L\'immagine è danneggiata o di un tipo non leggibile: salvala di nuovo in JPG o PNG.');
        }
        $giri = $mime === 'image/jpeg' ? ([3 => 180, 6 => -90, 8 => 90][self::orientamento($dati)] ?? 0) : 0;
        if ($giri) {
            $img = imagerotate($img, $giri, 0);
        }
        if (max(imagesx($img), imagesy($img)) > $lato) {
            $scala = $lato / max(imagesx($img), imagesy($img));
            $img = imagescale($img, max(1, (int) round(imagesx($img) * $scala)), max(1, (int) round(imagesy($img) * $scala)));
        }
        imagepalettetotruecolor($img);
        imagealphablending($img, false);
        imagesavealpha($img, true);
        ob_start();
        // Le GIF diventano PNG: resta il primo fotogramma.
        $ok = match ($mime) {
            'image/jpeg' => imagejpeg($img, null, 84), 'image/webp' => imagewebp($img, null, 84), default => imagepng($img, null, 7)
        };
        $nuova = (string) ob_get_clean();
        if (! $ok || $nuova === '') {
            throw new RuntimeException('Non è stato possibile elaborare l\'immagine.');
        }
        $mime = $mime === 'image/gif' ? 'image/png' : $mime;

        return ['dati' => $nuova, 'mime' => $mime, 'estensione' => ['image/jpeg' => 'jpg', 'image/webp' => 'webp', 'image/png' => 'png'][$mime]];
    }

    private static function orientamento(string $dati): int
    {
        if (! function_exists('exif_read_data')) {
            return 1;
        }
        $f = fopen('php://temp', 'r+b');
        fwrite($f, $dati);
        rewind($f);
        $e = @exif_read_data($f);
        fclose($f);

        return is_array($e) && is_int($e['Orientation'] ?? null) ? $e['Orientation'] : 1;
    }

    /** Alza il limite solo per questa richiesta, e solo se serve. */
    private static function memoria(int $serve): void
    {
        $limite = ini_parse_quantity((string) ini_get('memory_limit'));
        $serve += memory_get_usage() + 32_000_000;
        if ($limite > 0 && $limite < $serve && @ini_set('memory_limit', (string) $serve) === false) {
            throw new RuntimeException('L\'immagine è troppo grande per questo server: riducila e riprova.');
        }
    }
}
