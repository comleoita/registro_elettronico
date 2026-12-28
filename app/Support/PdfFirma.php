<?php

namespace App\Support;

use RuntimeException;

/**
 * Firma dentro un PDF (PAdES): si aggiunge solo in fondo, così il documento e le firme già presenti non cambiano.
 * Vale per i PDF con indice classico, come quelli che escono dal registro; per gli altri si usa il formato .p7m.
 */
class PdfFirma
{
    /** Spazio per la firma, in byte. */
    private const POSTO = 15000;

    /** @var array<int, int> oggetto => posizione */
    private array $indice = [];

    private string $coda = '';

    private int $ultimo;

    private function __construct(private string $pdf)
    {
        if (! preg_match_all('/startxref\s+(\d+)\s+%%EOF/', $pdf, $m)) {
            throw new RuntimeException('PDF senza indice.');
        }
        $this->ultimo = $da = (int) end($m[1]);
        for ($giri = 0; $da !== null && $giri < 50; $giri++) {
            $da = $this->sezione($da);
        }
        if (str_contains($this->coda, '/Encrypt')) {
            throw new RuntimeException('PDF protetto.');
        }
    }

    private function sezione(int $da): ?int
    {
        if (! preg_match('/\Gxref\s+/', $this->pdf, $m, 0, $da)) {
            throw new RuntimeException('Indice del PDF non classico.');
        }
        $p = $da + strlen($m[0]);
        while (preg_match('/\G(\d+) (\d+)\s*[\r\n]+/', $this->pdf, $m, 0, $p)) {
            $p += strlen($m[0]);
            for ($i = 0; $i < (int) $m[2]; $i++, $p += 20) {
                $riga = substr($this->pdf, $p, 20);
                if ($riga[17] === 'n') {
                    $this->indice[(int) $m[1] + $i] ??= (int) substr($riga, 0, 10);
                }
            }
        }
        if (! preg_match('/\G\s*trailer\s*(<<.*?>>)\s*startxref/s', $this->pdf, $m, 0, $p) || str_contains($m[1], '/XRefStm')) {
            throw new RuntimeException('Indice del PDF non classico.');
        }
        $this->coda = $this->coda ?: $m[1];

        return preg_match('/\/Prev (\d+)/', $m[1], $x) ? (int) $x[1] : null;
    }

    private function oggetto(int $n): string
    {
        $da = $this->indice[$n] ?? throw new RuntimeException('Oggetto del PDF mancante.');
        $a = strpos($this->pdf, 'endobj', $da);
        if (! preg_match('/\G'.$n.' 0 obj\s*(<<.*>>)\s*$/s', substr($this->pdf, 0, (int) $a), $m, 0, $da)) {
            throw new RuntimeException('Oggetto del PDF non riconosciuto.');
        }

        return $m[1];
    }

    private static function riferimento(string $dizionario, string $voce): int
    {
        return preg_match('/\/'.$voce.'\s*\[?\s*(\d+) 0 R/', $dizionario, $m) ? (int) $m[1] : throw new RuntimeException("Nel PDF manca $voce.");
    }

    private static function aggiungi(string $dizionario, string $voce): string
    {
        return substr($dizionario, 0, strrpos($dizionario, '>>')).$voce.'>>';
    }

    private static function testo(string $t): string
    {
        return '<FEFF'.strtoupper(bin2hex(mb_convert_encoding($t, 'UTF-16BE', 'UTF-8'))).'>';
    }

