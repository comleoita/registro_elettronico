# Elezioni

Il registro gestisce le elezioni degli organi collegiali dall'inizio alla fine: manifesto, candidature, voto, scrutinio, verbale e decreti di nomina. Si trovano in **Comunicazioni > Elezioni**.

Le immagini vengono dalla scuola dimostrativa: persone, documenti e voti sono inventati.

[Che cosa si elegge](#che-cosa-si-elegge) · [Preparare un'elezione](#preparare-unelezione) · [Votare online](#votare-online) · [Votare a scuola](#votare-a-scuola) · [Dopo il voto](#dopo-il-voto) · [Segretezza](#segretezza) · [Che cosa serve](#che-cosa-serve) · [Limiti](#limiti)

> [!WARNING]
> Il voto elettronico va previsto nel regolamento di istituto. Prima di usarlo per un'elezione vera, fai una prova completa con dati inventati e leggi i [limiti](#limiti).

## Che cosa si elegge

| Organo | Chi vota | Come si sceglie |
|---|---|---|
| Consigli di classe | Studenti e genitori di ogni classe | Senza liste: si vota chiunque della propria componente |
| Consiglio di istituto | Docenti, ATA, genitori e studenti | Liste di candidati |
| Consulta provinciale | Studenti | Liste di candidati |
| Organo di garanzia | Studenti e genitori | Candidature singole |

Consulta e organo di garanzia restano spenti finché la dirigenza non li attiva.

![Elenco delle elezioni con date e stato](.github/schermate/elezioni-elenco.jpg)

## Preparare un'elezione

La prepara il dirigente o un vicedirigente, che sceglie date, classi, posti e **come si vota**:

- **Solo online**: si vota dal registro e non c'è il seggio. Se qualcuno non ha le credenziali, il registro avvisa prima di indire l'elezione.
- **Online e a scuola**: ognuno sceglie, ma vota una volta sola.
- **Solo a scuola**: tutti votano al seggio con un codice.

Per il voto a scuola si può richiedere anche il numero di un documento di identità.

![Creazione di un'elezione con la scelta del modo di votare](.github/schermate/elezioni-nuova.jpg)

Quando l'elezione viene indetta, il manifesto prende il numero di protocollo e l'elenco degli elettori si forma da solo dalle anagrafiche.

## Votare online

All'apertura del voto gli elettori ricevono un avviso e trovano la votazione nella pagina delle elezioni. Scelgono, confermano e hanno finito: il voto non si può cambiare. Chi ha figli in più classi vota una volta per ogni classe.

## Votare a scuola

Il seggio lo segue la commissione elettorale (presidente, segretario e componenti), insieme alla dirigenza.

### 1. Si trova la persona

Si cerca per cognome, nome o codice fiscale, senza chiedere la classe. Con un lettore di codici a barre basta leggere la tessera sanitaria.

Un genitore con figli in due classi compare una volta, con una riga e un codice per ogni classe. Con due figli nella stessa classe vota una volta sola.

![Ricerca di un genitore con figli in due classi](.github/schermate/elezioni-ricerca.jpg)

### 2. Si registra il documento, se richiesto

Il codice esce solo dopo aver scritto tipo e numero del documento.

![Finestra con tipo e numero del documento](.github/schermate/elezioni-documento.jpg)

### 3. Si consegna il codice

Il codice può essere facile da dire a voce, come `BRESCIA-5003`, oppure casuale, come `K7MPQ-4XR9T`. Vale per un solo voto; quello a voce scade dopo 30 minuti.

![Codice monouso appena preparato](.github/schermate/elezioni-codice.jpg)

Si può dire a voce, stampare con una **stampante termica** (58 mm, 80 mm o altra larghezza) oppure scrivere a mano su **schede monouso vuote**: un foglio A4 ne contiene 10, un A3 21, con le linee per il taglio.

<img src=".github/schermate/pdf-elezioni-schede.jpg" alt="Foglio A4 con dieci schede monouso da ritagliare" width="420">

### 4. Si vota

Da un computer della scuola si apre la pagina **Vota con il codice**: non servono credenziali.

![Pagina in cui scrivere il codice](.github/schermate/elezioni-seggio.jpg)

![Scheda con le persone tra cui scegliere](.github/schermate/elezioni-scheda.jpg)

Dopo il voto, la commissione vede che quella persona ha già votato, ma non per chi.

![Elenco con il pulsante grigio Ha già votato](.github/schermate/elezioni-votato.jpg)

## Dopo il voto

1. **Scrutinio**: a voto chiuso, la commissione apre l'urna e il registro conta le schede.
2. **Verbale**: si compila da solo con votanti, schede bianche e risultati.
3. **Proclamazione**: la dirigenza proclama gli eletti. Ogni eletto ha il suo decreto di nomina e c'è un manifesto con gli eletti di ogni classe.
4. **Sostituzioni**: se un eletto lascia l'incarico, la dirigenza lo sostituisce.
5. **Eliminazione delle schede**: si fa dopo il termine per i ricorsi, e cancella anche i documenti di identità registrati al seggio.

![Risultato di un'elezione conclusa](.github/schermate/elezioni.jpg)

| Manifesto | Verbale |
|---|---|
| ![Manifesto con data e modo di votare](.github/schermate/pdf-elezioni-manifesto.jpg) | ![Verbale con votanti e risultati](.github/schermate/pdf-elezioni-verbale.jpg) |

I testi si modificano dai modelli della scuola.

## Segretezza

- **Schede separate dagli elettori**: l'elenco dice solo se una persona ha votato. La scheda sta in un'altra tabella, senza nome e senza data.
- **Schede cifrate**: restano chiuse fino allo scrutinio e hanno tutte la stessa lunghezza, anche quelle bianche.
- **Codici**: si vedono una volta sola. Nel database ne resta soltanto l'impronta.
- **Documenti di identità**: il numero è cifrato, lo vedono solo commissione e dirigenza e non entra nel registro delle attività.

**Che cosa non garantisce:** la chiave delle schede è sullo stesso server. Chi lo amministra potrebbe, con conoscenze tecniche, contare i voti prima della chiusura. Le schede non contengono comunque il nome di chi ha votato.

## Che cosa serve

- L'estensione PHP `sodium`.
- Il comando pianificato attivo, che apre il voto all'ora prevista: vedi il [README](README.md).
- Facoltativi: un lettore di codici a barre che scrive come una tastiera e una stampante termica installata sul computer del seggio.

Per far partire la stampa senza la finestra di conferma, Chrome ed Edge hanno l'opzione `--kiosk-printing`. Con il registro non è ancora stata provata.

## Limiti

- Non sono ancora stati provati: un'elezione vera con molti votanti insieme, una stampante termica e un lettore di codici a barre reali.
- Non sono gestite le schede cartacee tradizionali, le riserve di posti per le scuole aggregate e i ricorsi.
- Se nell'anagrafica manca il codice fiscale, la tessera sanitaria non trova la persona: si cerca per cognome e nome. Due schede con lo stesso nome vengono segnalate, perché potrebbero essere la stessa persona.

Hai trovato un errore? [Segnalalo](https://github.com/comleoita/registro_elettronico/issues). Per i problemi di sicurezza segui [SECURITY.md](SECURITY.md).
