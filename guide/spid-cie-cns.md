# SPID, CIE e CNS

Il registro confronta sempre e solo il **codice fiscale**: entra chi lo ha uguale nella propria utenza o scheda. Tutto si accende da **Impostazioni > Accessi e sicurezza**.

| Strada | Per chi | Che cosa serve |
|---|---|---|
| Gateway del Ministero | Scuole statali sede di direttivo | Adesione dal SIDI: nessuna installazione |
| Installazione propria | Chi non può usare il gateway | Un server gestito, un sottodominio e l'accreditamento presso AgID e Ministero dell'Interno |
| CNS | Chi ha una carta attiva e un lettore | Un sottodominio che chiede il certificato della carta |

## SPID e CIE installati a scuola

Si usa la libreria pubblica [italia/spid-cie-php](https://github.com/italia/spid-cie-php). Sta in una cartella propria (`storage/identita`, oppure quella indicata in `IDENTITA_CARTELLA`) e risponde da un indirizzo dedicato, per esempio `https://accesso.scuola.edu.it`: si aggiorna senza toccare il registro, e un suo difetto non apre le pagine del registro.

1. Sul server servono `git`, `composer`, `openssl` e le estensioni PHP `curl`, `xml`, `mbstring`, `gmp`, `zip`, `openssl`.
2. Completa i dati dell'istituto, compreso il codice IPA, e scrivi l'indirizzo dedicato in Accessi e sicurezza.
3. Controlla che cosa manca e installa, con il codice catastale del comune e la provincia:

   ```
   php artisan registro:identita stato
   php artisan registro:identita installa --comune=H501 --provincia=RM
   ```

4. Fai aprire al sottodominio la cartella `www` della libreria, con HTTPS. Il server web deve poter scrivere solo in `log`. Esempio per Apache:

   ```apache
   <VirtualHost *:443>
       ServerName accesso.scuola.edu.it
       DocumentRoot /percorso/registro/storage/identita/www
       <Directory /percorso/registro/storage/identita/www>
           Options FollowSymLinks
           Require all granted
       </Directory>
       SSLEngine on
       # certificato HTTPS del sottodominio
   </VirtualHost>
   ```

5. Invia i metadati ad AgID (SPID) e al Ministero dell'Interno (CIE): gli indirizzi compaiono alla fine dell'installazione.
6. Dopo l'accreditamento spunta "Mostra questo accesso nella pagina di ingresso".

**Copia di sicurezza:** la cartella `cert` contiene i certificati con cui i gestori riconoscono la scuola. Se vanno persi l'accreditamento è da rifare.

### Aggiornamenti

Ogni lunedì notte il registro rilegge l'elenco dei gestori e controlla se c'è una versione nuova. La dirigenza riceve un avviso, oppure l'aggiornamento parte da solo se lo hai scelto. A mano:

```
php artisan registro:identita aggiorna
php artisan registro:identita metadati
```

I certificati restano gli stessi. Se l'aggiornamento non riesce torna in uso la versione di prima; quella vecchia resta in `storage/identita-precedente` fino all'aggiornamento successivo.

## CNS e Tessera Sanitaria

È ammessa dal Codice dell'amministrazione digitale (art. 64), ma funziona solo da computer, con lettore, programma della carta e PIN. Non tutte le Tessere Sanitarie sono attivate come CNS e alcune Regioni hanno ridotto gli sportelli che le attivano. Per le famiglie sono più comodi SPID e CIE.

Il certificato lo chiede e lo controlla il server web. Serve un indirizzo dedicato, per esempio `https://cns.scuola.edu.it`, che apre la stessa cartella `public` del registro: da lì si raggiunge soltanto la lettura della carta.

1. Prepara l'elenco dei certificatori riconosciuti da AgID. Con l'accesso acceso si aggiorna da solo ogni settimana; il server web va poi ricaricato.

   ```
   php artisan registro:identita cns
   ```

2. Configura il sottodominio.

   Apache:

   ```apache
   <VirtualHost *:443>
       ServerName cns.scuola.edu.it
       DocumentRoot /percorso/registro/public
       SSLEngine on
       SSLCACertificateFile /percorso/registro/storage/app/private/cns/autorita.pem
       SSLVerifyClient require
       SSLVerifyDepth 3
       SSLOptions +StdEnvVars +ExportCertData
   </VirtualHost>
   ```

   Nginx, dentro il blocco `server` del sottodominio:

   ```nginx
   ssl_client_certificate /percorso/registro/storage/app/private/cns/autorita.pem;
   ssl_verify_client on;
   ssl_verify_depth 3;
   # nel blocco che passa le richieste a PHP
   fastcgi_param SSL_CLIENT_VERIFY $ssl_client_verify;
   fastcgi_param SSL_CLIENT_CERT $ssl_client_cert;
   ```

3. Scrivi l'indirizzo in Accessi e sicurezza e accendi l'accesso.

A ogni accesso il registro chiede all'ente che ha rilasciato la carta se è stata revocata, con il suo servizio (OCSP) o con l'elenco dei revocati (CRL). Il server deve quindi poter uscire verso internet. Se l'ente non risponde l'accesso è rifiutato.

Limite: il registro non verifica la firma dell'elenco di AgID, che scarica con HTTPS.
