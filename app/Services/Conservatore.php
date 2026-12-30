<?php

namespace App\Services;

use App\Models\Protocollo\Versamento;
use App\Support\Segreti;
use CURLFile;
use Illuminate\Support\Carbon;
use RuntimeException;

/** Invia i pacchetti di versamento al conservatore, con SFTP o HTTPS. Solo il suo rapporto di versamento prova che li ha presi in carico. */
class Conservatore
{
    public const MODI = ['sftp' => 'SFTP', 'https' => 'HTTPS, file inviato con PUT', 'modulo' => 'HTTPS, file inviato come modulo web (POST)'];

    public function __construct(private PacchettiProtocollo $pacchetti) {}

    public static function attivo(): bool
    {
        return (bool) impostazione('conservatore_url');
    }

    /** Invio di ogni notte: tutto ciò che non è ancora partito, fino a ieri. */
    public function giornaliero(): ?Versamento
    {
        if (! self::attivo() || impostazione('conservatore_automatico') !== '1') {
            return null;
        }
        $ultimo = Versamento::where(fn ($q) => $q->whereNotNull('inviato_il')->orWhereNotNull('consegnato_il'))->max('al');
        $dal = $ultimo ? Carbon::parse($ultimo)->addDay() : today()->subDay();
        $al = today()->subDay();
        if ($dal > $al) {
            return null;
        }
        try {
            [$file, $v] = $this->pacchetti->versamento($dal, $al, null);
        } catch (RuntimeException) {
            return null; // in quei giorni non è successo niente
        }

        return $this->invia($file, $v);
    }

    /** Spedisce il pacchetto e cancella il file temporaneo: se va male, il motivo resta scritto. */
    public function invia(string $file, Versamento $v): Versamento
    {
        try {
            $this->spedisci($file, self::nome($v));
            $v->update(['inviato_il' => now(), 'errore' => null]);
            // I tentativi falliti per gli stessi giorni non servono più.
            Versamento::whereNull('inviato_il')->whereNull('consegnato_il')->whereNotNull('errore')->where('dal', '>=', $v->dal->format('Y-m-d'))->where('al', '<=', $v->al->format('Y-m-d'))->get()->each->delete();
        } catch (RuntimeException $e) {
            $v->update(['errore' => mb_substr($e->getMessage(), 0, 300)]);
        } finally {
            @unlink($file);
        }

        return $v;
    }

    public static function nome(Versamento $v): string
    {
        return 'versamento-'.$v->dal->format('Ymd').'-'.$v->al->format('Ymd')."-{$v->id}.zip";
    }

    protected function spedisci(string $file, string $nome): void
    {
        $modo = impostazione('conservatore_modo', 'sftp');
        $url = rtrim((string) impostazione('conservatore_url'), '/');
        if (! str_starts_with($url, $modo === 'sftp' ? 'sftp://' : 'https://')) {
            throw new RuntimeException('L\'indirizzo del conservatore non corrisponde al tipo di collegamento.');
        }
        if ($modo === 'sftp' && ! in_array('sftp', curl_version()['protocols'], true)) {
            throw new RuntimeException('Su questo server PHP non può usare SFTP: serve cURL con libssh2.');
        }
        $f = fopen($file, 'rb');
        $c = curl_init($modo === 'modulo' ? $url : "$url/$nome");
        curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => false, CURLOPT_CONNECTTIMEOUT => 10, CURLOPT_TIMEOUT => 900, CURLOPT_PROTOCOLS_STR => $modo === 'sftp' ? 'sftp' : 'https']);
        if ($utente = impostazione('conservatore_utente')) {
            curl_setopt($c, CURLOPT_USERNAME, $utente);
            curl_setopt($c, CURLOPT_PASSWORD, (string) Segreti::leggi('conservatore_password'));
        }
        if ($modo === 'modulo') {
            curl_setopt($c, CURLOPT_POSTFIELDS, ['file' => new CURLFile($file, 'application/zip', $nome)]);
        } else {
            curl_setopt_array($c, [CURLOPT_UPLOAD => true, CURLOPT_INFILE => $f, CURLOPT_INFILESIZE_LARGE => filesize($file)]);
        }
        if ($modo === 'sftp') {
            // Senza l'impronta del server non si potrebbe sapere a chi si consegnano i documenti.
            curl_setopt($c, CURLOPT_SSH_HOST_PUBLIC_KEY_SHA256, (string) impostazione('conservatore_impronta'));
        }
        $ok = curl_exec($c);
        [$errore, $stato] = [curl_error($c), (int) curl_getinfo($c, CURLINFO_RESPONSE_CODE)];
        fclose($f);
        if ($ok === false) {
            throw new RuntimeException('Invio non riuscito: '.$errore);
        }
        if ($modo !== 'sftp' && ($stato < 200 || $stato > 299)) {
            throw new RuntimeException("Il conservatore ha rifiutato il pacchetto (errore $stato).");
        }
    }
}
