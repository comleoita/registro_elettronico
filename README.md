# Registro elettronico open source per le scuole italiane

[![Test](https://github.com/comleoita/registro_elettronico/actions/workflows/test.yml/badge.svg)](https://github.com/comleoita/registro_elettronico/actions/workflows/test.yml) [![Licenza: AGPL v3](https://img.shields.io/badge/licenza-AGPL%20v3-blue.svg)](LICENSE)

Registro di classe, voti, scrutini e pagelle, orario automatico, circolari, protocollo, sito della scuola: un programma libero e gratuito, realizzato con Laravel 13 e PHP e con l'aspetto di [Bootstrap Italia](https://italia.github.io/bootstrap-italia/).

> [!WARNING]
> **Versione 1.1.0.** Non risulta ancora usata in una scuola vera: può contenere errori anche gravi e non ha certificazioni né verifiche di sicurezza indipendenti. Provalo con dati inventati. Prima di usarlo con dati veri la scuola deve fare le proprie verifiche: norme, GDPR, sicurezza, copie di sicurezza e conservazione a norma dei documenti. Leggi le [avvertenze](#avvertenze) e l'elenco delle [parti non ancora provate dal vivo](#parti-non-ancora-provate-dal-vivo).

*An open source electronic school register for Italian schools (class register, grades, report cards, timetabling, records management), built with Laravel. Version 1.1.0, not yet used in a real school: evaluate it with test data first.*

![Registro di classe con le presenze](.github/schermate/registro.jpg)

| Voti | Sito della scuola |
|---|---|
| ![Griglia dei voti](.github/schermate/voti.jpg) | ![Pagina iniziale del sito](.github/schermate/sito.jpg) |

**[Guarda tutte le schermate](SCHERMATE.md)**: orario, scrutini, sostituzioni, protocollo, elezioni, vista dal telefono e documenti in PDF.

Guide con le schermate:

- **[Orario](orario.md)**: da aule e disponibilità alla generazione automatica, fino alle stampe.
- **[Pagelle](pagelle.md)**: i documenti di valutazione di primaria, medie e superiori, con competenze, giudizio sospeso e tabellone.
- **[Magazzino](magazzino.md)** e **[inventario](inventario.md)**: materiale di consumo, richieste del personale, beni affidati, etichette e inventario della scuola secondo il D.I. 129/2018.
- **[Gestione scioperi](scioperi.md)**: scadenze, risposte del personale, previsione per classe, foglio delle firme in A3, avvisi e dati finali.
- **[Mensa](mensa.md)**: iscritti, presenze a pasto, diete, menu, foglio per la cucina e conteggi del mese. Senza pagamenti.
- **[Scambio con il SIDI](sidi.md)**: elenchi del Ministero confrontati con il registro, file nei tracciati pubblicati e prospetti. Si scarica e si carica a mano.
- **[Erasmus ed eTwinning](erasmus.md)**: progetti, selezioni, mobilità, autorizzazioni, documenti, conti e scadenze, con uno o più referenti nominati dal dirigente.
- **[Aule e spazi](aule.md)**: disegno della scuola, capienza, disposizione delle classi, aule per materia (DADA) e piante da stampare.
- **[Sito della scuola](sito-web.md)**: contenuti, dati presi dal registro, albo online e minisiti.
- **[Dominio della scuola](dominio.md)**: riconosce chi gestisce il DNS e, con Cloudflare, crea i record per sito, registro, minisiti e CNS.
- **[Giornalino](giornalino.md)**: il giornale degli studenti, in rete e in PDF, con un impaginatore e nove tipi di [giochi](giochi.md).
- **[Importare da LAMPSchool](lampschool.md)**: dal file SQL o dal database, con anteprima e doppia conferma.
- **[Importare da giua@school](giuaschool.md)**: l'anno in corso, dal file SQL o dal database, con anteprima e doppia conferma.
- **[Scuola-lavoro, ex PCTO](scuola-lavoro.md)**: ore e percentuali per classe, convenzioni, percorsi in azienda e ore automatiche dalle attività.
- **[API per un'app](api.md)**: funzioni per famiglie, docenti e dirigenza con gli stessi permessi delle pagine, accesso dal browser e dispositivi scollegabili. Spente finché il dirigente non le accende.
- **[Elezioni](elezioni.md)**: dalla preparazione al seggio, fino ai decreti di nomina.
- **[Firma digitale](firma.md)**, *in sviluppo*: firma dei documenti con la tessera. Potrebbe avere seri problemi di sicurezza: è un modulo spento, che la dirigenza può attivare per provarlo.

## Funzioni

- **Anagrafiche** di studenti, genitori e docenti: importazione da CSV ed Excel con anteprima, esportazione in PDF intestato, CSV ed Excel. Dirigenza e segreteria aprono per ogni persona, personale compreso, una scheda con foto, dati, residenza e contatti; per gli studenti anche quelli dei genitori.
- **Codice fiscale** obbligatorio per tutti: il registro lo controlla, riconosce i casi di omocodia e ne ricava sesso, data e luogo di nascita. I comuni e gli Stati esteri vengono dalle [tabelle dell'ANPR](https://www.anagrafenazionale.interno.it/).
- **Classi e indirizzi**: elenco degli indirizzi con il quadro orario di ogni anno, le materie e le classi di concorso. Le materie della classe derivano dall'indirizzo e dall'anno.
- **Istituti comprensivi e plessi**: ordini di scuola diversi nello stesso registro, con indirizzi, materie, voti o giudizi e pagelle dell'ordine di ogni classe; per ogni plesso codice, orario delle lezioni e responsabile. Un docente può lavorare in più plessi. La scuola dell'infanzia non è compresa.
- **[Importazione da LAMPSchool](lampschool.md)**: un anno alla volta, dal file SQL o dal database, con anteprima, scelte da confermare e doppia conferma prima di sostituire i dati.
- **[Importazione da giua@school](giuaschool.md)**: l'anno in corso, nella stessa pagina di quella da LAMPSchool, con scelte da confermare e doppia conferma.
- **Cattedre** controllate con le classi di concorso del Ministero.
- **Scuola primaria**: tempo scuola di 24, 27, 30 o 40 ore, giudizi sintetici, obiettivi di apprendimento facoltativi in [pagella](pagelle.md#scuola-primaria).
- **[Mensa](mensa.md)** (modulo a scelta): presenze a pasto dal registro di classe, diete speciali con certificato cifrato, menu con allergeni, disdette delle famiglie e foglio per la cucina.
- **Ritiro degli alunni** (primaria e medie): persone delegate dai genitori e approvate dalla segreteria, uscita da soli e avvertenze per chi è all'uscita. Documenti e telefoni sono cifrati.
- **[Orario automatico](orario.md)**: genera l'orario da cattedre, vincoli, aule, laboratori e palestre con capienza. Consultazione aperta a tutti, ricerca e stampe per classe, docente e aula.
- **[Aule e spazi](aule.md)**: disegno dei piani, anche sopra la mappa catastale dell'Agenzia delle Entrate, capienza proposta e confermata dalla scuola, ricerca "Dove si trova" per il registro e per il sito, disposizione automatica delle classi con regole personalizzate, aule per materia (DADA) collegate all'orario, piante in A4 e A3.
- **Docenti a tempo determinato**: contratti, scadenze, accesso consentito solo durante il contratto.
- **Assenze e supplenze**: assenze dei docenti e supplenze su cattedra per un periodo.
- **Ore a disposizione**: compaiono nell'orario del docente come DISPOSIZIONE (D).
- **Sostituzioni** (dirigente e vicedirigenti): docenti assenti tutto il giorno o solo in alcune ore, copertura automatica con i docenti a disposizione, prima quelli della classe. Le ore scoperte sono in rosso, quelle a pagamento in arancione. Se resta scoperta la prima o l'ultima ora si può far entrare dopo o uscire prima la classe, con l'avviso in agenda. Due stampe A3: il foglio da esporre, senza assenti né motivi, e il report per la dirigenza.
- **Registro di classe**: firme, argomenti, presenze della giornata (presente, assente, in gita, ritardo, uscita) e di ogni ora firmata, giustificazioni, note. Il ritardo breve non si giustifica, l'argomento si corregge senza firmare di nuovo, una lezione può avere i suoi materiali e una nota sul giorno può restare fra colleghi. Dal nome dello studente si aprono dati di nascita, telefoni ed entrate o uscite permanenti approvate.
- **Prospetti e stampe della classe**: assenze giorno per giorno per settimana o per mese, assenze di un periodo totali e per materia con ore e percentuali, pagellina informativa con i voti fino a oggi, stampa del registro anche ad anno in corso. In PDF e, per le assenze, Excel e CSV.
- **Voti** in una griglia a colonne: una casella vuota per un voto, il numero della colonna per tutta la classe; con pesi, medie e un termine per le modifiche deciso dal dirigente. **Agenda** con compiti, verifiche e comunicazioni.
- **Circolari e comunicazioni** a numerazione progressiva, con destinatari selezionabili, presa visione, adesione, immagini e allegati. Una circolare si può eliminare: resta annullata nel protocollo e il suo numero torna disponibile.
- **Attività extrascolastiche**: gruppi di studenti, incontri, presenze e attestato finale.
- **[Elezioni](elezioni.md)** (Comunicazioni > Elezioni): voto elettronico segreto per consigli di classe, consiglio di istituto, consulta provinciale e organo di garanzia; liste, manifesti, scrutinio, verbale, decreti di nomina e surroghe, protocollati da soli. Per ogni elezione si sceglie fra voto online, a scuola o entrambi. A scuola la commissione prepara un codice monouso, anche da dire a voce (`BRESCIA-5003`), e lo stampa su carta termica o lo scrive su tagliandi vuoti da ritagliare, in A4 o A3; trova chi vota per nome o leggendo la tessera sanitaria con un lettore di codici a barre. Se la dirigenza lo chiede, prima del codice si registra il documento di identità. Richiede l'estensione PHP `sodium` e il comando pianificato. Il voto online va previsto nel regolamento di istituto.
- **Riunioni**: convocazioni anche multiple con messaggi pronti, ordine del giorno, presenze, seduta a distanza, votazioni online o registrate dal presidente, delibere, verbali, firme per singolo documento, riunioni di scrutinio e archivio dei documenti.
- **Modelli** di attestati, convocazioni, verbali e delibere modificabili, con copia di ogni versione precedente.
- **Scrutini**: si aprono da soli quando viene convocato il Consiglio di classe; proposte, tabellone, asterisco per la sufficienza con lieve aiuto, verbale, pagelle, comunicazione delle carenze, scrutinio differito. Segreteria e dirigenza li pubblicano alle famiglie anche per più classi insieme.
- **Consiglio di classe**: nel tabellone ogni docente con le sue materie; chi è assente ha un sostituto, anche di un'altra materia, che propone i voti al suo posto e compare nel verbale.
- **[Pagelline e conferme di lettura](pagelle.md#pagelline-a-metà-periodo)**: a metà periodo il Consiglio di classe consegna voti, presenze e note. Pagelle, recuperi e pagelline stanno nella sezione Scrutini delle famiglie, dove ogni genitore e lo studente confermano di averli letti.
- **Credito scolastico**: solo nello scrutinio finale, scegliendo fra minimo e massimo della fascia data dalla media, con i criteri del Collegio dei docenti riportati dalla dirigenza.
- **Educazione civica**: tutti i docenti della classe firmano, assegnano compiti e danno voti; il coordinatore propone il voto di scrutinio e il Consiglio lo discute insieme.
- **Prove di recupero**: dopo gli scrutini finali il registro conta i giudizi sospesi e propone giorni, aule con capienza e docenti (almeno due); i sostituti d'ufficio li conferma la dirigenza.
- **Calendario di scrutini e consigli**: trova giorni e orari in cui docenti e aule sono liberi, tenendo conto dell'orario, e lo pubblica.
- **Moduli**: richieste online con moduli personalizzabili; verbali delle prove di evacuazione con le classi mancanti. Per entrate e uscite il dirigente decide protocollo, preavviso e chi approva (ufficio dirigenza, coordinatore, docenti delle ore perse o tutto il consiglio); quelle permanenti passano sempre da protocollo e ufficio dirigenza.
- **Richieste dei docenti**: ferie, permesso (anche a ore), gita e scambio orario; se accolte, il docente risulta assente e le sue ore vanno fra quelle da coprire. Nello scambio le ore risultano già coperte dal collega.
- **Autorizzazioni** per uscite, viaggi ed eventi: basta un genitore, ma il diniego dell'altro sospende la partecipazione; i maggiorenni firmano per sé. Prima della raccolta delle adesioni la gita si approva: chi decide (coordinatore, vicedirigente o dirigente) dipende da soglie regolabili su giorni e accompagnatori. Un docente non può accompagnare due uscite nello stesso periodo.
- **Assemblee degli studenti**: le chiedono i rappresentanti in carica, con i limiti di legge; approvate dalla dirigenza, vanno in agenda.
- **Consultazioni** nominali o anonime: in quelle anonime le risposte non sono collegate alle persone e gli esiti compaiono solo dopo la chiusura e sopra una soglia minima.
- **Classi articolate**: dalla scheda della classe si scelgono due o più indirizzi; il registro confronta i quadri orari e propone materie comuni e separate, gruppi, studenti e posti scoperti. Orario, sostituzioni, registro, voti e scrutini seguono i gruppi.
- **Ora di religione**: attività alternativa, studio assistito o libero, uscita o ingresso posticipato, con giudizio in pagella.
- **Registro di sostegno**: alunni seguiti, firma insieme al docente di materia e diario cifrato e riservato.
- **Documenti**: piani di lavoro, programmi, relazioni e documento del 15 maggio con consegna e approvazione; osservazioni e appunti personali; certificazione delle competenze (D.M. 14/2024); incarichi, anche con nome libero, con decreto di nomina da inviare e protocollare a scelta.
- **Classe virtuale**: un corso per ogni cattedra, creato da solo, con bacheca, risposte e persone nominate con @, lezioni, compiti con consegna e griglie, quiz con correzione automatica e domande importabili da un file JSON; compiti in agenda e voti riportati nel registro. Dirigente e vicedirigenti lavorano in tutti i corsi, con il loro nome.
- **Avvisi** nel registro e, a scelta di ogni utente, per email, Telegram o SMS, con riepilogo giornaliero delle circolari. Gli SMS richiedono un contratto con un fornitore e dicono solo che c'è una novità.
- **Accessi**: password dimenticata, codice temporaneo con codici di recupero, Google Workspace, SPID, CIE ed eIDAS con il Gateway del Ministero oppure installati a scuola, CNS, controllo delle sessioni aperte.
- **Accesso unico**: con le credenziali del registro si entra in Google Workspace, WordPress e altri siti (OpenID Connect).
- **Google Workspace**: si sceglie chi gestisce l'accesso, Google o il registro; account, unità organizzative e gruppi per classe di studenti, docenti e ATA si aggiornano dal registro.
- **Posta elettronica** in un solo posto: ricezione (IMAP o POP) e invio (SMTP) separati per PEO e PEC, con conferme di ricezione e di protocollo a scelta. Avvisi e credenziali possono partire da un indirizzo dedicato, anche creato dal registro in Google Workspace.
- **Posta con protocollo**: le email si leggono, si scrivono e hanno risposta dal registro; ogni messaggio spedito prende il numero in uscita e resta nella stessa conversazione.
- **[Magazzino](magazzino.md)**: materiale di consumo con carico, scarico, conteggi, avviso sotto scorta e giornale dei movimenti; richieste di docenti e personale, approvate anche in parte; beni fino a 200 euro con affidamento, verbale di consegna, restituzione ed etichette con codice QR. Lo gestiscono dirigenza, segreteria e gli addetti scelti dalla dirigenza. Prima di stampare le etichette imposta `APP_URL` con l'indirizzo definitivo del registro.
- **[Scambio con il SIDI](sidi.md)**: confronto fra gli elenchi scaricati dal portale e le schede degli studenti; codici ministeriali di sedi, indirizzi, piani di studi e materie; file di frequenze, scrutini ed esiti con i controlli prima della preparazione; nove prospetti in Excel, CSV o PDF.
- **[Erasmus ed eTwinning](erasmus.md)**: progetti di mobilità, partenariati ed eTwinning; avvisi, candidature e graduatorie; autorizzazioni delle famiglie e dati di viaggio cifrati; accordi, contratti e attestati; stima del contributo e spese; studenti all'estero e docenti assenti segnati da soli alla conferma.
- **[Inventario della scuola](inventario.md)** (D.I. 129/2018): registri per categoria e per i beni di altri enti, numeri progressivi e giornale delle scritture, discarico con provvedimento del dirigente, ricognizione, rinnovo, passaggio di consegne fra DSGA, sub-consegnatari dei plessi e situazione patrimoniale.
- **Libri di testo** (Didattica > Libri di testo): adozioni per classe proposte dai docenti, spesa confrontata con il tetto del D.M. 51/2026 (riduzioni del 10% e 30%, incremento fino al 20% motivato e approvato), elenco nel verbale del consiglio, delibera del collegio, pagina sul sito e per le famiglie, PDF ed Excel. I libri si cercano per titolo grazie ai [dati aperti del Ministero](https://dati.istruzione.it/opendata/opendata/catalogo/elements1/?area=Adozioni+libri+di+testo) (licenza IODL 2.0), importati per regione; se un libro manca, i dati arrivano dal [catalogo nazionale delle biblioteche (SBN)](https://opac.sbn.it/) o da [Open Library](https://openlibrary.org/), per ISBN o titolo. Le copertine arrivano da biblioteche.cloud e, se mancano, da Open Library: si controllano, si ridisegnano e si conservano nel registro; si possono anche caricare a mano. Ai servizi si invia solo il testo cercato o l'ISBN. Gli indirizzi sono in `config/libri.php` e la ricerca in rete si può spegnere. **Prima dell'uso reale la scuola verifichi le condizioni d'uso dei servizi, in particolare per le copertine.**
- **Certificati** (Comunicazioni > Certificati): iscrizione, frequenza, voti finali, esame di Stato, sostitutivo del diploma del primo ciclo, servizio e testo libero. Due registri numerati (studio e servizio), dicitura dell'art. 40 del D.P.R. 445/2000, bollo, protocollo, fascicolo, consegna dal registro o per email. I testi si cambiano da Impostazioni > Modelli.
- **[Sito della scuola](sito-web.md)** facoltativo, davanti al registro: menu e pagine secondo il modello nazionale per le scuole.
- **Immagini del sito**: raccolta a riquadri con ricerca per nome e parole chiave. Nell'editor le immagini si caricano, si trascinano o si incollano; quelle inserite nei documenti restano riservate a chi li può leggere.
- **Minisiti tematici** (Erasmus, eTwinning, biblioteca...) in `/minisiti/nome` o su un dominio proprio, con colori, menu e piè di pagina propri, affidabili anche a studenti.
- **Nuovo anno scolastico**: classi, cattedre e destinazioni degli studenti si preparano in bozza dagli scrutini; il dirigente attiva quando tutto è pronto e può annullare.
- **Archivio dei registri** in PDF, cifrato e con impronta SHA-256.
- **[Protocollo e archivio documentale](protocollo.md)**: registro unico in entrata, uscita e interno, segnatura con posizione, grandezza e colore a scelta, codici QR di verifica facoltativi, titolario ministeriale, albo online e amministrazione trasparente, fascicoli, registro giornaliero e di emergenza.
- **[Protocollo, controlli e procedure](protocollo.md)**: documenti restituiti e riassegnati, avviso sui ritardi, gare in busta chiusa, raccomandate, controllo delle firme ricevute, copie conformi, scarto autorizzato; marca temporale, sigillo e conservatore con un fornitore esterno.
- **[Accesso agli atti](protocollo.md#accesso-agli-atti)**: richieste documentali e di accesso civico con scadenze, controinteressati, riesame e registro degli accessi pubblicabile senza dati personali.
- **Ricerca veloce** di studenti, classi, docenti e pagine (`Ctrl+K`).
- **Colloqui** con posti e orari modificabili anche dopo averli inseriti, **materiali didattici, documenti PEI e PDP**, area famiglia e registro delle attività.

## Requisiti

- PHP 8.4.1 o successivo (sviluppato e provato con 8.6) con le estensioni `pdo_sqlite` o `pdo_mysql`, `mbstring`, `openssl`, `sodium`, `gd`, `zip`, `intl`, `fileinfo`
- Composer 2
- SQLite (predefinito) oppure MariaDB/MySQL

Vuoi usare un hosting condiviso, come Aruba? Leggi prima [che cosa funziona e che cosa no](#su-un-hosting-condiviso-aruba-e-simili).

Node non serve: i file di Bootstrap Italia e dell'editor di testo sono già nel progetto.

## Installazione

Il modo più semplice è dal browser: esegui `composer install`, punta il server web alla cartella `public` e apri l'indirizzo del registro. Si apre l'installazione guidata, che chiede il codice scritto in `storage/app/codice-installazione.txt`, controlla i requisiti, chiede il tipo di scuola e i moduli da usare, prepara il database e crea il dirigente. Alla fine cancella da sola la cartella `public/install`.

In alternativa, dalla riga di comando:

```bash
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate
php artisan registro:installa
php artisan serve
```

Con questa seconda strada elimina a mano la cartella `public/install`, che comunque non si riapre quando il registro è configurato. `registro:installa` chiede il tipo di scuola (oppure `--tipo=comprensivo`), i moduli da usare (oppure `--moduli=registro,orario,sostituzioni`), il nome della scuola, nome e codice fiscale del dirigente, carica i dati di base e mostra una password temporanea, da cambiare al primo accesso.

### Scuola dimostrativa

In alternativa a `registro:installa`, per provare il programma con dati inventati:

```bash
php artisan migrate:fresh --seed --seeder=DemoSeeder
```

**Il comando cancella il database esistente.** Tutti gli utenti hanno password `Registro2026`:

| Ruolo | Nome utente |
|---|---|
| Dirigente, vicedirigente, segreteria | `dirigente`, `aldo.ferri`, `segreteria` |
| Docente coordinatore | `clara.manzi`, `sergio.volpi` |
| Docenti | `irene.barone`, `silvia.pace`, `ugo.donati`, `lucia.sorrentino`, `marco.benedetti` |
| Supplente | `noemi.rizzi` |
| Studenti | `alice.abate`, `chiara.amato` e gli altri |
| Genitori | `beatrice.abate`, `giulia.amato` e gli altri |

Per provare il programma con numeri realistici, dopo la scuola dimostrativa:

```bash
php artisan db:seed --class=ScuolaGrandeSeeder
```

Porta la scuola a 1000 studenti in 46 classi, con docenti di ruolo e a tempo determinato, posti scoperti, orario, assenze e voti. Dura circa due minuti e lascia invariati i dati già presenti, tranne l'orario, che viene rigenerato (il precedente resta fra le versioni).

Per aggiungere una classe articolata di prova (ripetibile, non modifica i dati esistenti):

```bash
php artisan db:seed --class=ClasseArticolataSeeder
```

I dati dimostrativi non si caricano con `APP_ENV=production`.

## Nomi utente

Le nuove utenze di docenti e studenti sono `nome.cognome`, quelle dei genitori `gen1.nome.cognome` e `gen2.nome.cognome` del figlio (il maggiore, se sono più di uno); per gli omonimi si aggiunge un numero (`mario.rossi`, `mario.rossi2`). Per uniformare quelle esistenti: `php artisan registro:nomi-utente` (con `--prova` mostra soltanto le modifiche).

I collaboratori scolastici e gli assistenti tecnici hanno un ruolo proprio: la segreteria crea l'utenza da **Anagrafiche > Utenze e credenziali**. Ricevono circolari e convocazioni e votano come personale ATA, ma non aprono registro, voti e schede degli studenti.

Da **Anagrafiche > Lettere con le credenziali** segreteria e dirigenza stampano o mandano per email, per molte classi insieme, il nome utente e una password provvisoria. Se si entra in Google dal registro, la lettera riporta anche l'account Google.

Al posto del nome utente si possono scrivere l'email o il codice fiscale. Chi ha più utenze con lo stesso codice fiscale, per esempio docente e genitore, passa dall'una all'altra dal menu personale.

Il codice fiscale è obbligatorio per tutti. Chi non ne ha uno valido, per esempio perché arriva da un altro registro, non può usare il registro finché non lo inserisce chi gestisce le anagrafiche: la segreteria per tutti, tranne che per sé, dove lo fa la dirigenza. Un codice già valido di dirigente e vicedirigenti lo cambia solo il dirigente.

Quando cambia il dirigente, anche la segreteria registra quello nuovo da **Utenze e credenziali > Cambio del dirigente**, con gli estremi della nomina. Dirigenza e segreteria ricevono un avviso e possono annullare; al primo accesso del nuovo dirigente l'utenza di quello precedente si disattiva.

L'accesso con SPID, CIE o CNS confronta solo il codice fiscale con quello in anagrafica. Come attivarli: [guida a SPID, CIE e CNS](guide/spid-cie-cns.md).

## Ruoli

| Ruolo | Che cosa può fare |
|---|---|
| Dirigente | Tutto: gestione, tema, modelli, termini, riapertura di scrutini e verbali. Può correggere qualsiasi voto. |
| Vicedirigente | Come il dirigente, tema escluso. Può avere anche cattedre proprie. |
| DSGA | Tutto quello che vede la segreteria, più gli inventari e l'**Ufficio del DSGA**: compiti di legge, scadenze del programma annuale e del conto consuntivo, collegamenti. La contabilità si tiene sul SIDI. |
| Segreteria | Anagrafiche, classi, cattedre, assenze e supplenze su cattedra, circolari e utenze. Non vede i voti giornalieri. |
| Docente | Registro, voti e compiti per le proprie cattedre; comunicazioni in agenda per tutte le classi. |
| Coordinatore | È un docente indicato nella classe: ne vede tutti i voti e ne gestisce lo scrutinio. |
| Studente e genitore | Solo i dati propri o dei propri figli. Il genitore giustifica e prenota i colloqui; lo studente maggiorenne lo fa da solo e la scuola decide se possono farlo ancora anche i genitori. |

L'impostazione sulla firma in sostituzione, attiva all'inizio, permette a ogni docente di firmare una supplenza in qualsiasi classe. Se si disattiva, serve l'assegnazione della segreteria.

## Importazione

La prima riga contiene i nomi delle colonne; sono obbligatorie `Cognome`, `Nome` e, per ogni persona nuova, il codice fiscale. La pagina di importazione elenca le altre colonne riconosciute. Un codice fiscale già presente aggiorna la scheda esistente.

Un file non aggiunge il codice fiscale a dirigente e vicedirigenti, a chi ha un'utenza con un codice diverso o quando il codice non corrisponde a cognome e nome: quelle righe si scartano, con il motivo, e il codice si scrive dalla scheda della persona.

## Moduli del registro
Da **Impostazioni > Moduli del registro** dirigente e vicedirigenti attivano o disattivano, uno per uno: registro elettronico, orario, sostituzioni, CAD e disposizione aule, protocollo e gestione documentale, libri di testo, scuola-lavoro (ex PCTO), classe virtuale, sito web, elezioni, magazzino, scambio con il SIDI, Erasmus ed eTwinning. Durante l'installazione si sceglie quali usare. Protocollo, mensa e firma digitale partono spenti. La scuola-lavoro non compare e non si può attivare dove non ci sono le superiori, per esempio in un istituto comprensivo.

- Prima di disattivare, una finestra elenca che cosa cambia. I dati restano e si ritrovano riattivando.
- Sostituzioni richiede Orario; Classe virtuale richiede Registro elettronico.
- **Il protocollo da solo non è a norma**: prima di attivarlo la scuola deve affidarsi a una struttura esterna con i requisiti [AgID per la conservazione](https://www.agid.gov.it/it/piattaforme/conservazione). Una finestra lo ricorda a chi lo attiva.
- Senza il protocollo i documenti nuovi non prendono numero né timbro. Per i pulsanti *Albo online* e *Amministrazione trasparente* si scrivono gli indirizzi del servizio esterno in **Sito web > Dal registro al sito**.
- Le elezioni non si possono disattivare mentre una votazione è in corso.

## Orario automatico

Tutti i passaggi con le schermate: [Orario delle lezioni](orario.md).

Da **Orario > Genera e pubblica** si creano una o più bozze, si confrontano e si pubblica quella scelta. Dalla pagina il calcolo dura al massimo due minuti e si può riprendere; per le scuole grandi conviene la riga di comando:

```bash
php artisan registro:orario --secondi=120
```

Il metodo è lo scambio ricorsivo delle lezioni, descritto pubblicamente dagli autori di [FET](https://lalescu.ro/liviu/fet/doc/en/generation-algorithm-description.html). È una realizzazione indipendente: il codice di FET non è stato usato.

Se nella scuola convivono indirizzi con giornate diverse, per esempio un liceo da 5-6 ore e un professionale da 8, la scansione oraria deve comprendere tutte le ore. In Orario > Disponibilità > Classe si indica quante ore al massimo si fanno ogni giorno, anche per tutto l'indirizzo. Se un plesso ha campanelle diverse, i suoi orari si scrivono in Impostazioni > Scuola e plessi.

## Accesso unico per altri servizi

Da **Impostazioni > Servizi collegati** (solo il dirigente). Il registro diventa il punto di accesso, con password, codice temporaneo, SPID o CIE; serve un indirizzo pubblico `https://` in `APP_URL`.

- **Google Workspace**: nella console Google si aggiunge un profilo OIDC in Sicurezza > Autenticazione > SSO con IdP di terze parti. Ogni utenza va abbinata al proprio account Google. I super amministratori continuano a usare la password di Google.
- **WordPress e altri siti**: basta un componente OpenID Connect; la pagina mostra gli indirizzi da copiare. Il sito riceve nome, nome utente, ruolo ed email confermata, mai classe o codice fiscale.

## Google Workspace: account e gruppi

Da **Impostazioni > Google Workspace** (solo il dirigente). Serve un account di servizio di Google con delega a livello di dominio; la pagina indica i passaggi. Il registro confronta le classi con Google, mostra l'elenco delle modifiche e le applica solo dopo la conferma, oppure ogni notte (`registro:google`).

I genitori non ci sono mai. Nessun account viene eliminato o sospeso, gli amministratori non vengono spostati e i gruppi creati da altri non vengono toccati.

## Sito della scuola

Tutti i passaggi con le schermate: [Sito della scuola](sito-web.md).

Si attiva con `php artisan registro:installa --sito`, rispondendo sì durante l'installazione, oppure dal menu Sito web. Quando è attivo, chi apre l'indirizzo senza accesso vede il sito; quando è spento vede la pagina di accesso.

- **Permesso "Web"**: lo hanno di diritto dirigente e vicedirigenti, che possono darlo a più docenti e persone di segreteria. A chi non lo ha si possono affidare singole pagine.
- **Contenuti**: notizie, eventi, pagine, servizi, luoghi, persone, progetti, documenti, albo online e amministrazione trasparente, con bozze, periodo di pubblicazione, versioni precedenti e cestino.
- **Dal registro**: orario consultabile e scaricabile, circolari con "Al sito web" tra i destinatari, attività con "Mostra sul sito", numeri della scuola e quadri orari. Ognuno si può spegnere; non compaiono mai dati degli studenti.
- **Minisiti**: da Sito web > Minisiti. Gli studenti redattori preparano bozze, che un adulto o un amministratore del minisito pubblica; la pubblicazione diretta si può concedere minisito per minisito.
- **Importare il vecchio sito**: da Sito web > Importa si copiano notizie, pagine, immagini e documenti da WordPress, Drupal, Joomla e Prima Visione Web. [Come si fa](sito-web.md#importare-il-vecchio-sito).
- **Esporta e dati aperti**: da Sito web > Esporta si scarica una copia completa o un file per WordPress. Feed RSS, calendario, dati JSON e mappa sono sempre aggiornati. [Indirizzi](sito-web.md#esportare-il-sito-e-leggerlo-in-automatico).
- **Dominio proprio per un minisito**: un record CNAME verso il nome del registro (record A per un dominio senza prefisso), il nome aggiunto al server web (`ServerAlias` o `server_name`) e al certificato HTTPS, poi "Verifica ora" nella scheda Indirizzo. Con la [configurazione del dominio](dominio.md) i record DNS si creano una volta sola per tutti i minisiti. Da quel dominio il registro non è raggiungibile.
- **Da completare**: informativa privacy, note legali e dichiarazione di accessibilità sono da scrivere o rivedere prima di andare in linea.

## Presenze

Nel registro di classe la lettera di ogni studente apre una finestra con lo stato della giornata; più studenti si possono aggiornare insieme. Accanto c'è lo stato in ogni ora firmata (presente, assente, presente fuori aula): lo cambiano solo chi ha firmato quell'ora, il coordinatore, il dirigente e i vicedirigenti. Gita e "fuori aula" valgono come presenza; un'assenza in una singola ora conta fra le ore perse.

## Firma digitale

> [!CAUTION]
> **In sviluppo: potrebbe avere seri problemi di sicurezza.** Non usarla per documenti veri. Leggi prima i [rischi conosciuti](firma.md#rischi-conosciuti).

I documenti protocollati e le convenzioni della scuola-lavoro si possono firmare con la firma elettronica qualificata. È un modulo spento di partenza: si attiva in **Impostazioni > Moduli del registro**, dopo un avviso. Senza il Protocollo firma solo le convenzioni.

1. Dalla pagina del protocollo premi **Chiedi la firma digitale** e scegli chi firma. In **Protocollo > Impostazioni > Documenti del registro** la richiesta può partire da sola, per esempio per i verbali.
2. Chi firma trova tutto in **Firma digitale**. Con **Firma con la tessera** si apre un piccolo programma per Windows, che mostra i documenti scelti e li firma insieme. Con la firma remota o un altro programma si scarica il file, si firma e si preme **Carica firmato**.
3. Il registro accetta la firma solo se il documento è proprio quello, il certificato è qualificato e nell'elenco ufficiale di AgID, il codice fiscale è quello dell'account e il certificato non risulta scaduto o revocato. Se il servizio di revoca non risponde, accanto alla firma compare "Revoca non controllata".

In fondo all'ultima pagina compare "Documento informatico firmato digitalmente da NOME COGNOME ai sensi del D.Lgs 82/2005 s.m.i. e norme collegate", con il nome scritto nel certificato: è il campo firma del PDF, una riga per ogni firma fatta con la tessera dal registro. Il timbro di protocollo si mette prima della firma. L'originale resta com'era e la copia firmata si conserva accanto. Il PIN si scrive solo sul computer di chi firma: il registro non lo riceve mai. La tessera deve contenere un certificato di firma: quello della sola CNS serve per l'accesso.

In **Impostazioni > Circolari** si può scegliere che ogni circolare, chiunque la scriva, vada in coda per la firma digitale del dirigente, con numero e protocollo, e si pubblichi da sola appena è firmata. Se viene rifiutata torna una bozza e il protocollo si annulla.

Il motore è il pacchetto Laravel `firma-tessera`, indipendente dal registro e compreso in `pacchetti/firma-tessera` con il codice del programma per Windows: si ricompila con `programma/compila.ps1`, senza installare altro. Dopo aver cambiato il pacchetto: `composer reinstall comleoita/firma-tessera`.

## Votazioni e firme

- Ogni avente diritto vota una sola volta e il voto non si cambia. La votazione vale se vota più della metà degli aventi diritto.
- In alternativa al voto online il presidente registra i voti espressi in aula, come totali o, se il voto è palese, nome per nome.
- Nel voto segreto il registro conserva chi ha votato e il totale di ogni risposta, senza alcun legame fra i due.
- Le firme dei verbali sono firme elettroniche interne (presa visione, password o firma disegnata), legate all'impronta del testo. Non sono firme digitali qualificate: per quelle vedi [Firma digitale](#firma-digitale).

Il dirigente scolastico è sempre fra gli invitati. Riceve la convocazione solo se si seleziona "Invia convocazione anche al dirigente scolastico". Se apre lui la riunione ne diventa presidente, il presidente previsto fa da segretario e il segretario torna membro; i ruoli si cambiano da "Modifica i partecipanti".

## Nuovo anno scolastico e archivio

Da **Impostazioni > Nuovo anno scolastico**:

1. **Prepara**: il registro crea le classi successive e le prime vuote, riporta le cattedre dei docenti di ruolo e propone dove va ogni studente in base agli scrutini finali chiusi. L'anno in corso non cambia.
2. **Controlla**: chi ha il giudizio sospeso o non è stato scrutinato va sistemato; ogni destinazione si può cambiare a mano. L'esito dell'esame non è nel registro: chi non lo supera si sposta a mano.
3. **Archivia**: da **Archivio dei registri** si creano i PDF di registri di classe, registri dei docenti, registri di sostegno, tabelloni, verbali e pagelle. I documenti creati prima della fine delle lezioni sono provvisori e vanno rifatti.
4. **Attiva** (solo il dirigente, dal giorno dopo la fine delle lezioni). Orario e ore a disposizione si rifanno, i nuovi iscritti si importano nelle prime. Il passaggio si annulla finché nel nuovo anno non ci sono firme, presenze, note, voti o scrutini.

Per scuole grandi conviene creare l'archivio dalla riga di comando:

```bash
php artisan registro:archivia --anno=2026/2027
php artisan registro:archivia --cartella=/percorso/protetto   # copia anche i PDF, non cifrati
```

I file sono cifrati con `APP_KEY`: senza quella chiave non si possono più leggere, quindi va conservata insieme ai backup. La segreteria non vede registri dei docenti e di sostegno, ogni docente trova solo i propri, le famiglie solo le pagelle pubblicate dei propri figli.

## Protocollo

Da **Comunicazioni > Protocollo**. Vi accedono dirigenza e segreteria; la dirigenza può dare il permesso "Protocollo" ad altre persone. Gli altri vedono solo ciò che viene loro assegnato.

- **Documenti del registro**: circolari, richieste, documento del 15 maggio, pagelle finali, verbali e altri prendono il numero da soli e vanno nei fascicoli giusti. Per ogni tipo la scuola sceglie se protocollare subito, far decidere la segreteria o non protocollare. Vale per i nuovi documenti; quelli già fatti si recuperano con un comando apposito nella stessa pagina.
- **Posta in arrivo**: si caricano file o messaggi `.eml`, oppure si leggono le caselle PEO e PEC, da configurare in **Impostazioni > Posta elettronica**.
- **Regole**: numero, oggetto, mittente e file non si modificano; una registrazione sbagliata si annulla con motivo e provvedimento.
- **Conservazione**: il registro prepara i pacchetti, e può inviarli da solo, ma non è un sistema di conservazione. Serve un conservatore qualificato.
- **Da completare**: codici IPA e AOO, responsabili e manuale di gestione, che è una bozza da rivedere e adottare.

Gare, scarto, copie conformi, servizi esterni e accesso agli atti sono spiegati nella [guida del protocollo](protocollo.md).

Il registro giornaliero e la lettura della posta usano lo stesso comando pianificato descritto in "In produzione".

## Temi

È disponibile `bootstrap-italia`. Il dirigente sceglie il tema da Impostazioni > Tema grafico. Per aggiungerne uno:

1. crea `resources/themes/nome-tema/tema.json` con `nome`, `descrizione`, `css` e `js`, sul modello di `bootstrap-italia`;
2. metti i file pubblici in `public/themes/nome-tema`;
3. se serve, sostituisci singole viste in `resources/themes/nome-tema/views`, per esempio `components/layout.blade.php`.

Ciò che manca nel nuovo tema viene preso da Bootstrap Italia.

## Riferimenti normativi

- D.P.R. 122/2009: frequenza di almeno tre quarti dell'orario
- D.Lgs. 62/2017: valutazione, ammissione e credito scolastico
- L. 150/2024 e D.P.R. 134 e 135 del 2025: voto di comportamento
- O.M. 3/2025: giudizi sintetici nella primaria
- D.Lgs. 297/1994, art. 309: giudizio per la religione cattolica
- L. 92/2019: educazione civica; D.M. 328/2022: orientamento
- D.M. 255/2023: classi di concorso
- D.P.R. 87, 88 e 89 del 2010, D.Lgs. 61/2017, D.M. 259/2017 e successive modifiche: indirizzi e quadri orari
- Linee guida ministeriali sulle riunioni e le votazioni digitali degli organi collegiali

Il programma segnala e controlla, ma le decisioni restano agli organi collegiali. Prima dell'uso reale vanno verificate le norme in vigore.

## Parti non ancora provate dal vivo

> [!WARNING]
> Queste funzioni sono scritte e in buona parte coperte da test automatici, ma **non sono mai state usate con servizi, apparecchi o carichi reali**. Possono non funzionare. Provale prima con dati inventati e, se puoi, [racconta com'è andata](https://github.com/comleoita/registro_elettronico/issues/new/choose).

| Funzione | Che cosa manca |
|---|---|
| Posta: lettura e invio con PEO e PEC | Vere caselle della scuola, con connessione cifrata e PEC. IMAP, POP3, SMTP, conferme e risposte sono stati provati solo con un server di posta locale; le ricevute PEC solo con messaggi simulati |
| [Dominio della scuola](dominio.md): record su Cloudflare | Un vero dominio su Cloudflare: provato solo con risposte simulate |
| Esportazione del sito per WordPress | Il caricamento in un vero WordPress |
| Indirizzo del registro in Google Workspace | Un vero dominio Google: creazione dell'account, autorizzazione a spedire e invio sono stati provati solo con risposte simulate |
| [Inventario](inventario.md) | L'uso con i dati di una vera scuola; le stampe non seguono i modelli allegati alle linee guida del Ministero |
| [Scambio con il SIDI](sidi.md) | Il caricamento sul vero portale, che chiede un fornitore riconosciuto; gli elenchi in ingresso sono stati provati solo con file inventati |
| [Erasmus ed eTwinning](erasmus.md) | L'uso in un vero progetto; Beneficiary Module, Europass e piattaforma eTwinning si compilano a mano |
| Magazzino: etichette e lettori | La stampa su fogli di etichette veri e la lettura con pistola o telefono |
| [Protocollo](protocollo.md#servizi-esterni): invio al conservatore | Un vero conservatore, con SFTP o HTTPS |
| Protocollo: marca temporale e sigillo elettronico | Veri fornitori: provati solo con risposte simulate e certificati di prova |
| Protocollo: controllo delle firme ricevute | Molti file firmati con programmi e certificatori diversi |
| Protocollo: scarto, e accesso agli atti | L'uso in una vera scuola, con la Soprintendenza e con richieste reali |
| SMS | Un vero fornitore: provati solo con risposte simulate |
| Codici QR di verifica sui PDF | La lettura con un telefono da una copia stampata |
| SPID, CIE ed eIDAS | Il Gateway delle Identità del Ministero, con le credenziali di una scuola |
| SPID e CIE installati a scuola | Un server pubblico e l'accreditamento presso AgID e Ministero dell'Interno |
| CNS | Un vero server della scuola. Provata su un solo computer, con Apache e una Tessera Sanitaria lombarda; il rifiuto delle carte revocate è stato provato chiedendo all'ente lo stato di una carta vera, non con un accesso completo |
| [Importazione da LAMPSchool](lampschool.md) | I dati di una vera scuola: è stata provata con lo schema originale della versione 2026.2 e dati inventati |
| [Importazione da giua@school](giuaschool.md) | I dati di una vera scuola: è stata provata con la struttura della versione 1.6.3 e dati inventati |
| [Aule e spazi](aule.md): disegno | L'uso da parte di chi lavora in una scuola; il tocco con due dita su telefoni e tablet veri |
| Aule e spazi: mappa catastale | Molte zone d'Italia: il servizio dell'Agenzia delle Entrate è stato provato solo in pochi punti e può essere fermo |
| Aule e spazi: disposizione e DADA | Un vero inizio d'anno. Finora solo prove con 46 classi inventate; la capienza proposta va sempre verificata con chi si occupa della sicurezza |
| Aule e spazi: piante da stampare | Una vera stampante A3 |
| Istituti comprensivi | Un anno di lavoro in una vera scuola con più plessi |
| Google Workspace: account e gruppi | Un vero dominio Google Workspace: finora solo risposte simulate |
| Installazione guidata | Un server Linux e MySQL: provata su Windows con SQLite e MariaDB |
| Classe virtuale | Classi vere, telefoni e molte consegne insieme |
| Prove di recupero | Un'intera scuola con gli scrutini finali chiusi |
| Libri di testo | Un ciclo intero di adozioni, con consigli, collegio e consiglio di istituto. L'importazione è stata provata con i dati di una sola regione; l'invio all'AIE non c'è |
| Entrare nel registro con Google | Un vero dominio Google Workspace |
| Entrare in Google Workspace con il registro | Un vero dominio Google Workspace |
| API per un'app | Un'app su un telefono vero, l'accesso all'app con SPID, CIE, CNS o Google e l'uso con molte persone insieme |
| Importare il vecchio sito | Un sito intero da Drupal con JSON:API; i siti molto grandi. WordPress, Drupal senza API e Joomla sono stati provati con pochi contenuti |
| Entrare in WordPress e altri siti con il registro | Un vero sito con un componente OpenID Connect |
| Email e Telegram | Un server di posta e un bot Telegram reali |
| Seduta a distanza | Una vera videochiamata |
| Elezioni online | Una votazione completa con persone vere e molti votanti insieme; la stampa dei codici su una vera stampante termica; un vero lettore di codici a barre |
| Minisiti su un dominio proprio | DNS, server web e certificato HTTPS reali |
| MySQL e MariaDB | L'uso quotidiano. I test sono stati eseguiti su MariaDB 10.4, non su MySQL |
| Firma digitale qualificata | Tessere di altri fornitori e la firma remota: provata solo con una tessera InfoCamere, anche con molti documenti insieme, e con certificati di prova. Il programma per Windows non ha una firma dell'autore, quindi Windows può mostrare un avviso |
| Uso con molte persone insieme | Prove di carico; finora solo 1000 studenti inventati e pochi utenti alla volta |
| Installazione in produzione | Un server Linux con Apache o Nginx, o un hosting condiviso: lo sviluppo è avvenuto su Windows |

## Limiti attuali

- I codici QR permettono di confrontare la copia stampata con l'originale; non sono un contrassegno con firma digitale qualificata.
- Le elezioni non gestiscono schede cartacee, riserve di posti per scuole aggregate e ricorsi.
- Ogni plesso può avere i suoi orari di inizio e fine delle ore, ma il numero di ore è uguale per tutta la scuola. Nello stesso plesso due indirizzi non possono avere ore di durata diversa.
- Un docente che lavora in due plessi non può avere in entrambi la stessa ora (per esempio la prima), anche se comincia in momenti diversi.
- Protocollo: manca la segnatura XML nei messaggi PEC. Marca temporale, sigillo elettronico e invio al conservatore richiedono un fornitore esterno.
- Nessun collegamento diretto con il SIDI: i file si [scaricano e si caricano a mano](sidi.md). Nessun collegamento con PagoPA.
- SPID, CIE ed eIDAS richiedono l'adesione al Gateway del Ministero oppure l'accreditamento come fornitore di servizi.
- CNS: se l'ente della carta non risponde al controllo della revoca, l'accesso è rifiutato e bisogna usarne un altro.
- Classe virtuale: nei quiz non si può dare più tempo a un singolo studente.
- Nell'elenco delle classi di concorso mancano quelle con lingua slovena o altre lingue (da A-70 in poi) e B-29, B-30, B-31, B-33. Si aggiungono da Impostazioni.
- Quadri orari: per i nuovi istituti tecnici (classi prime dal 2026/27) alcuni indirizzi sono segnati "da verificare" perché le fonti non concordano, e il nuovo "Trasporti e logistica" manca. Negli istituti professionali le ore sono indicative, perché le decide la scuola.
- La seduta a distanza usa un collegamento esterno: se non è indicato, ne viene creato uno su Jitsi Meet.
- Il software non è certificato. L'uso con dati reali richiede le valutazioni previste dal GDPR.

## In produzione

Imposta `APP_ENV=production`, `APP_DEBUG=false`, `SESSION_SECURE_COOKIE=true`, usa HTTPS, punta il server web alla cartella `public` e programma i backup. Conserva anche una copia di `APP_KEY`: senza, le note, i documenti riservati e gli appunti non si possono decifrare e le chiavi salvate nelle impostazioni vanno reinserite.

Prima di aggiornare fai una copia del database e di `storage/app/private`. Se l'aggiornamento non riesce a cifrare qualche file, ripeti con `php artisan registro:cifra-documenti`.

Se il registro risponde anche ad altri nomi, elencali in `REGISTRO_HOST` separati da virgola: quando è presente, i nomi sconosciuti ricevono "pagina non trovata".

`APP_URL` deve essere l'indirizzo vero del registro: lo usano le email e gli accessi esterni.

Email, Telegram, avvisi dell'agenda, password dimenticata, scadenze della classe virtuale e aggiornamento di Google richiedono un comando eseguito ogni minuto. Su Linux, con `crontab -e`:

```
* * * * * cd /percorso/registro && php artisan schedule:run >> /dev/null 2>&1
```

Su Windows si usa l'Utilità di pianificazione con lo stesso comando. Per una prova in locale basta `php artisan schedule:work`.

Se il dirigente perde telefono e codici di recupero: `php artisan registro:azzera-codice nome.utente`.

### Su un hosting condiviso (Aruba e simili)

Il registro si può installare su un hosting condiviso, ma **con dei limiti**. Va bene per provarlo o per il solo sito; per una scuola intera è meglio un server virtuale (VPS) o un cloud, dove si decide tutto. Su un hosting condiviso vero non è ancora stato provato: quello che segue viene dai requisiti del programma e da una prova con le funzioni di PHP bloccate.

**Da controllare prima di comprare:**

- PHP 8.4.1 o successivo con le estensioni dei [Requisiti](#requisiti), e un database MySQL o MariaDB, da preferire a SQLite.
- **Il dominio deve poter puntare alla cartella `public`**, dal pannello o con un collegamento simbolico. Se non si può, non installarlo: caricando tutto nella cartella pubblica diventano leggibili da chiunque il file `.env`, con le chiavi e la password del database, e i documenti riservati.
- HTTPS, spazio per i documenti e copie di sicurezza da poter scaricare.
- Operazioni pianificate (cron): ogni quanto possono partire e se eseguono comandi `php`. Alcuni hosting permettono solo ogni 15 minuti o ogni ora.

Per esempio, secondo la [pagina di Aruba](https://hosting.aruba.it/en/web-hosting/linux) (dicembre 2026) gli hosting Linux hanno PHP fino a 8.5 e i cron, ma l'accesso SSH è solo nel piano Advanced. Frequenza dei cron e cartella del dominio vanno chieste all'assistenza.

**Installare senza SSH:** sul proprio computer esegui `composer install --no-dev`, carica tutto il progetto, compresa la cartella `vendor`, e apri l'indirizzo dal browser: l'installazione guidata non usa la riga di comando.

| Funzione | Su un hosting condiviso |
|---|---|
| Registro, voti, scrutini, pagelle, circolari, protocollo, sito, elezioni | Sì |
| Minisiti in `/minisiti/nome` | Sì |
| Minisiti con un dominio dedicato | Solo se il pannello collega più domini alla stessa cartella `public`, ognuno con il suo certificato HTTPS. Altrimenti no |
| Email, Telegram, password dimenticata, avvisi | Sì, con il ritardo del cron. Senza cron non partono |
| Processo sempre acceso (worker) | Non serve: la coda si svuota dal cron |
| Apertura delle votazioni, contenuti programmati e quiz a tempo | All'ora esatta solo con un cron ogni minuto |
| Lettura della posta (IMAP o POP) e invio (SMTP) | Solo se l'hosting permette i collegamenti verso l'esterno |
| Orario automatico, importazioni, stampe di massa | Possono fermarsi per i limiti di tempo e memoria. L'orario si può riprendere; alcune stampe chiedono fino a 1 GB |
| Accesso con Google, o con SPID e CIE tramite un servizio esterno | Sì |
| SPID e CIE installati a scuola | Di solito no: servono `git`, `composer`, `openssl` e un indirizzo dedicato |
| Accesso con la CNS | Di solito no: il server web va configurato per chiedere il certificato della tessera |

**I lavori automatici.** Se il cron può partire ogni minuto e la funzione PHP `proc_open` è attiva, basta `schedule:run`, come sopra. Negli altri casi non usarlo:

- se `proc_open` è bloccata, `schedule:run` scrive `DONE` ma **non esegue nulla**;
- se parte più di rado, salta i lavori fissati a un minuto preciso, come il registro giornaliero di protocollo delle 00:20.

Programma invece i singoli comandi, che funzionano anche con `proc_open` bloccata:

| Quando | Comando |
|---|---|
| Il più spesso possibile, in quest'ordine | `php artisan registro:notifiche`, `registro:corsi`, `registro:elezioni`, `queue:work --stop-when-empty --max-time=50` |
| Ogni 10 minuti o più, se si usa la posta | `php artisan registro:protocollo --posta` |
| Ogni notte | `php artisan registro:protocollo`, `registro:notifiche --pulizia`, `registro:accesso-atti` |
| Ogni notte, se si usano | `php artisan registro:scuola-lavoro`, `registro:google`, `registro:libri` |
| Solo durante un'importazione | `php artisan registro:importa-lampschool` (anche per giua@school), `registro:importa-sito` |

**Dati personali.** Il registro contiene dati di minori e anche dati sulla salute. Prima di usarlo davvero, la scuola deve valutare il fornitore con il proprio DPO: nomina a responsabile del trattamento, luogo dei dati, copie di sicurezza e [regole sul cloud per la pubblica amministrazione](https://dirittobancario.it/wp-content/uploads/2024/07/Regolamento-ACN-27-giugno-2024.pdf).

## Test

```bash
php artisan test
```

## Avvertenze

- Il programma è fornito "così com'è", senza garanzie, come previsto dagli articoli 15 e 16 della [licenza](LICENSE), nei limiti consentiti dalla legge. Chi lo installa è responsabile dell'uso che ne fa.
- È un progetto indipendente e volontario. Non è un prodotto del Ministero dell'Istruzione e del Merito né di altri enti pubblici, e non ne ha l'approvazione.
- Calcoli, modelli di documenti e riferimenti normativi possono essere errati o superati: vanno controllati prima dell'uso.
- Non è garantita assistenza, né tempi di correzione.
- I dati dimostrativi sono inventati; ogni somiglianza con persone reali è casuale.

## Contribuire

Segnalazioni e proposte sono benvenute: leggi [CONTRIBUTING.md](CONTRIBUTING.md). Per i problemi di sicurezza **non** aprire una segnalazione pubblica: segui [SECURITY.md](SECURITY.md). Le novità di ogni versione sono in [CHANGELOG.md](CHANGELOG.md).

## Ringraziamenti

Questo progetto deve molto al lavoro di altri.

**Registri elettronici open source**

- [LAMPSchool](https://github.com/scaforchio/LAMPSchool): il punto di partenza dei registri elettronici open source nella scuola italiana.
- [giua@school](https://github.com/iisgiua/giuaschool), dell'I.I.S. "Michele Giua": il confronto con le sue funzioni ci ha aiutato a capire che cosa mancava al nostro.

**Componenti e modelli**

- [TinyMCE](https://www.tiny.cloud/): l'editor di circolari, verbali, modelli e pagine del sito.
- I pulsanti di accesso [SPID](https://github.com/italia/spid-graphics) (CC0) e [CIE](https://github.com/italia/cie-graphics) pubblicati da italia su GitHub.
- [Bootstrap Italia](https://italia.github.io/bootstrap-italia/) e il [modello di sito per le scuole](https://github.com/italia/design-scuole-wordpress-theme) di Designers Italia: aspetto e struttura delle pagine.
- Loghi istituzionali per la testata dei documenti: [provenienza e condizioni](resources/stampe/loghi/FONTI.md). Restano dei rispettivi titolari e non rientrano nella licenza del programma.
- [FET](https://lalescu.ro/liviu/fet/): il metodo descritto nella sua documentazione ha ispirato la generazione dell'orario.
- [Laravel](https://laravel.com/), [Dompdf](https://github.com/dompdf/dompdf), [FPDI](https://github.com/Setasign/FPDI), [PhpSpreadsheet](https://github.com/PHPOffice/PhpSpreadsheet), [BaconQrCode](https://github.com/Bacon/BaconQrCode) e le altre librerie elencate in `composer.json`.

**Dati**

- [Archivio storico dei comuni](https://www.anagrafenazionale.interno.it/wp-content/uploads/ANPR_archivio_comuni.csv) dell'Anagrafe Nazionale della Popolazione Residente, Ministero dell'Interno, licenza [CC BY 4.0](https://creativecommons.org/licenses/by/4.0/deed.it). In `database/dati/comuni.csv` c'è una versione ridotta a codice catastale, nome, provincia e date.
- [Tabella degli Stati esteri](https://www.anagrafenazionale.interno.it/area-tecnica/tabelle-di-decodifica/) dell'Anagrafe Nazionale della Popolazione Residente, Ministero dell'Interno. In `database/dati/stati.csv` ci sono solo codice e nome. Mancano gli Stati che non esistono più, come Jugoslavia e URSS: per loro il luogo di nascita si scrive a mano.

Da LAMPSchool, giua@school e FET non è stato copiato codice. Nessuno di questi progetti è affiliato al nostro o ne risponde.

## Licenza

[GNU AGPL v3 o successiva](LICENSE): chiunque può usare, copiare e modificare il programma gratis. Chi lo distribuisce o lo offre in rete, anche a pagamento, deve dare a chi lo usa il codice sorgente completo con la stessa licenza. Chi modifica il programma indica l'indirizzo del proprio codice in `REGISTRO_SORGENTE`. I componenti inclusi conservano la propria licenza: Bootstrap Italia (`public/themes/bootstrap-italia/LICENSE`), TinyMCE (GPL 2 o successiva; chi ridistribuisce il progetto con l'editor deve rispettarla) e i caratteri Titillium Web, Lora (OFL) e Roboto Mono (Apache 2.0). L'emblema della Repubblica è riservato agli usi istituzionali previsti dalla legge.