    /** PDF con il posto per la firma ancora vuoto. Con gli stessi dati esce sempre lo stesso file. */
    public static function prepara(string $pdf, string $nome, string $motivo, int $quando): string
    {
        $f = new self($pdf);
        preg_match('/\/Size (\d+)/', $f->coda, $m) || throw new RuntimeException('PDF senza dimensione.');
        $firma = (int) $m[1];
        $campo = $firma + 1;
        $radice = self::riferimento($f->coda, 'Root');
        $catalogo = $f->oggetto($radice);
        if (preg_match('/\/AcroForm <<\/Fields \[([^\]]*)\] \/SigFlags 3>>/', $catalogo, $a)) {
            $catalogo = str_replace($a[0], "/AcroForm <</Fields [{$a[1]} $campo 0 R] /SigFlags 3>>", $catalogo);
        } elseif (str_contains($catalogo, '/AcroForm')) {
            throw new RuntimeException('Il PDF contiene già un modulo.');
        } else {
            $catalogo = self::aggiungi($catalogo, "\n/AcroForm <</Fields [$campo 0 R] /SigFlags 3>>\n");
        }
        $np = self::riferimento($catalogo, 'Pages');
        for ($i = 0; ! preg_match('/\/Type\s*\/Page\b(?!s)/', $pagina = $f->oggetto($np)); $i++) {
            $i < 20 || throw new RuntimeException('Pagine del PDF non riconosciute.');
            $np = self::riferimento($pagina, 'Kids');
        }
        if (preg_match('/\/Annots\s*\[([^\]]*)\]/', $pagina, $a)) {
            $pagina = str_replace($a[0], "/Annots [{$a[1]} $campo 0 R]", $pagina);
        } elseif (str_contains($pagina, '/Annots')) {
            throw new RuntimeException('Annotazioni del PDF non riconosciute.');
        } else {
            $pagina = self::aggiungi($pagina, "\n/Annots [$campo 0 R]\n");
        }

        $segno = str_repeat('*', 40);
        $oggetti = [
            $firma => '<</Type /Sig /Filter /Adobe.PPKLite /SubFilter /ETSI.CAdES.detached /ByteRange ['.$segno.'] /Contents <'.str_repeat('0', self::POSTO * 2).'> /Name '.self::testo($nome).' /Reason '.self::testo($motivo).' /M (D:'.gmdate('YmdHis', $quando).'Z)>>',
            $campo => "<</Type /Annot /Subtype /Widget /FT /Sig /T (Firma$campo) /V $firma 0 R /P $np 0 R /Rect [0 0 0 0] /F 132>>",
            $np => $pagina, $radice => $catalogo,
        ];
        ksort($oggetti);
        $file = str_ends_with($pdf, "\n") ? $pdf : "$pdf\n";
        $indice = '';
        foreach ($oggetti as $n => $o) {
            $indice .= sprintf("%d 1\n%010d 00000 n \n", $n, strlen($file));
            $file .= "$n 0 obj\n$o\nendobj\n";
        }
        $xref = strlen($file);
        $info = preg_match('/\/Info \d+ 0 R/', $f->coda, $m) ? $m[0] : '';
        $file .= "xref\n{$indice}trailer\n<</Size ".($campo + 1)." /Root $radice 0 R $info /Prev {$f->ultimo}>>\nstartxref\n$xref\n%%EOF\n";

        $da = strpos($file, '/Contents <'.str_repeat('0', 64), strlen($pdf)) + 10;
        $a = $da + self::POSTO * 2 + 2;

        return str_replace("[$segno]", '['.str_pad("0 $da $a ".(strlen($file) - $a), 40).']', $file);
    }

    public static function inserisci(string $pronto, string $cms): string
    {
        $f = self::ultima($pronto) ?? throw new RuntimeException('Manca il posto per la firma.');
        $esa = bin2hex($cms);
        if (strlen($esa) > $f['a'] - $f['da'] - 2) {
            throw new RuntimeException('La firma è troppo grande per questo documento.');
        }

        return substr_replace($pronto, $esa, $f['da'] + 1, strlen($esa));
    }

    /** @return array{da: int, a: int, contenuto: string, cms: string}|null l'ultima firma, solo se copre tutto il file */
    public static function ultima(string $pdf): ?array
    {
        preg_match_all('/\/ByteRange\s*\[\s*0\s+(\d+)\s+(\d+)\s+(\d+)\s*\]/', $pdf, $tutte, PREG_SET_ORDER);
        foreach ($tutte as [, $da, $a, $n]) {
            [$da, $a, $n] = [(int) $da, (int) $a, (int) $n];
            if ($a + $n !== strlen($pdf) || $a <= $da + 2 || $pdf[$da] !== '<' || $pdf[$a - 1] !== '>') {
                continue;
            }
            $esa = preg_replace('/\s+/', '', substr($pdf, $da + 1, $a - $da - 2));
            if (! ctype_xdigit($esa) || strlen($esa) % 2) {
                continue;
            }

            return ['da' => $da, 'a' => $a, 'contenuto' => substr($pdf, 0, $da).substr($pdf, $a), 'cms' => hex2bin($esa)];
        }

        return null;
    }
}
