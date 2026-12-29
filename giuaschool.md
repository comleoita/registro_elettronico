# Importare i dati da giua@school

Se la tua scuola usa [giua@school](https://github.com/iisgiua/giuaschool), puoi portare nel registro l'anno in corso: sedi, classi, persone, lezioni, voti, presenze, note e scrutini. Il registro legge i dati, chiede conferma dove non è sicuro e li copia da solo.

> [!WARNING]
> Questa funzione è stata scritta sulla struttura di giua@school 1.6.3 e provata con dati inventati, **mai con i dati di una vera scuola**. Fai la prima prova su una copia del registro e tieni giua@school acceso finché non hai controllato tutto.

[In breve](#in-breve) · [Che cosa si copia](#che-cosa-si-copia) · [Che cosa non si copia](#che-cosa-non-si-copia) · [Prima di cominciare](#prima-di-cominciare) · [1. Carica i dati](#1-carica-i-dati) · [2. Scegli la data](#2-scegli-la-data) · [3. Controlla gli abbinamenti](#3-controlla-gli-abbinamenti) · [4. Conferma due volte](#4-conferma-due-volte) · [5. Leggi il risultato](#5-leggi-il-risultato) · [Dopo l'importazione](#dopo-limportazione) · [Se qualcosa non va](#se-qualcosa-non-va) · [Limiti](#limiti)

## In breve

- **Chi può farlo:** il dirigente e i vicedirigenti, da **Impostazioni > Importa da un altro registro**, scegliendo giua@school.
- **Solo l'anno in corso:** è quello scritto nella configurazione di giua@school. Degli anni passati restano i crediti del triennio.
- **Che cosa si cancella:** lezioni, voti, presenze, note e scrutini di quell'anno già scritti nel registro, dall'inizio fino alla data che scegli. Il resto non si tocca.
- **giua@school resta com'è:** il registro legge soltanto.

## Che cosa si copia

| Da giua@school | Nel registro |
|---|---|
| Sedi | Plessi (se le sedi sono più di una) |
| Corsi e classi | Classi con indirizzo, coordinatore e segretario |
| Classi con gruppi | Una sola classe articolata, con i suoi gruppi |
| Materie | Materie; religione, educazione civica e sostegno si riconoscono da sole |
| Docenti e staff | Docenti, con un nuovo nome utente |
| Cattedre e supplenze | Materie per classe, ITP, potenziamento, sostegno con gli alunni seguiti, supplenze |
| Alunni e cambi di classe | Studenti, con le classi frequentate, la scelta sulla religione e il tipo di certificazione |
| Genitori | Genitori collegati ai figli |
| Lezioni e firme | Ore di lezione con argomenti e attività; le firme di sostegno restano a parte |
| Voti | Voti scritti, orali e pratici, con giudizio e argomento della prova |
| Assenze, ritardi, uscite | Presenze, con le giustificazioni |
| Note e annotazioni | Note disciplinari e annotazioni visibili alle famiglie |
| Proposte e scrutini | Voti, comportamento, recuperi, esiti, crediti, scrutinio dei giudizi sospesi |
| Crediti di terza e quarta | Crediti degli anni precedenti |

Il codice fiscale è obbligatorio per ogni persona del registro. Chi in giua@school non ce l'ha, o ne ha uno sbagliato, si copia senza e compare in **Anagrafiche > codici fiscali mancanti**: il registro non lo inventa.

## Che cosa non si copia

- Le password e i codici di accesso, che non vengono nemmeno letti.
- Il personale ATA e gli amministratori.
- Gli anni passati, salvo i crediti del triennio.
- Circolari, avvisi, messaggi, colloqui, richieste, documenti caricati e fotografie.
- L'orario delle lezioni, le festività e le osservazioni private dei docenti.
- I voti e le annotazioni che in giua@school non sono visibili alle famiglie: qui si vedrebbero.
- Gli accessi delle famiglie creati in automatico, senza il nome del genitore.

## Prima di cominciare

1. **Crea la scuola nel registro.** Nell'[installazione](README.md#installazione) indica il tipo di scuola, così trovi già indirizzi e materie giusti.
2. **Controlla le ore.** Ritardi e uscite si collocano nell'ora giusta secondo la scansione oraria del registro: impostala prima di importare.
3. **Prepara i dati di giua@school**, in uno di questi modi:
   - **File:** in phpMyAdmin apri il database di giua@school, premi **Esporta** e scegli il formato SQL. Dalla riga di comando:

     ```bash
     mysqldump --default-character-set=utf8mb4 nome_database > giua.sql
     gzip giua.sql
     ```
   - **Database:** se il registro può collegarsi al server MySQL, bastano indirizzo, nome del database e un utente che possa leggere.
4. **Con MySQL o MariaDB fai una copia del registro.** Con SQLite la fa il registro da solo, prima di cancellare.

Il file esportato contiene dati personali e sanitari di studenti e famiglie: non inviarlo per email e cancellalo quando hai finito.

## 1. Carica i dati

Scegli **giua@school**, trascina il file `.sql` o `.sql.gz` e premi **Leggi il file**, oppure compila i dati del database. In questo passaggio i dati si leggono soltanto.

- **File troppo grande:** accanto al campo è scritto il limite del server. Comprimi il file in `.gz`, usa il collegamento al database o fai aumentare `upload_max_filesize` e `post_max_size` di PHP.
- **Credenziali del database:** servono solo in quel momento e non si conservano.

![Scelta del registro di partenza e del file](.github/schermate/giuaschool-file.jpg)

## 2. Scegli la data

Il registro mostra quanto ha trovato e propone la data dell'ultima registrazione. La data divide i due registri: **fino a quel giorno compreso valgono i dati di giua@school**, dal giorno dopo resta ciò che avete scritto qui.

Uno scrutinio si copia se la sua data non è successiva a quella scelta: per avere anche quelli di fine anno scegli una data dopo lo scrutinio finale e gli esami dei giudizi sospesi.

![Dati trovati e scelta della data](.github/schermate/giuaschool-trovati.jpg)

## 3. Controlla gli abbinamenti

Ciò che ha lo stesso nome si abbina da solo. Per il resto il registro fa una proposta, quando ne ha una, e decidi tu.

- **Materie:** abbina ogni materia a quella corrispondente oppure lascia "Aggiungi come materia nuova".
- **Indirizzi:** corrispondono ai corsi di giua@school e decidono le materie previste nelle classi nuove.
- **Persone con lo stesso nome:** si riconoscono dal codice fiscale, oppure da nome e data di nascita. Se questi dati mancano, il registro chiede se è la stessa persona.
- **Esiti degli scrutini:** controlla a quale esito del registro corrisponde ognuno. In quinta "ammesso" diventa da solo "ammesso all'esame di Stato".

![Abbinamento di materie e indirizzi](.github/schermate/giuaschool-abbina.jpg)

![Esiti degli scrutini](.github/schermate/giuaschool-esiti.jpg)

## 4. Conferma due volte

Prima di cominciare vedi quante registrazioni saranno cancellate. Per andare avanti spunta la casella e scrivi di nuovo la data, poi conferma ancora. Fino a qui puoi tornare indietro senza conseguenze.

La copia può durare qualche minuto. Se chiudi la pagina prosegue da sola, purché siano attive le [operazioni automatiche](README.md#in-produzione) del registro.

![Riepilogo di ciò che si cancella e prima conferma](.github/schermate/giuaschool-conferma.jpg)

## 5. Leggi il risultato

Alla fine trovi che cosa è stato copiato, che cosa è stato tolto e che cosa va controllato a mano.

![Dati copiati e cose da controllare](.github/schermate/giuaschool-risultato.jpg)

## Dopo l'importazione

- **Codici fiscali:** completa quelli mancanti, che servono anche per creare le utenze e per l'accesso con SPID e CIE.
- **Password:** quelle di giua@school non valgono qui. Per genitori e studenti prepara le lettere con le credenziali; per i docenti crea la password dalla loro scheda.
- **Ore delle cattedre:** si contano dall'orario dei docenti di giua@school; senza orario valgono 1. Controllale prima di generare l'[orario](orario.md).
- **Supplenze:** giua@school non ne registra le date, che si ricavano dalla prima e dall'ultima firma del supplente. Controllale.
- **Studenti all'estero:** indica il periodo nella loro scheda.
- **Segreteria e ATA:** crea gli account del personale.

## Se qualcosa non va

- **La copia si interrompe:** il registro torna com'era prima, senza dati a metà. Il motivo è nel file di log del server.
- **Hai scelto una data o un abbinamento sbagliato:** puoi ripetere l'importazione. Lezioni, voti e presenze si sostituiscono e le persone già riconosciute non si raddoppiano.
- **Vuoi annullare tutto:** ripristina la copia di sicurezza fatta prima di cominciare. Si perde però ciò che è stato scritto dopo.
- **Gli scrutini non si copiano:** succede se nel registro quell'anno ha un numero di periodi diverso da giua@school.

## Limiti

- Il registro tiene un'ora di lezione per docente e classe: se un docente ha firmato nella stessa ora per due gruppi, ne resta una.
- Nella scala della religione "Mediocre" qui non c'è e diventa "Insufficiente".
- Dove lo scrutinio aveva voti separati per scritto, orale e pratico, diventano un voto solo: la media arrotondata.
- Le proposte di educazione civica dei diversi docenti diventano una sola: la media arrotondata.
- Le ore di assenza calcolate lezione per lezione non si copiano; restano quelle scritte nello scrutinio.
- Con versioni di giua@school diverse dalla 1.6 potrebbe mancare qualcosa.

Hai provato con una vera scuola? [Racconta com'è andata](https://github.com/comleoita/registro_elettronico/issues), senza allegare dati personali.
