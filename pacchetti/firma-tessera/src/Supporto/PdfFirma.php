<?php

namespace FirmaTessera\Supporto;

use FPDF;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Firma dentro un PDF (PAdES): si aggiunge solo in fondo, così il documento e le firme già presenti non cambiano.
 * I PDF protetti, certificati contro le modifiche o rovinati danno errore: per quelli si usa il formato .p7m.
 */
class PdfFirma
{
    /** Spazio per la firma, in byte. */
    private const POSTO = 15000;

    /** Segna i campi aggiunti da qui, per mettere le scritte una sopra l'altra. */
    private const SEGNO = '/FirmaTessera true';

    /** Altezza di una riga della scritta, in punti. */
    private const RIGA = 8.5;

    /**
     * PDF con il posto per la firma ancora vuoto. Con gli stessi dati esce sempre lo stesso file.
     *
     * @param  ?string  $scritta  riga visibile, con ":nome" al posto della persona; null per una firma senza scritta
     */
    public static function prepara(string $pdf, string $nome, string $motivo, int $quando, ?string $scritta = null, float $margine = 13): string
    {
        $f = new LettorePdf($pdf);
        $radice = LettorePdf::riferimento($f->coda['Root'] ?? '') ?? throw new RuntimeException('PDF senza catalogo.');
        $catalogo = LettorePdf::dizionario($f->oggetto($radice));
        if (isset($catalogo['Perms']) && isset(LettorePdf::dizionario($f->risolvi($catalogo['Perms']))['DocMDP'])) {
            throw new RuntimeException('Il PDF è certificato e può non ammettere altre firme.');
        }
        $firma = $f->libero();
        $campo = $firma + 1;
        $oggetti = [];

        $modulo = isset($catalogo['AcroForm']) ? LettorePdf::dizionario($f->risolvi($catalogo['AcroForm'])) : [];
        if (isset($modulo['XFA'])) {
            throw new RuntimeException('Il PDF contiene un modulo XFA.');
        }
        $modulo['Fields'] = self::accoda($f, $modulo['Fields'] ?? '[]', $campo);
        $modulo['SigFlags'] = (string) ((int) ($modulo['SigFlags'] ?? 0) | 3);
        if ($n = LettorePdf::riferimento($catalogo['AcroForm'] ?? '')) {
            $oggetti[$n] = LettorePdf::scrivi($modulo);
        } else {
            $catalogo['AcroForm'] = LettorePdf::scrivi($modulo);
            $oggetti[$radice] = LettorePdf::scrivi($catalogo);
        }

        [$np, $pagina, $eredita] = self::ultimaPagina($f, $catalogo['Pages'] ?? '') ?? throw new RuntimeException('Il PDF non ha pagine.');
        $pagina['Annots'] = self::accoda($f, $pagina['Annots'] ?? '[]', $campo);
        $oggetti[$np] = LettorePdf::scrivi($pagina);

        $testo = $scritta === null ? null : str_replace(':nome', mb_strtoupper($nome), $scritta);
        [$riquadro, $aspetto] = $testo === null
            ? ['0 0 0 0', "<</Type /XObject /Subtype /Form /BBox [0 0 0 0] /Resources <<>> /Length 0>>\nstream\n\nendstream"]
            : self::scritta($testo, $eredita, $margine, substr_count($pdf, self::SEGNO));
        $segno = str_repeat('*', 40);
        $oggetti[$firma] = '<</Type /Sig /Filter /Adobe.PPKLite /SubFilter /ETSI.CAdES.detached /ByteRange ['.$segno.'] /Contents <'.str_repeat('0', self::POSTO * 2).'> /Name '.self::testo($nome).($motivo === '' ? '' : ' /Reason '.self::testo($motivo)).' /M (D:'.gmdate('YmdHis', $quando).'Z)>>';
        $oggetti[$campo] = '<</Type /Annot /Subtype /Widget /FT /Sig '.self::SEGNO.' /T '.self::testo("Firma $campo - ".str_replace('.', '', $nome)).' /TU '.self::testo($testo ?? "Firma di $nome")." /V $firma 0 R /P $np {$f->generazione($np)} R /Rect [$riquadro] /AP <</N ".($campo + 1).' 0 R>> /F 132>>';
        $oggetti[$campo + 1] = $aspetto;

        $file = self::aggiungi($f, $oggetti);
        $da = strpos($file, '/ByteRange ['.$segno.'] /Contents <', strlen($pdf));
        $posto = $da + strlen('/ByteRange ['.$segno.'] /Contents ');
        $dopo = $posto + self::POSTO * 2 + 2;

        return substr_replace($file, '['.str_pad("0 $posto $dopo ".(strlen($file) - $dopo), 40).']', $da + strlen('/ByteRange '), 42);
    }

    private static function accoda(LettorePdf $f, string $elenco, int $campo): string
    {
        $v = $f->risolvi($elenco);

        return '['.implode(' ', [...($v === 'null' ? [] : LettorePdf::elenco($v)), "$campo 0 R"]).']';
    }

    /**
     * @param  array<string, string>  $eredita  misure scritte sui gruppi di pagine che la contengono
     * @return array{0: int, 1: array<string, string>, 2: array<string, string>}|null numero, dizionario, misure della pagina
     */
    private static function ultimaPagina(LettorePdf $f, string $dove, array $eredita = [], array &$viste = []): ?array
    {
        $n = LettorePdf::riferimento($dove);
        if ($n === null || isset($viste[$n])) {
            throw new RuntimeException('Pagine del PDF non riconosciute.');
        }
        $viste[$n] = true;
        $d = LettorePdf::dizionario($f->oggetto($n));
        foreach (['MediaBox', 'CropBox', 'Rotate'] as $voce) {
            isset($d[$voce]) && $eredita[$voce] = $f->risolvi($d[$voce]);
        }
        if (! isset($d['Kids'])) {
            return [$n, $d, $eredita];
        }
        foreach (array_reverse(LettorePdf::elenco($f->risolvi($d['Kids']))) as $figlio) {
            if ($r = self::ultimaPagina($f, $figlio, $eredita, $viste)) {
                return $r;
            }
        }

        return null;
    }

