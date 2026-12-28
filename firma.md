# Firma digitale (in sviluppo)

> [!CAUTION]
> **Questa parte è in sviluppo e potrebbe avere seri problemi di sicurezza.** Nessun esperto indipendente l'ha controllata e non ha certificazioni. Non usarla per firmare documenti veri: provala solo con dati inventati e su una copia separata del registro.

Il registro può far firmare i documenti protocollati con la firma elettronica qualificata: chi firma usa la propria tessera sul proprio computer, senza abbonamenti a servizi di firma.

**Il codice non è nella versione principale.** Si trova nel ramo [`firma-digitale`](https://github.com/comleoita/registro_elettronico/tree/firma-digitale).

Le immagini vengono dalla scuola dimostrativa: persone e documenti sono inventati e le firme sono fatte con un certificato di prova, senza valore.

[Rischi conosciuti](#rischi-conosciuti) · [Come funziona](#come-funziona) · [Circolari](#circolari-in-coda-per-la-firma) · [Che cosa controlla il registro](#che-cosa-controlla-il-registro) · [Che cosa non è stato provato](#che-cosa-non-è-stato-provato) · [Provarla](#provarla)

## Rischi conosciuti

Questi sono i punti deboli che conosciamo. Possono essercene altri.

- **Nessuna verifica esterna.** Il codice che prepara i PDF e legge firme e certificati è scritto apposta per questo progetto. Un errore potrebbe far accettare una firma non valida o rifiutarne una buona.
- **Il programma per Windows non ha la firma di un autore riconosciuto.** Windows avvisa quando si apre e non può dire chi l'ha fatto. L'impronta pubblicata accanto al file non basta: chi riuscisse a cambiare il file potrebbe cambiare anche quella. Il codice c'è tutto e si può [compilare da sé](https://github.com/comleoita/registro_elettronico/tree/firma-digitale/pacchetti/firma-tessera/programma).
- **Il programma firma ciò che il registro gli manda.** Se qualcuno prendesse il controllo del registro, potrebbe far firmare un documento diverso da quello atteso. Apri sempre i documenti prima di firmarli, soprattutto quando sono molti insieme.
- **La revoca può non essere controllata.** Se il servizio del certificatore non risponde, la firma viene accettata lo stesso e accanto compare "Revoca non controllata".
- **Non c'è una marca temporale.** Dopo la scadenza o la revoca del certificato, la firma da sola non dimostra quando è stata fatta.
- **L'elenco ufficiale dei certificatori** si scarica da AgID con un collegamento protetto, ma la firma del file non viene controllata.
- **Tutto parte dal codice fiscale dell'account.** Se nel registro è sbagliato, il documento viene chiesto alla persona sbagliata.

Hai trovato un problema? Non aprire una segnalazione pubblica: segui le istruzioni in [Sicurezza](SECURITY.md).

## Come funziona

La firma digitale è un modulo: si attiva o disattiva in **Impostazioni > Moduli del registro** e ha bisogno del Protocollo.

### 1. Si chiede la firma

Dalla pagina del protocollo si preme **Chiedi la firma digitale** e si sceglie chi firma, anche più persone. Nelle impostazioni del protocollo la richiesta può partire da sola, per esempio per i verbali.

![Finestra per scegliere chi deve firmare il documento](.github/schermate/firma-richiesta.jpg)

### 2. Chi firma trova i documenti

In **Comunicazioni > Firma digitale** si scelgono uno o più documenti da firmare insieme. Con la firma remota o un altro programma si scarica il file, si firma e si preme **Carica firmato**.

![Elenco dei documenti da firmare](.github/schermate/firma-elenco.jpg)

### 3. Si apre il programma

Serve Windows 10 o 11, un lettore e una tessera **con certificato di firma**: quello della sola CNS serve per l'accesso e non basta.

![Pagina che apre il programma di firma](.github/schermate/firma-tessera.jpg)

Il programma scarica i documenti, calcola l'impronta SHA-256 e la fa firmare alla tessera. **Il PIN si scrive nella finestra della tessera o del programma e non arriva mai al registro**, che riceve solo la firma.

![Programma per Windows con due documenti firmati](.github/schermate/firma-programma.jpg)

### 4. Il documento torna firmato

In fondo all'ultima pagina compare il nome scritto nel certificato. Quella riga è il campo firma del PDF: ogni persona che firma con la tessera aggiunge la sua. Il timbro di protocollo si mette prima della firma. I documenti che non si possono firmare come PDF diventano `.p7m`.

![PDF con timbro di protocollo e riga di firma](.github/schermate/firma-pdf.jpg)

Nel protocollo restano chi ha firmato, quando e con quale certificato.

![Pagina del protocollo con il documento firmato](.github/schermate/firma-protocollo.jpg)

## Circolari in coda per la firma

La dirigenza può scegliere che ogni circolare, chiunque la scriva, passi dalla firma digitale del dirigente. Riceve numero e protocollo, va in coda e **si pubblica da sola appena è firmata**. Se il dirigente la rifiuta torna una bozza e il protocollo si annulla.

![Impostazione delle circolari in coda per la firma](.github/schermate/firma-circolari.jpg)

## Che cosa controlla il registro

Una firma viene accettata solo se:

1. il documento è proprio quello chiesto e non è cambiato dopo la firma;
2. il certificato è qualificato, di firma, con la chiave dentro un dispositivo sicuro;
3. l'ha rilasciato un certificatore attivo nell'elenco ufficiale di AgID;
4. non è scaduto e non risulta revocato, con il limite scritto nei [rischi](#rischi-conosciuti);
5. il codice fiscale è quello dell'account;
6. se si firma dal programma, il nome sul documento è quello del certificato.

## Che cosa non è stato provato

| Parte | Stato |
|---|---|
| Tessera vera | Provata con una tessera InfoCamere e una versione precedente del programma. La versione attuale ha firmato solo con certificati di prova |
| Tessere di altri fornitori | Mai provate |
| Molti documenti insieme | Mai provati con una vera tessera, che potrebbe chiedere il PIN ogni volta |
| Firma remota | Mai provata |
| Verifica con strumenti ufficiali e Adobe Acrobat | Da fare |
| Server Linux | Lo sviluppo è avvenuto su Windows |
| macOS e Linux per chi firma | Il programma non c'è: si può caricare un file firmato altrove |

Il registro non è un sistema di conservazione a norma.

## Provarla

Usa una cartella e un database separati, mai quelli della scuola: questo ramo aggiunge tabelle che la versione principale non conosce.

```bash
git clone -b firma-digitale https://github.com/comleoita/registro_elettronico.git registro-firma
```

Poi segui [Installazione](README.md#installazione) e la [scuola dimostrativa](README.md#scuola-dimostrativa). Per provare senza tessera c'è un certificato finto, accettato solo quando `APP_ENV` è `local`: [istruzioni](https://github.com/comleoita/registro_elettronico/tree/firma-digitale/pacchetti/firma-tessera#provare-senza-tessera).
