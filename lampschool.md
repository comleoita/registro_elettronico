# Importare i dati da LAMPSchool

Se la tua scuola usa [LAMPSchool](https://github.com/scaforchio/LAMPSchool), puoi portare nel registro classi, persone, lezioni, voti, presenze, note e scrutini. Il registro legge i dati, chiede conferma dove non è sicuro e li copia da solo.

> [!WARNING]
> Questa funzione è stata provata con la struttura originale di LAMPSchool 2026.2 e dati inventati, **mai con i dati di una vera scuola**. Fai la prima prova su una copia del registro e tieni LAMPSchool acceso finché non hai controllato tutto.

Le immagini mostrano una scuola inventata: persone e dati non esistono.

[In breve](#in-breve) · [Che cosa si copia](#che-cosa-si-copia) · [Prima di cominciare](#prima-di-cominciare) · [1. Carica i dati](#1-carica-i-dati) · [2. Scegli la data](#2-scegli-la-data) · [3. Controlla gli abbinamenti](#3-controlla-gli-abbinamenti) · [4. Conferma due volte](#4-conferma-due-volte) · [5. Leggi il risultato](#5-leggi-il-risultato) · [Dopo l'importazione](#dopo-limportazione) · [Se qualcosa non va](#se-qualcosa-non-va) · [Limiti](#limiti)

## In breve

- **Chi può farlo:** il dirigente e i vicedirigenti, da **Impostazioni > Importa da un altro registro**, scegliendo LAMPSchool. Dalla stessa pagina si importa anche [da giua@school](giuaschool.md).
- **Un anno alla volta:** LAMPSchool tiene un database per ogni anno scolastico. Se ne hai più di uno, comincia dal più vecchio.
- **Che cosa si cancella:** lezioni, voti, presenze, note e scrutini di quell'anno già scritti nel registro, dall'inizio fino alla data che scegli. Il resto non si tocca.
- **LAMPSchool resta com'è:** il registro legge soltanto.

## Che cosa si copia

| Da LAMPSchool | Nel registro |
|---|---|
| Classi, plessi e specializzazioni | Classi con ordine di scuola, sede, indirizzo e coordinatore |
| Docenti e cattedre | Docenti, con un nuovo nome utente, e materie per classe |
| Alunni e cambi di classe | Studenti, con le classi frequentate durante l'anno |
| Tutori | Genitori, uniti se hanno più figli e coincide anche email, telefono o data di nascita |
| Lezioni e firme | Ore di lezione con argomenti e docente |
| Voti e giudizi | Voti scritti, orali e pratici, con il commento |
| Assenze, ritardi, uscite | Presenze, con le giustificazioni |
| Note individuali e di classe | Note |
| Scrutini | Voti, comportamento, giudizi, esiti e credito |

**Non si copiano** password, personale di segreteria e documenti allegati.

## Prima di cominciare

1. **Crea la scuola nel registro.** Nell'[installazione](README.md#installazione) indica il tipo di scuola, così trovi già indirizzi e materie giusti.
2. **Prepara i dati di LAMPSchool**, in uno di questi modi:
   - **File:** in phpMyAdmin apri il database di LAMPSchool, premi **Esporta** e scegli il formato SQL. Dalla riga di comando:

     ```bash
     mysqldump --default-character-set=utf8mb4 nome_database > lampschool.sql
     gzip lampschool.sql
     ```
   - **Database:** se il registro può collegarsi al server MySQL, bastano indirizzo, nome del database e un utente che possa leggere.
3. **Con MySQL o MariaDB fai una copia del registro.** Con SQLite la fa il registro da solo, prima di cancellare.

Il file esportato contiene dati personali di studenti e famiglie: non inviarlo per email e cancellalo quando hai finito.

## 1. Carica i dati

Trascina il file `.sql` o `.sql.gz` e premi **Leggi il file**, oppure compila i dati del database. In questo passaggio i dati si leggono soltanto.

![Scelta fra il file esportato e il database](.github/schermate/lampschool-file.jpg)

- **Prefisso delle tabelle:** serve solo se nello stesso database ci sono più scuole o più anni. Se manca, il registro elenca quelli trovati.
- **File troppo grande:** accanto al campo è scritto il limite del server. Comprimi il file in `.gz`, usa il collegamento al database o fai aumentare `upload_max_filesize` e `post_max_size` di PHP.
- **Credenziali del database:** servono solo in quel momento e non si conservano.

## 2. Scegli la data

Il registro mostra quanto ha trovato e propone la data dell'ultima registrazione di LAMPSchool.

![Dati trovati e scelta della data](.github/schermate/lampschool-trovati.jpg)

La data divide i due registri: **fino a quel giorno compreso valgono i dati di LAMPSchool**, dal giorno dopo resta ciò che avete scritto qui. Se avete iniziato a usare questo registro il 7 gennaio, scegli il 6 gennaio.

## 3. Controlla gli abbinamenti

Ciò che ha lo stesso nome si abbina da solo. Per il resto il registro fa una proposta, quando ne ha una, e decidi tu.

**Materie e indirizzi.** Abbina ogni materia a quella corrispondente oppure lascia "Aggiungi come materia nuova". L'indirizzo decide le materie previste nelle classi nuove.

![Abbinamento di materie e indirizzi](.github/schermate/lampschool-abbina.jpg)

**Persone con lo stesso nome.** Gli studenti si riconoscono dal codice fiscale, oppure da nome e data di nascita; i docenti da nome e data di nascita. Se questi dati mancano, il registro chiede se è la stessa persona. Nel dubbio guarda la data di nascita accanto al nome.

![Persone con lo stesso nome ed esiti degli scrutini](.github/schermate/lampschool-persone.jpg)

**Esiti degli scrutini.** Controlla a quale esito del registro corrisponde ognuno.

## 4. Conferma due volte

Prima di cominciare vedi quante registrazioni saranno cancellate. Per andare avanti spunta la casella e scrivi di nuovo la data.

![Riepilogo di ciò che si cancella e prima conferma](.github/schermate/lampschool-conferma.jpg)

Poi arriva l'ultima conferma. Fino a qui puoi tornare indietro senza conseguenze.

![Ultima conferma prima della copia](.github/schermate/lampschool-ultima.jpg)

La copia può durare qualche minuto. Se chiudi la pagina prosegue da sola, purché siano attive le [operazioni automatiche](README.md#in-produzione) del registro.

## 5. Leggi il risultato

Alla fine trovi che cosa è stato copiato, che cosa è stato tolto e che cosa va controllato a mano.

![Dati copiati, da controllare e tolti dal registro](.github/schermate/lampschool-risultato.jpg)

Apri qualche classe e confrontala con LAMPSchool: presenze, lezioni e voti sono già al loro posto.

![Registro di una classe importata](.github/schermate/lampschool-registro.jpg)

![Lezioni importate, con docente e argomento](.github/schermate/lampschool-lezioni.jpg)

## Dopo l'importazione

- **Password:** quelle di LAMPSchool non valgono qui. Per genitori e studenti prepara le lettere con le credenziali da stampare o inviare per email; per i docenti crea la password dalla loro scheda.
- **Ore delle cattedre:** LAMPSchool non le contiene e sono tutte a 1. Correggile prima di generare l'[orario](orario.md).
- **Studenti con certificazione:** indica il tipo nella loro scheda.
- **Codici fiscali non validi:** restano vuoti. Completali, perché servono anche per l'accesso con SPID e CIE.
- **Segreteria:** crea gli account del personale.

## Se qualcosa non va

- **La copia si interrompe:** il registro torna com'era prima, senza dati a metà. Il motivo è nel file di log del server.
- **Hai scelto una data o un abbinamento sbagliato:** puoi ripetere l'importazione dello stesso anno. Lezioni, voti e presenze si sostituiscono e le persone già riconosciute non si raddoppiano.
- **Vuoi annullare tutto:** ripristina la copia di sicurezza fatta prima di cominciare. Con SQLite il suo percorso è scritto in fondo al risultato. Si perde però ciò che è stato scritto dopo.
- **Gli scrutini non si copiano:** succede se nel registro quell'anno ha un numero di periodi diverso da LAMPSchool, per esempio due quadrimestri invece di tre trimestri.

## Limiti

- Se in LAMPSchool una materia ha voti di scrutinio separati per scritto, orale e pratico, qui diventano un voto solo: la media arrotondata.
- Le lezioni senza docente, materia o ora riconosciuti si saltano e compaiono fra le cose da controllare.
- Dalle versioni di LAMPSchool con una struttura diversa dalla 2026.2 potrebbe mancare qualcosa.

Hai provato con una vera scuola? [Racconta com'è andata](https://github.com/comleoita/registro_elettronico/issues), senza allegare dati personali.