    /** @param array<int, string> $oggetti */
    private static function aggiungi(LettorePdf $f, array $oggetti): string
    {
        ksort($oggetti);
        $file = str_ends_with($f->pdf, "\n") ? $f->pdf : "$f->pdf\n";
        $nuovi = max(array_keys($oggetti));
        $prima = $f->libero();
        $indice = [];
        foreach ($oggetti as $n => $o) {
            $g = $n < $prima ? $f->generazione($n) : 0;
            $indice[$n] = [strlen($file), $g];
            $file .= "$n $g obj\n$o\nendobj\n";
        }
        $xref = strlen($file);
        $coda = array_intersect_key($f->coda, ['Root' => 1, 'Info' => 1, 'ID' => 1]) + ['Prev' => (string) $f->ultimo];
        if ($f->compresso) {
            $indice[++$nuovi] = [$xref, 0];
            $dati = $gruppi = '';
            foreach ($indice as $n => [$dove, $g]) {
                $dati .= "\x01".pack('Nn', $dove, $g);
                $gruppi .= "$n 1 ";
            }
            $file .= "$nuovi 0 obj\n".LettorePdf::scrivi(['Type' => '/XRef', 'Size' => (string) ($nuovi + 1), 'W' => '[1 4 2]', 'Index' => '['.trim($gruppi).']', 'Length' => (string) strlen($dati)] + $coda)."\nstream\n$dati\nendstream\nendobj\n";
        } else {
            $file .= "xref\n";
            foreach ($indice as $n => [$dove, $g]) {
                $file .= sprintf("%d 1\n%010d %05d n \n", $n, $dove, $g);
            }
            $file .= "trailer\n".LettorePdf::scrivi(['Size' => (string) ($nuovi + 1)] + $coda)."\n";
        }

        return $file."startxref\n$xref\n%%EOF\n";
    }

    private static function testo(string $t): string
    {
        return '<FEFF'.strtoupper(bin2hex(mb_convert_encoding($t, 'UTF-16BE', 'UTF-8'))).'>';
    }

    /**
     * @param  array<string, string>  $misure  della pagina
     * @return array{0: string, 1: string} posizione sulla pagina e disegno della scritta
     */
    private static function scritta(string $testo, array $misure, float $margine, int $gia): array
    {
        $t = preg_replace_callback('/[^\x20-\x7E]/u', function ($m) {
            $c = mb_convert_encoding($m[0], 'Windows-1252', 'UTF-8');

            return $c === '?' ? preg_replace('/[^\x20-\x7E]/', '?', Str::ascii($m[0])) : $c;
        }, $testo);
        $box = array_map(floatval(...), LettorePdf::elenco($misure['CropBox'] ?? $misure['MediaBox'] ?? '[0 0 595.28 841.89]'));
        if (count($box) !== 4) {
            throw new RuntimeException('Misure della pagina non riconosciute.');
        }
        [$x1, $y1, $x2, $y2] = [min($box[0], $box[2]), min($box[1], $box[3]), max($box[0], $box[2]), max($box[1], $box[3])];
        $gira = (((int) ($misure['Rotate'] ?? 0)) % 360 + 360) % 360;
        // Larghezza come la vede chi legge, quindi dopo la rotazione della pagina.
        $larga = $gira % 180 ? $y2 - $y1 : $x2 - $x1;

        $metro = new FPDF('P', 'pt');
        $metro->SetFont('Times', '', 10);
        $lunga = max($metro->GetStringWidth($t) / 10, 0.1);
        $corpo = max(1, min(self::RIGA, ($larga - 40) / $lunga));
        $w = $lunga * $corpo;
        $h = self::RIGA;
        $u = ($larga - $w) / 2;
        $v = $margine + $h * $gia;
        [$rx, $ry, $rw, $rh, $matrice] = match ($gira) {
            90 => [$x2 - $v - $h, $y1 + $u, $h, $w, '0 1 -1 0 0 0'],
            180 => [$x2 - $u - $w, $y2 - $v - $h, $w, $h, '-1 0 0 -1 0 0'],
            270 => [$x1 + $v, $y2 - $u - $w, $h, $w, '0 -1 1 0 0 0'],
            default => [$x1 + $u, $y1 + $v, $w, $h, '1 0 0 1 0 0'],
        };
        $disegno = sprintf('BT /F1 %.2F Tf 0 g 0 2 Td (%s) Tj ET', $corpo, strtr($t, ['\\' => '\\\\', '(' => '\\(', ')' => '\\)']));

        return [
            sprintf('%.2F %.2F %.2F %.2F', $rx, $ry, $rx + $rw, $ry + $rh),
            sprintf('<</Type /XObject /Subtype /Form /BBox [0 0 %.2F %.2F] /Matrix [%s] /Resources <</Font <</F1 <</Type /Font /Subtype /Type1 /BaseFont /Times-Roman /Encoding /WinAnsiEncoding>>>>>> /Length %d>>', $w, $h, $matrice, strlen($disegno))."\nstream\n$disegno\nendstream",
        ];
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
