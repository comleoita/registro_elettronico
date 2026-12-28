<?php

namespace App\Services\Aule;

use App\Models\Aule\Edificio;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Cartografia catastale dell'Agenzia delle Entrate, l'unico sfondo usato per il disegno.
 *
 * Il server chiama solo l'indirizzo scritto qui: dal browser arrivano numeri, mai indirizzi. L'immagine scelta per un
 * edificio si conserva, così il disegno funziona anche se il servizio è fermo. Dati con licenza CC BY 4.0: la fonte si cita sempre.
 */
class Catasto
{
    public const SERVIZIO = 'https://wms.cartografia.agenziaentrate.gov.it/inspire/wms/ows01.php';

    public const FONTE = 'Agenzia delle Entrate, cartografia catastale, CC BY 4.0';

    private const LIVELLI = ['CP.CadastralParcel', 'strade', 'acque', 'fabbricati', 'vestizioni'];

    /** Lato in metri della zona che si può chiedere: oltre, il servizio non disegna più le strade. */
    public const LATI = [100, 200, 400, 800, 1600, 4000, 10000];

    private const PIXEL = 2048;

    private const MASSIMO = 12_000_000;

    /**
     * Legge le coordinate scritte dall'utente: "41,9028 12,4964", "41.9028, 12.4964" oppure in gradi, primi e secondi.
     *
     * @return array{0: float, 1: float}|null latitudine e longitudine, solo se cadono in Italia
     */
    public static function coordinate(string $testo): ?array
    {
        $gradi = '(\d{1,2})\s*°\s*(\d{1,2})\s*[\'′’]\s*(\d{1,2}(?:[.,]\d+)?)\s*(?:"|″|”|\'\')?\s*';
        if (preg_match("/^\s*{$gradi}N?[\s,;]*{$gradi}[EO]?\s*$/iu", $testo, $m)) {
            $n = fn ($i) => $m[$i] + $m[$i + 1] / 60 + (float) str_replace(',', '.', $m[$i + 2]) / 3600;
            $c = [$n(1), $n(4)];
        } elseif (preg_match('/^\s*(\d{1,2}\.\d+)\s*[°N]*\s*[,;\s]\s*(\d{1,2}\.\d+)\s*[°E]*\s*$/iu', $testo, $m) || preg_match('/^\s*(\d{1,2},\d+)\s*[;\s]\s*(\d{1,2},\d+)\s*$/u', $testo, $m)) {
            $c = [(float) str_replace(',', '.', $m[1]), (float) str_replace(',', '.', $m[2])];
        } else {
            return null;
        }

        return $c[0] >= 35 && $c[0] <= 47.5 && $c[1] >= 6 && $c[1] <= 19 ? $c : null;
    }

    /**
     * Da latitudine e longitudine ai metri della proiezione UTM (ellissoide GRS80), in cui un quadrato resta un quadrato.
     *
     * @return array{0: int, 1: float, 2: float} fuso, est, nord
     */
    public static function metri(float $lat, float $lon): array
    {
        $fuso = $lon < 12 ? 32 : ($lon < 18 ? 33 : 34);
        $a = 6378137.0;
        $e2 = 0.00669438002290;
        $ep = $e2 / (1 - $e2);
        $f = deg2rad($lat);
        $n = $a / sqrt(1 - $e2 * sin($f) ** 2);
        $t = tan($f) ** 2;
        $c = $ep * cos($f) ** 2;
        $l = cos($f) * deg2rad($lon - ($fuso * 6 - 183));
        $m = $a * ((1 - $e2 / 4 - 3 * $e2 ** 2 / 64 - 5 * $e2 ** 3 / 256) * $f - (3 * $e2 / 8 + 3 * $e2 ** 2 / 32 + 45 * $e2 ** 3 / 1024) * sin(2 * $f)
            + (15 * $e2 ** 2 / 256 + 45 * $e2 ** 3 / 1024) * sin(4 * $f) - (35 * $e2 ** 3 / 3072) * sin(6 * $f));
        $est = 0.9996 * $n * ($l + (1 - $t + $c) * $l ** 3 / 6 + (5 - 18 * $t + $t ** 2 + 72 * $c - 58 * $ep) * $l ** 5 / 120) + 500000;
        $nord = 0.9996 * ($m + $n * tan($f) * ($l ** 2 / 2 + (5 - $t + 9 * $c + 4 * $c ** 2) * $l ** 4 / 24 + (61 - 58 * $t + $t ** 2 + 600 * $c - 330 * $ep) * $l ** 6 / 720));

        return [$fuso, round($est, 1), round($nord, 1)];
    }

