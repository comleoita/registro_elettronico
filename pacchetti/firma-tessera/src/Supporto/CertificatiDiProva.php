<?php

namespace FirmaTessera\Supporto;

use OpenSSLAsymmetricKey;
use RuntimeException;

/** Certificati finti con le stesse dichiarazioni di quelli veri, per i test e per provare senza tessera. */
class CertificatiDiProva
{
    public const FISCALE = '[A-Z]{6}[0-9LMNPQRSTUV]{2}[A-Z][0-9LMNPQRSTUV]{2}[A-Z][0-9LMNPQRSTUV]{3}[A-Z]';

    private const CONF = <<<'C'
        [req]
        distinguished_name=dn
        [dn]
        [ca]
        basicConstraints=critical,CA:TRUE
        [firma]
        keyUsage=critical,nonRepudiation
        1.3.6.1.5.5.7.1.3=DER:30:14:30:08:06:06:04:00:8E:46:01:01:30:08:06:06:04:00:8E:46:01:04
        [accesso]
        keyUsage=critical,digitalSignature
        C;

    /** @return array{0: string, 1: OpenSSLAsymmetricKey} certificato in PEM e chiave */
    public static function autorita(string $nome = 'Certificatore di prova'): array
    {
        return self::crea(['O' => $nome, 'CN' => 'CA di prova'], 'ca');
    }

    /**
     * @param  array{0: string, 1: OpenSSLAsymmetricKey}  $ca
     * @param  string  $uso  firma oppure accesso
     * @return array{0: string, 1: OpenSSLAsymmetricKey}
     */
    public static function persona(array $ca, string $nome, string $cognome, string $fiscale, string $uso = 'firma', int $giorni = 365): array
    {
        return self::crea(['CN' => "$nome $cognome", 'GN' => $nome, 'SN' => $cognome, 'serialNumber' => "TINIT-$fiscale"], $uso, $ca, $giorni);
    }

    private static function crea(array $nome, string $uso, ?array $ca = null, int $giorni = 365): array
    {
        $conf = tempnam(sys_get_temp_dir(), 'cnf');
        file_put_contents($conf, self::CONF);
        try {
            $o = ['config' => $conf, 'private_key_bits' => 2048, 'digest_alg' => 'sha256'];
            $k = openssl_pkey_new($o) ?: throw new RuntimeException('OpenSSL non crea la chiave di prova.');
            $c = openssl_csr_sign(openssl_csr_new($nome, $k, $o), $ca[0] ?? null, $ca[1] ?? $k, $giorni, $o + ['x509_extensions' => $uso], random_int(1000, 999999999));
            openssl_x509_export($c, $pem) || throw new RuntimeException('OpenSSL non crea il certificato di prova.');

            return [$pem, $k];
        } finally {
            unlink($conf);
        }
    }
}
