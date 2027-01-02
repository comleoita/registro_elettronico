# Dialogo fra il programma e il server, versione 1

Con queste regole qualunque software, in qualunque linguaggio, può far firmare documenti con il programma. Il pacchetto Laravel è una delle possibili implementazioni: vedi `src/Http/ProgrammaController.php`.

Il PIN non fa parte del dialogo: resta fra la persona, il computer e la tessera.

## 1. Il sito apre il programma

Un collegamento nella pagina, con lo schema scelto alla compilazione (`firma-tessera` se non si cambia nulla):

```
firma-tessera:?u=https%3A%2F%2Fesempio.it%2Ffirme%2Fprogramma&c=CODICE
```

| Parametro | Contenuto |
|---|---|
| `u` | Indirizzo di base del servizio, codificato. Deve essere `https`; `http` solo verso il computer stesso (`localhost`, `127.0.0.1`). Non può contenere nome utente o password |
| `c` | Codice temporaneo e casuale, creato per una persona e per i documenti che ha scelto |

La prima volta il programma chiede alla persona se riconosce il sito. I nomi con lettere di altri alfabeti si mostrano in codice (`xn--`).

Il codice vale quanto una password: fallo casuale (almeno 128 bit), con una scadenza breve (il pacchetto usa 20 minuti), e sul server conserva solo la sua impronta. Deve smettere di valere quando la persona esce dal sito, cambia la password o viene disattivata.

## 2. Regole per tutte le richieste

Il programma manda sempre:

```
Authorization: Bearer CODICE
X-Firma-Protocollo: 1
Accept: application/json
```

- Non segue i rinvii: una risposta diversa da `200` è un errore.
- In caso di errore mostra alla persona il testo di `{"messaggio": "..."}` (accetta anche `message`).
- Aspetta al massimo 2 minuti per ogni risposta.
- Accetta al massimo 200 MB per un documento, 2 MB per l'elenco e 1 MB per un errore.
- Codici consigliati: `401` codice scaduto, `404` documento non disponibile, `422` firma non accettata, `426` programma troppo vecchio.

## 3. Elenco: `GET {u}`

```json
{
  "servizio": "Comune di Esempio",
  "persona": "Mario Rossi",
  "fiscale": "RSSMRA70A01H501S",
  "documenti": [
    { "id": "17", "nome": "contratto.pdf", "titolo": "Contratto di fornitura", "dettaglio": "n. 7/2026" }
  ]
}
```

- `fiscale`: il programma usa solo certificati con questo codice fiscale. Se manca o è vuoto accetta qualunque certificato di firma. È un aiuto per la persona: **il controllo vero lo deve fare il server** sulla firma ricevuta.
- `id`: testo o numero; entra negli indirizzi seguenti, codificato.
- `nome`: con l'estensione, che serve per aprire il file.
- `titolo` e `dettaglio`: le due colonne mostrate nella finestra.

## 4. Documento: `GET {u}/{id}`

Risponde con i byte del documento da firmare, comprese le firme già presenti.

## 5. Preparazione: `POST {u}/{id}/prepara`

Il corpo è il certificato di firma della tessera, in DER. Il server risponde con il file da firmare e l'intestazione `X-Formato`:

| `X-Formato` | Che cosa deve restituire il server | Che cosa firma il programma |
|---|---|---|
| `pades` | Il documento del punto 4 **seguito** da un aggiornamento incrementale con il campo firma. `/ByteRange [0 a b c]` deve coprire tutto il file tranne `/Contents <000...0>`, che deve essere pieno di zeri | I byte indicati da `/ByteRange` |
| `cades` | Il documento del punto 4, identico | Tutto il file |

Il programma si ferma se il file non comincia con gli stessi byte del punto 4, oppure se con `pades` il documento non è un PDF. Il certificato serve al server per scrivere sul documento il nome giusto: quello del certificato, non quello dell'account.

Il file preparato deve potersi rifare uguale al punto 6, quindi data e ora vanno fissate all'apertura del codice.

> Il programma controlla l'inizio del file, non il significato dell'aggiunta. Chi firma si fida quindi del sito che ha confermato al primo collegamento.

## 6. Firma: `POST {u}/{id}`

Il corpo è un CMS `SignedData` in DER, con firma staccata:

- impronta SHA-256, firma RSA PKCS#1 v1.5;
- attributi firmati: tipo del contenuto, impronta del documento, `signing-certificate-v2`; per `cades` anche l'ora del computer;
- contiene il certificato di chi firma, non quelli del certificatore.

Per `pades` il server scrive il CMS in esadecimale dentro `/Contents`; per `cades` inserisce il documento nel CMS e ottiene il file `.p7m`.

Prima di rispondere `200` il server deve controllare almeno:

1. che la firma sia valida e copra proprio quel documento;
2. che il certificato sia di firma (*non ripudio*), qualificato e rilasciato da un certificatore dell'elenco di fiducia;
3. che non sia scaduto o revocato;
4. che il codice fiscale sia quello della persona a cui è stato dato il codice;
5. che in un PDF sia stata aggiunta solo la firma, e che la richiesta sia ancora aperta quando la si conserva.

## Versioni

`X-Firma-Protocollo` cambia solo se cambia il dialogo in modo non compatibile. Un server che richiede una versione successiva risponde `426` con un messaggio che invita ad aggiornare.