    /** I valori possono arrivare dal browser: si accettano solo zone in Italia e lati previsti. */
    public static function valida(int $fuso, float $est, float $nord, int $lato): bool
    {
        return in_array($fuso, [32, 33, 34], true) && in_array($lato, self::LATI, true) && $est > 100_000 && $est < 900_000 && $nord > 3_900_000 && $nord < 5_300_000;
    }

    /** Immagine PNG di un quadrato con il centro indicato. */
    public function immagine(int $fuso, float $est, float $nord, int $lato, int $pixel = 1024): string
    {
        if (! self::valida($fuso, $est, $nord, $lato)) {
            throw new RuntimeException('Zona non valida.');
        }
        $m = $lato / 2;
        $pixel = min($pixel, self::PIXEL);
        try {
            // L'elenco dei certificati di alcune installazioni è vecchio e non conosce quello del servizio: si usano anche quelli del sistema.
            $r = Http::withoutRedirecting()->withOptions(['curl' => [CURLOPT_SSL_OPTIONS => CURLSSLOPT_NATIVE_CA]])->connectTimeout(5)->timeout(25)->withHeaders(['User-Agent' => 'RegistroElettronico'])->get(self::SERVIZIO, [
                'SERVICE' => 'WMS', 'VERSION' => '1.3.0', 'REQUEST' => 'GetMap', 'LAYERS' => implode(',', self::LIVELLI), 'STYLES' => implode(',', array_fill(0, count(self::LIVELLI), 'default')),
                'CRS' => 'EPSG:258'.$fuso, 'BBOX' => implode(',', array_map(fn ($v) => number_format($v, 1, '.', ''), [$est - $m, $nord - $m, $est + $m, $nord + $m])),
                'WIDTH' => $pixel, 'HEIGHT' => $pixel, 'FORMAT' => 'image/png', 'TRANSPARENT' => 'FALSE',
            ]);
        } catch (Throwable) {
            throw new RuntimeException('Il servizio dell\'Agenzia delle Entrate non risponde. Riprova più tardi: intanto si può disegnare senza sfondo.');
        }
        $corpo = $r->body();
        $info = $r->ok() && strlen($corpo) < self::MASSIMO ? @getimagesizefromstring($corpo) : false;
        if (! $info || $info[2] !== IMAGETYPE_PNG || $info[0] !== $pixel) {
            throw new RuntimeException('Il servizio dell\'Agenzia delle Entrate non ha restituito la mappa. Riprova più tardi: intanto si può disegnare senza sfondo.');
        }

        return $corpo;
    }

    /** La stessa zona vista mentre si cerca la scuola non si richiede ogni volta. */
    public function anteprima(int $fuso, float $est, float $nord, int $lato): string
    {
        return base64_decode(Cache::remember("catasto-$fuso-$est-$nord-$lato", 3600, fn () => base64_encode($this->immagine($fuso, $est, $nord, $lato, 768))));
    }

    /** Scarica la mappa definitiva e la conserva insieme all'edificio. */
    public function conserva(Edificio $e, int $fuso, float $est, float $nord, int $lato): void
    {
        $file = 'aule/'.Str::random(40).'.png';
        Storage::put($file, $this->immagine($fuso, $est, $nord, $lato, self::PIXEL));
        $vecchio = $e->mappa['file'] ?? null;
        $e->update(['mappa' => ['file' => $file, 'fuso' => $fuso, 'est' => $est, 'nord' => $nord, 'lato' => $lato, 'il' => today()->format('Y-m-d'), 'x' => $e->mappa['x'] ?? 0, 'y' => $e->mappa['y'] ?? 0, 'gradi' => $e->mappa['gradi'] ?? 0]]);
        if ($vecchio) {
            Storage::delete($vecchio);
        }
    }
}
