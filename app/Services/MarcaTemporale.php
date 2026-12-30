<?php

namespace App\Services;

use App\Models\Protocollo\Marca;
use App\Support\Segreti;
use FirmaTessera\Supporto\Der;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

/** Chiede una marca temporale (RFC 3161) al servizio scelto dalla scuola: al fornitore arriva solo l'impronta, mai il documento. */
class MarcaTemporale
{
    private const SHA256 = "\x06\x09\x60\x86\x48\x01\x65\x03\x04\x02\x01";

    public static function attiva(): bool
    {
        return (bool) impostazione('marca_url');
    }

    /** Marca il file di un documento o di un registro giornaliero. */
    public function marca(Model $oggetto): Marca
    {
        // La lettura controlla che il file corrisponda ancora alla sua impronta.
        $sha = hash('sha256', $oggetto->contenuto());
        $m = $this->chiedi($sha);

        return Marca::create($m + ['oggetto_type' => $oggetto->getMorphClass(), 'oggetto_id' => $oggetto->getKey(), 'sha256' => $sha]);
    }

    /** @return array{ora: Carbon, autorita: string, seriale: string, token: string} */
    public function chiedi(string $sha256): array
    {
        $url = (string) impostazione('marca_url');
        if (! str_starts_with($url, 'https://')) {
            throw new RuntimeException('Il servizio di marca temporale non è configurato.');
        }
        $nonce = "\x01".random_bytes(8);
        $impronta = Der::crea(0x30, Der::crea(0x30, self::SHA256, "\x05\x00"), Der::crea(4, hex2bin($sha256)));
        $domanda = Der::crea(0x30, "\x02\x01\x01", $impronta, Der::crea(2, $nonce), "\x01\x01\xff");
        try {
            $h = Http::connectTimeout(5)->timeout(20)->withOptions(['allow_redirects' => false])->accept('application/timestamp-reply');
            if ($utente = impostazione('marca_utente')) {
                $h->withBasicAuth($utente, (string) Segreti::leggi('marca_password'));
            }
            $r = $h->withBody($domanda, 'application/timestamp-query')->post($url);
        } catch (Throwable $e) {
            report($e);
            throw new RuntimeException('Il servizio di marca temporale non risponde.');
        }
        if (! $r->successful()) {
            throw new RuntimeException('Il servizio di marca temporale ha rifiutato la richiesta (errore '.$r->status().').');
        }
        try {
            return $this->leggi($r->body(), $sha256, $nonce);
        } catch (RuntimeException $e) {
            throw new RuntimeException('Marca temporale non valida: '.$e->getMessage());
        }
    }

    private function leggi(string $risposta, string $sha256, string $nonce): array
    {
        [$stato, $token] = [...Der::leggi($risposta)->figli(), null, null];
        if (! $token || ord($stato->figli()[0]->valore) > 1) {
            throw new RuntimeException('il servizio non l\'ha rilasciata.');
        }
        $dir = storage_path('framework/cache/marca-'.bin2hex(random_bytes(8)));
        mkdir($dir, 0700, true);
        try {
            file_put_contents("$dir/token", $token->tutto);
            while (openssl_error_string());
            if (openssl_cms_verify("$dir/token", OPENSSL_CMS_NOVERIFY | OPENSSL_CMS_BINARY, "$dir/chi", [], null, "$dir/dati", null, null, OPENSSL_ENCODING_DER) !== true) {
                throw new RuntimeException('la firma del servizio non corrisponde.');
            }
            $dati = Der::leggi((string) file_get_contents("$dir/dati"))->figli();
            $chi = openssl_x509_parse((string) @file_get_contents("$dir/chi")) ?: throw new RuntimeException('manca il certificato del servizio.');
        } finally {
            File::deleteDirectory($dir);
        }
        // Versione, regole, impronta, numero, ora, poi campi facoltativi fra cui il numero casuale mandato con la domanda.
        if (! hash_equals(hex2bin($sha256), $dati[2]->figli()[1]->valore)) {
            throw new RuntimeException('riguarda un altro documento.');
        }
        if (! collect(array_slice($dati, 5))->contains(fn ($x) => $x->tipo === 2 && $x->valore === $nonce)) {
            throw new RuntimeException('non risponde a questa richiesta.');
        }
        if (! str_contains($chi['extensions']['extendedKeyUsage'] ?? '', 'Time Stamping')) {
            throw new RuntimeException('il certificato non è di un servizio di marca temporale.');
        }
        $nome = $chi['subject']['CN'] ?? $chi['subject']['O'] ?? 'Servizio sconosciuto';

        return [
            'ora' => Carbon::createFromFormat('YmdHis', substr($dati[4]->valore, 0, 14), 'UTC')->setTimezone(config('app.timezone')),
            'autorita' => mb_substr(is_array($nome) ? end($nome) : $nome, 0, 200), 'seriale' => mb_substr(bin2hex($dati[3]->valore), 0, 80), 'token' => base64_encode($token->tutto),
        ];
    }
}
