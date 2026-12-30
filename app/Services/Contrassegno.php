<?php

namespace App\Services;

use App\Models\Protocollo\Documento;
use App\Models\Protocollo\Registrazione;
use App\Support\Segreti;
use Illuminate\Support\Facades\Cache;

/**
 * Codici QR in fondo ai PDF protocollati: chi ha solo la carta controlla numero, data e originale.
 * Tutti aprono la pagina di verifica; insieme contengono anche i dati firmati dalla scuola, leggibili senza collegamento.
 */
class Contrassegno
{
    private const PEZZO = 84;

    public static function attivo(): bool
    {
        return impostazione('protocollo_contrassegno') === '1';
    }

    /** Il codice dipende dall'impronta e dalla chiave del registro: non si indovina e non serve conservarlo. */
    public function codice(Documento $d): string
    {
        return $d->id.'-'.substr(hash_hmac('sha256', "contrassegno|{$d->id}|{$d->sha256}", (string) config('app.key')), 0, 20);
    }

    public function trova(string $codice): ?Documento
    {
        $d = preg_match('/^(\d{1,18})-[0-9a-f]{20}$/', $codice, $m) ? Documento::with('registrazione')->find($m[1]) : null;

        return $d && hash_equals($this->codice($d), $codice) ? $d : null;
    }

    /** @return array{testo: string, codici: list<string>} */
    public function per(Documento $d): array
    {
        $r = $d->registrazione;
        $url = route('verifica', $this->codice($d));
        $dati = json_encode(['ente' => impostazione('istituto_codice') ?: nome_scuola(), 'prot' => $r->numero_completo, 'data' => $r->registrata_il->format('Y-m-d H:i:s'), 'sha256' => $d->sha256], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $firmati = self::b64($dati).'.'.self::b64(sodium_crypto_sign_detached($dati, base64_decode($this->chiave())));
        $pezzi = str_split($firmati, self::PEZZO);
        $n = count($pezzi);

        return [
            'testo' => Segnatura::latino("Contrassegno elettronico. Per verificare questo documento inquadra uno dei codici oppure apri\n".route('verifica.form')." e scrivi il codice {$this->codice($d)}"),
            'codici' => array_map(fn ($p, $i) => "$url#".($i + 1)."/$n.$p", $pezzi, array_keys($pezzi)),
        ];
    }

    /** Legge i dati firmati dai codici, incollati in qualsiasi ordine; null se mancano pezzi o la firma non è della scuola. */
    public function leggi(string $testo): ?array
    {
        preg_match_all('~#(\d+)/(\d+)\.([A-Za-z0-9_\-.]+)~', $testo, $m, PREG_SET_ORDER);
        $pezzi = [];
        foreach ($m as [, $i, $n, $p]) {
            $pezzi[(int) $i] = $p;
            $tot = (int) $n;
        }
        ksort($pezzi);
        if (! $pezzi || count($pezzi) !== $tot || substr_count($x = implode('', $pezzi), '.') !== 1) {
            return null;
        }
        [$dati, $firma] = array_map(fn ($v) => (string) base64_decode(strtr($v, '-_', '+/')), explode('.', $x));
        if (strlen($firma) !== SODIUM_CRYPTO_SIGN_BYTES || ! sodium_crypto_sign_verify_detached($firma, $dati, base64_decode($this->pubblica()))) {
            return null;
        }

        return json_decode($dati, true);
    }

    public function pubblica(): string
    {
        return base64_encode(sodium_crypto_sign_publickey_from_secretkey(base64_decode($this->chiave())));
    }

    private function chiave(): string
    {
        return Segreti::leggi('protocollo_contrassegno_chiave') ?? Cache::lock('chiave-contrassegno', 10)->block(5, function () {
            if ($c = Segreti::leggi('protocollo_contrassegno_chiave')) {
                return $c;
            }
            $c = base64_encode(sodium_crypto_sign_secretkey(sodium_crypto_sign_keypair()));
            Segreti::scrivi('protocollo_contrassegno_chiave', $c);

            return $c;
        });
    }

    private static function b64(string $v): string
    {
        return rtrim(strtr(base64_encode($v), '+/', '-_'), '=');
    }

    /** Che cosa può leggere chi ha in mano la copia: il file solo se non è riservato. */
    public static function libero(Registrazione $r): bool
    {
        return ! $r->eRiservata() && ! $r->annullata_il && ! $r->sigillata() && ! $r->scartata_il;
    }
}
