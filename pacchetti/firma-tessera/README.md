# Firma con tessera

Firma elettronica qualificata per applicazioni **Laravel**, con la propria tessera (CNS e simili) e senza servizi a pagamento.

Chi firma preme un pulsante sul sito, si apre un piccolo programma per Windows, inserisce il PIN e il documento torna firmato. Il server prepara il documento, il programma calcola l'impronta SHA-256, la tessera firma, al server torna solo la firma. **Il PIN non passa mai dal server.**

- PDF firmati in formato PAdES, altri file in `.p7m` (CAdES).
- Uno o molti documenti insieme, una o più persone sullo stesso documento.
- Si collega a qualunque modello della tua applicazione, oppure a nessuno.
- Accetta anche file firmati altrove, per esempio con la firma remota.

> [!WARNING]
> Il software non è certificato e non promette la conformità legale delle firme. Prima di usarlo con documenti veri leggi [Che cosa non è stato provato](#che-cosa-non-è-stato-provato) e verifica un documento firmato con uno strumento ufficiale.

## Che cosa serve

- PHP 8.3 o successivo con `openssl`, `mbstring`, `zlib`; Laravel 12 o 13; HTTPS.
- Una cache che supporti i blocchi (`database`, `file`, `redis`): va bene quella predefinita.
- Per chi firma: Windows 10 o 11, lettore e tessera **con certificato di firma**. Quello della sola CNS serve per l'accesso e non basta.

## Installazione

```bash
composer require comleoita/firma-tessera
php artisan migrate
```

Se i tuoi modelli hanno chiavi UUID o ULID, prima della migrazione pubblica la configurazione e cambia `chiavi`:

```bash
php artisan vendor:publish --tag=firma-tessera-config
```

## Esempio minimo

1. Chi firma ha bisogno del codice fiscale. Se manca, aggiungi la colonna `codice_fiscale` alla tabella `users` e completa il modello:

```php
use FirmaTessera\Contratti\Firmatario;
use FirmaTessera\Tratti\PuoFirmare;

class User extends Authenticatable implements Firmatario
{
    use PuoFirmare;
}
```

Il codice fiscale collega l'account al certificato: **deve averlo verificato l'applicazione**, non averlo scritto liberamente la persona. Se i tuoi campi hanno altri nomi, o alcuni account sono sospesi, riscrivi `codiceFiscaleFirma()`, `nomeFirma()` e `puoFirmare()`.

2. Chiedi la firma:

```php
use FirmaTessera\Facades\FirmaTessera;

$documento = FirmaTessera::chiedi(
    file_get_contents($percorso), 'contratto.pdf', $utente,
    titolo: 'Contratto di fornitura', dettaglio: 'n. 7/2026',
);
```

3. La persona apre `/firme`, sceglie i documenti e preme **Firma con la tessera**. La prima volta scarica il programma dalla stessa pagina.

4. Riprendi il file firmato:

```php
if ($documento->completo()) {
    Storage::put($documento->nomeAttuale(), $documento->contenuto());
}
```

## Collegarlo ai tuoi modelli

```php
class Contratto extends Model
{
    use \FirmaTessera\Tratti\SiFirma;
}

$contratto->chiediFirma($pdf, 'contratto.pdf', [$direttore, $fornitore], titolo: 'Contratto');
$contratto->documentiFirma; // tutti i documenti da firmare o firmati
```

| Che cosa vuoi fare | Come |
|---|---|
| Aggiungere un'altra persona | `FirmaTessera::aggiungi($documento, $persona)` |
| Ritirare una richiesta | `FirmaTessera::togli($firma)` |
| Controllare e salvare un file firmato altrove | `FirmaTessera::accetta($firma, $contenuto)` |
| Creare tu il collegamento al programma | `FirmaTessera::collegamento($utente, $firme)` |
| Rileggere l'originale senza firme | `$documento->originale()` |

`accetta`, `togli`, `rifiuta` e `collegamento` lanciano `RuntimeException` con un messaggio da mostrare alla persona. I permessi per chiedere o ritirare una firma li decide la tua applicazione: le pagine del pacchetto mostrano a ognuno solo le proprie firme.

### Eventi

In `FirmaTessera\Eventi`, ognuno con la proprietà `firma`: `FirmaRichiesta`, `DocumentoFirmato`, `FirmaRifiutata`, `FirmaTolta`. Servono per avvisi e registri: il pacchetto non manda messaggi.

```php
Event::listen(function (DocumentoFirmato $e) {
    $e->firma->documento->modello?->update(['stato' => 'firmato']);
});
```

### Aspetto e configurazione

- `php artisan vendor:publish --tag=firma-tessera-viste` copia le tre viste, semplici e senza dipendenze. Per usare solo la cornice del tuo sito basta indicare la tua vista in `layout`.
- In `config/firma-tessera.php`: prefisso e middleware delle rotte, disco e cifratura, scritta sui PDF, durata del codice, revoca obbligatoria. Ogni voce è spiegata nel file.
- Per conservare i documenti altrove implementa `Contratti\Archivio` e registralo con `$this->app->bind(...)`.

## Che cosa viene controllato

Una firma si accetta solo se:

1. il documento è proprio quello chiesto, con le eventuali firme precedenti, e non è cambiato dopo la firma;
2. il certificato è di firma, qualificato, con la chiave dentro un dispositivo sicuro;
3. l'ha rilasciato un certificatore attivo nell'elenco ufficiale di AgID;
4. non è scaduto e non risulta revocato (OCSP);
5. il codice fiscale del certificato è quello dell'account;
6. con il programma, il nome scritto sul documento è quello del certificato.

Se il servizio di revoca non risponde la firma si accetta e `certificato['revoca']` vale `ignoto`; con `revoca_obbligatoria` si rifiuta.

L'elenco di AgID si scarica da solo ogni settimana, alla prima firma. Per non far aspettare chi firma, programmalo:

```php
Schedule::command('firma-tessera:certificatori')->daily();
```

In fondo all'ultima pagina dei PDF compare una riga con il nome preso **dal certificato**, mai dall'account: "Documento informatico firmato digitalmente da NOME COGNOME ai sensi del D.Lgs 82/2005 s.m.i. e norme collegate". Si cambia o si toglie da `scritta`. Se il fondo della pagina è occupato, la riga si sovrappone: regola `margine`.

I PDF protetti, certificati contro le modifiche, con moduli XFA o rovinati non si possono completare senza riscriverli: si firmano come `.p7m`.

## Il programma per Windows

È in [`programma`](programma/README.md), con le istruzioni per compilarlo anche con un nome proprio. Il file pronto è `resources/programma/FirmaTessera.exe`, con accanto la sua impronta.

**Non ha la firma di un autore riconosciuto, quindi Windows avvisa quando si apre.** Chi preferisce può compilarlo da sé in pochi secondi.

Funziona anche con software non Laravel: il [dialogo con il server](docs/protocollo.md) è documentato.

## Provare senza tessera

Solo con `APP_ENV=local`:

```bash
php artisan firma-tessera:certificato-di-prova RSSMRA70A01H501S Mario Rossi
```

Il comando crea un certificato finto e spiega come metterlo in Windows e come toglierlo dopo. Fuori dagli ambienti `local` e `testing` non viene mai accettato.

## Che cosa non è stato provato

| Parte | Stato |
|---|---|
| Firma con una tessera vera | Provata con una tessera InfoCamere **solo nella versione precedente**, dentro il registro elettronico. Questa versione è provata dall'inizio alla fine soltanto con certificati di prova |
| Tessere di altri fornitori e librerie PKCS#11 | Mai provate con questa versione |
| Chiavi non RSA | Non previste dal programma |
| Installazione del programma dal browser, con apertura del collegamento | Provato il programma lanciato con il collegamento, non il passaggio dal browser |
| Verifica con strumenti ufficiali (DSS della Commissione europea, software dei certificatori) e Adobe Acrobat | Da fare. I PDF di prova risultano integri per pyHanko, anche con due firme |
| Revoca con certificatori veri | Provata con risposte costruite nei test |
| Server Linux, PHP 8.3, 8.4 e 8.5 | Lo sviluppo è avvenuto su Windows con PHP 8.6 |
| macOS e Linux per chi firma | Il programma non c'è: si può caricare un file firmato altrove |

Altri limiti:

- il livello è quello di base (B-B): nessuna marca temporale. Dopo la scadenza o la revoca del certificato, la firma da sola non dimostra quando è stata fatta;
- dell'elenco di AgID si controlla la provenienza (HTTPS), non la firma del file XML;
- la scritta usa un carattere non incorporato: un PDF/A firmato con la scritta può non essere più conforme. Con `'testo' => null` la firma è invisibile;
- il pacchetto non è un sistema di conservazione a norma.

## Sviluppo

```bash
composer install
composer test
composer stile
```

`prove/programma.ps1` preme i pulsanti del programma al posto della persona, con un certificato di prova.

Programma e pacchetto stanno nello stesso repository perché condividono il dialogo: una modifica li tocca insieme e la stessa versione li tiene allineati. Chi installa con Composer riceve solo il pacchetto e l'eseguibile, non i sorgenti del programma, le prove e i documenti.

Le modifiche sono in [CHANGELOG.md](CHANGELOG.md).

## Licenza

[AGPL v3](LICENSE) o successive. Chi usa una versione modificata in un servizio in rete deve offrirne il sorgente agli utenti.
