# Protocollo e accesso agli atti

Il protocollo dà un numero ai documenti che arrivano, che partono e che il registro produce, e li conserva cifrati. È un modulo spento di partenza: senza, il resto del registro funziona lo stesso e non prende numeri. Si attiva da **Impostazioni > Moduli del registro** o durante l'installazione.

> [!IMPORTANT]
> **Da solo non è a norma.** I documenti protocollati e il registro giornaliero vanno conservati nel tempo: la scuola deve affidarsi a una struttura esterna con i requisiti [AgID per la conservazione](https://www.agid.gov.it/it/piattaforme/conservazione). Il registro prepara i file, ma non è un sistema di conservazione.

Tutte le immagini mostrano persone, enti e documenti inventati.

[Chi può fare cosa](#chi-può-fare-cosa) · [Documenti in arrivo](#documenti-in-arrivo) · [Assegnare e restituire](#assegnare-e-restituire) · [Gare in busta chiusa](#gare-in-busta-chiusa) · [Raccomandate](#raccomandate) · [Firme ricevute](#firme-ricevute) · [Copie conformi](#copie-conformi) · [Scarto](#scarto) · [Servizi esterni](#servizi-esterni) · [Emergenza](#registro-di-emergenza) · [Accesso agli atti](#accesso-agli-atti) · [Manuale di gestione](#manuale-di-gestione) · [Da sapere](#da-sapere)

> [!WARNING]
> **Marca temporale, sigillo elettronico e invio al conservatore non sono mai stati provati con un vero fornitore.** Sono stati provati solo con risposte simulate e certificati di prova. Anche lo scarto è stato provato solo con documenti inventati: prima di usarlo fai una copia di sicurezza.

## Chi può fare cosa

| | Dirigente e vicedirigenti | Segreteria e DSGA | Chi ha il permesso "Protocollo" | Gli altri |
|---|---|---|---|---|
| **Protocollare, assegnare, rilasciare copie** | Sì | Sì | Sì | No |
| **Vedere un documento** | Sì | Sì, le riservate solo se autori o assegnatari | Come la segreteria | Solo ciò che viene loro assegnato |
| **Preparare uno scarto** | Sì | Sì | No | No |
| **Autorizzare ed eseguire lo scarto** | Sì | No | No | No |
| **Sigillo e servizi esterni** | Sì | No | No | No |
| **Decidere una richiesta di accesso** | Sì | No, la preparano | No, la prepara | No |

## Documenti in arrivo

![Documenti da protocollare, con l'avviso di ritardo](.github/schermate/protocollo-da-fare.jpg)

Quello che arriva per posta aspetta in **Da fare**. La scuola sceglie entro quanti giorni lavorativi va registrato, tre se non cambia nulla. Oltre il termine compare un avviso, chi lavora al protocollo riceve un avviso ogni giorno lavorativo e per registrare bisogna scrivere il motivo del ritardo.

## Assegnare e restituire

Chi riceve un documento lo prende in carico e segna quando ha finito. Se non è per lui lo restituisce con un motivo: torna fra le cose da fare del protocollo, che lo assegna a un'altra persona o a un altro ufficio. Tutti i passaggi restano scritti.

## Gare in busta chiusa

Un'offerta si può registrare come busta chiusa, con la gara e il termine. Finché non viene aperta nessuno legge i file, nemmeno il dirigente, e i file non entrano nei pacchetti per la conservazione. All'apertura si scrivono i presenti; giorno, ora e nome di chi apre restano nella storia.

Le gare si svolgono di norma sulle piattaforme digitali previste dal D.Lgs. 36/2023: questa funzione serve per i casi rimasti fuori.

## Raccomandate

Per ogni destinatario si annotano numero e data di spedizione, poi l'esito (consegnata, giacenza, rifiutata...) e la scansione della ricevuta di ritorno.

## Firme ricevute

![Azioni su un file protocollato](.github/schermate/protocollo-file.jpg)

Il registro controlla le firme digitali dei PDF e dei file `.p7m` arrivati: che il file non sia cambiato, chi ha firmato, se il certificato è qualificato, scaduto o revocato. Lo fa da solo quando legge la posta, oppure con **Altro > Controlla le firme**. Il documento dentro una busta `.p7m` si apre senza altri programmi.

"Firma integra, da controllare" vuol dire che il file è intatto ma qualcosa del certificato non torna, ed è scritto che cosa. Il controllo guarda la situazione del giorno in cui si fa: una firma valida un anno fa può risultare con il certificato scaduto. Non sostituisce un servizio di verifica qualificato.

## Copie conformi

Da **Altro > Copia conforme** si ottiene il PDF con in fondo il foglio di attestazione: numero di protocollo, impronta, uso, luogo e data. Si può stampare e firmare a mano, oppure aggiungere ai file del protocollo e firmare digitalmente. Senza la firma di chi la rilascia non vale.

Se l'originale è su carta bisogna dichiarare di aver confrontato la scansione.

## Scarto

![Proposta di scarto](.github/schermate/protocollo-scarto.jpg)

Da **Protocollo > Impostazioni > Scarto**:

1. il registro trova i documenti con il tempo di conservazione scaduto. Restano fuori quelli senza un termine, in fascicoli ancora aperti, pubblicati o in busta chiusa;
2. chi controlla toglie dall'elenco ciò che va ancora conservato, con il motivo;
3. il dirigente manda l'elenco in PDF alla Soprintendenza archivistica e annota la data;
4. arrivata l'autorizzazione, ne annota gli estremi, poi scrive come si eliminano gli originali e conferma.

I file spariscono per sempre dal protocollo. Numero, oggetto e impronta restano, e il verbale di scarto prende un suo numero.

Il registro elimina solo ciò che sta nel protocollo: vanno cancellati a parte le copie di sicurezza, la carta, i file presso il conservatore e i dati ancora presenti nelle altre pagine del registro.

## Servizi esterni

Da **Protocollo > Impostazioni > Servizi esterni**. Sono facoltativi, a pagamento e spenti finché la scuola non inserisce i dati del suo fornitore. Password e chiavi si salvano cifrate.

| Servizio | A che cosa serve | Che cosa chiedere al fornitore |
|---|---|---|
| **Marca temporale** | Prova che un file esisteva a una certa ora. Anche da sola, ogni notte, sul registro giornaliero | Indirizzo RFC 3161, utente e password |
| **Sigillo elettronico** | La firma della scuola, non di una persona, su un PDF | API della Cloud Signature Consortium, versione 1 |
| **Conservatore** | Riceve ogni notte i pacchetti con i documenti del giorno prima | Cartella SFTP con l'impronta della chiave del server, oppure indirizzo HTTPS |

Per marca e sigillo parte solo l'impronta, mai il documento. Al conservatore invece arrivano i documenti, anche riservati: va nominato responsabile del trattamento. La conservazione inizia quando rilascia il rapporto di versamento, che si annota a mano.

## Registro di emergenza

Se il protocollo non funziona si apre il registro di emergenza e si scrive quante registrazioni si fanno ogni giorno. Dopo 24 ore il registro ricorda che serve una nuova autorizzazione. Alla ripresa ogni registrazione prende il numero ordinario.

## Accesso agli atti

![Una richiesta di accesso](.github/schermate/accesso-atti.jpg)

Da **Comunicazioni > Accesso agli atti** si seguono le richieste di accesso ai documenti (L. 241/1990) e di accesso civico, semplice e generalizzato (D.Lgs. 33/2013).

- **Scadenze** calcolate dal registro, con festivi, precisazioni e tempi per i controinteressati, e avvisi prima che passino.
- **Controinteressati**: lettera di avviso in PDF, dieci giorni per opporsi, blocco dell'accoglimento finché non sono passati.
- **Decisione** del dirigente, con motivazione quando non si accoglie per intero, provvedimento in PDF, consegna e riesame.
- **Registro degli accessi** da esportare e, se la scuola vuole, da pubblicare sul sito. Compaiono solo le richieste con un testo scritto apposta: quello con nomi, email o codici fiscali viene rifiutato.

Funziona anche a protocollo spento, senza numero. Il santo patrono non è fra i festivi considerati.

## Manuale di gestione

Il modello ha 24 capitoli, dal glossario allo scarto. È una bozza: le parti con i puntini le decide la scuola, poi il dirigente lo adotta e lo pubblica. Si modifica da **Modelli dei documenti**. Chi l'aveva già cambiato tiene il proprio testo e trova quello nuovo con "Ripristina l'originale".

## Da sapere

- Il programma non è certificato e non è un sistema di conservazione.
- Manca la segnatura XML nei messaggi PEC.
- Norme e termini vanno verificati prima dell'uso reale: il registro aiuta a rispettarli, ma non sostituisce il responsabile della gestione documentale.
