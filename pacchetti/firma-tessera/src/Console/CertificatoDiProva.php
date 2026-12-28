<?php

namespace FirmaTessera\Console;

use FirmaTessera\Supporto\CertificatiDiProva;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class CertificatoDiProva extends Command
{
    protected $signature = 'firma-tessera:certificato-di-prova {fiscale : Codice fiscale dell\'account} {nome} {cognome}';

    protected $description = 'Crea un certificato di firma finto, per provare senza tessera (solo in locale)';

    public function handle(): int
    {
        $fiscale = strtoupper($this->argument('fiscale'));
        if (! $this->laravel->environment('local', 'testing')) {
            $this->components->error('I certificati di prova si usano solo negli ambienti "local" e "testing".');

            return self::FAILURE;
        }
        if (! preg_match('/^'.CertificatiDiProva::FISCALE.'$/', $fiscale)) {
            $this->components->error('Il codice fiscale non ha la forma giusta.');

            return self::FAILURE;
        }
        $cartella = storage_path('app/firma-tessera-prova');
        File::ensureDirectoryExists($cartella, 0700);
        // L'autorità nuova sostituisce la precedente: i certificati di prova già creati non valgono più.
        $ca = CertificatiDiProva::autorita();
        $chi = CertificatiDiProva::persona($ca, $this->argument('nome'), $this->argument('cognome'), $fiscale);
        openssl_pkcs12_export($chi[0], $p12, $chi[1], 'prova', ['friendly_name' => 'Firma Tessera (prova)']);
        File::put("$cartella/ca.pem", $ca[0]);
        File::put("$cartella/firma.pfx", $p12);

        $this->components->info('Certificato di prova creato. Non vale nulla fuori da qui.');
        $this->line("1. Nel file .env:\n   FIRMA_TESSERA_CA_DI_PROVA=\"".str_replace('\\', '/', "$cartella/ca.pem")."\"\n2. In PowerShell, per metterlo fra i certificati del tuo utente:\n   Import-PfxCertificate \"$cartella/firma.pfx\" -CertStoreLocation Cert:\\CurrentUser\\My -Password (ConvertTo-SecureString prova -AsPlainText -Force)\n3. Finite le prove, toglilo:\n   Remove-Item Cert:\\CurrentUser\\My\\".strtoupper(openssl_x509_fingerprint($chi[0], 'sha1')).' -DeleteKey');

        return self::SUCCESS;
    }
}
