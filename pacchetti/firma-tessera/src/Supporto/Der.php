<?php

namespace FirmaTessera\Supporto;

use RuntimeException;

/** Quel poco di ASN.1/DER che serve per firme e certificati. */
class Der
{
    public function __construct(public readonly int $tipo, public readonly string $valore, public readonly string $tutto) {}

    public static function leggi(string $b): self
    {
        return self::uno($b, 0);
    }

    private static function uno(string $b, int $p): self
    {
        $da = $p;
        if (strlen($b) < $p + 2) {
            throw new RuntimeException('Struttura ASN.1 incompleta.');
        }
        $tipo = ord($b[$p++]);
        $n = ord($b[$p++]);
        if ($n > 127) {
            $byte = $n & 127;
            if ($byte === 0 || $byte > 4 || strlen($b) < $p + $byte) {
                throw new RuntimeException('Lunghezza ASN.1 non ammessa.');
            }
            $n = hexdec(bin2hex(substr($b, $p, $byte)));
            $p += $byte;
        }
        if (strlen($b) < $p + $n) {
            throw new RuntimeException('Struttura ASN.1 incompleta.');
        }

        return new self($tipo, substr($b, $p, $n), substr($b, $da, $p + $n - $da));
    }

    /** @return list<self> */
    public function figli(int $salta = 0): array
    {
        $r = [];
        for ($p = $salta; $p < strlen($this->valore); $p += strlen(end($r)->tutto)) {
            $r[] = self::uno($this->valore, $p);
        }

        return $r;
    }

    public static function crea(int $tipo, string ...$parti): string
    {
        $v = implode('', $parti);
        $n = strlen($v);
        $l = $n < 128 ? '' : ltrim(pack('N', $n), "\0");

        return chr($tipo).($l === '' ? chr($n) : chr(128 | strlen($l)).$l).$v;
    }

    /** @return array{nome: string, chiave: string, seriale: string, emittente: string} pezzi di un certificato, in DER */
    public static function certificato(string $der): array
    {
        $t = self::leggi($der)->figli()[0]->figli();
        $i = $t[0]->tipo === 0xA0 ? 1 : 0;

        return ['seriale' => $t[$i]->tutto, 'emittente' => $t[$i + 2]->tutto, 'nome' => $t[$i + 4]->tutto, 'chiave' => substr($t[$i + 5]->figli()[1]->valore, 1)];
    }

    public static function daPem(string $pem): string
    {
        return base64_decode(preg_replace('/-----[^-]+-----|\s+/', '', $pem));
    }

    public static function pem(string $der): string
    {
        return "-----BEGIN CERTIFICATE-----\n".chunk_split(base64_encode($der), 64, "\n")."-----END CERTIFICATE-----\n";
    }
}
