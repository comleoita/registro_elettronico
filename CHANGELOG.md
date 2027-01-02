# Novità

Il progetto segue il [versionamento semantico](https://semver.org/lang/it/). I cambiamenti non compatibili arrivano solo con un nuovo primo numero.

## In arrivo

- Scuola-lavoro: il legale rappresentante dell'azienda può firmare la convenzione online, da un collegamento a scadenza inviato per email o copiato. Valgono firma digitale, carta d'identità elettronica e CNS. Di partenza è spento. [Guida](scuola-lavoro.md#firma-online-dellazienda)
- Firma digitale: il modulo si attiva anche senza il Protocollo, per le convenzioni della scuola-lavoro.
- Scuola-lavoro: i file .p7m che contengono un PDF si caricano di nuovo.

## 1.1.0 - 2026-12-31

- Protocollo e gestione documentale: parte spento nelle scuole nuove. Chi lo attiva legge prima che serve una struttura esterna con i requisiti AgID per la conservazione. Dove ci sono già documenti protocollati resta acceso.
- Registro di protocollo e altre pagine lunghe: i pulsanti per cambiare pagina si vedono di nuovo bene.
- Scrutini: a scrutinio chiuso si vede quali firme mancano al verbale della riunione. Prima compariva un pulsante per protocollarlo che dava errore.
- Recuperi in corso d'anno: per le insufficienze del primo periodo il docente della materia inserisce prova e voto senza calendario; dirigenza e segreteria vedono tutte le classi, le famiglie l'esito a scrutinio pubblicato.
- Scrutini: segreteria e dirigenza pubblicano alle famiglie più classi insieme, per esempio solo le quinte.
- Registro di classe: nei giorni di sospensione e la domenica le presenze mostrano **NL** (no lezione) e non si modificano.
- Minisiti: ognuno si può esportare, in un archivio ZIP oppure per WordPress.
- Sito e minisiti: un indirizzo di YouTube o Vimeo da solo su una riga diventa il lettore del video.
- Importazione da un altro sito: i video non copiati sono elencati in **Da controllare**.
- Importazione da un altro sito: toccando una foto si apre l'immagine copiata, non più quella del vecchio sito.
- Sostituzioni: la dirigenza può mostrare quelle del giorno a tutti i docenti e agli studenti, con il PDF in A4. Di partenza non le vede nessun altro.
- Minisiti: chi amministra un minisito può copiarci i contenuti di un altro sito (WordPress, Drupal, Joomla, Prima Visione Web). Tutto resta in quel minisito; in un giornalino le categorie diventano rubriche. [Guida](giornalino.md#importare-un-giornalino-che-esiste-già)
- Classe virtuale: dirigente e vicedirigenti lavorano in tutti i corsi come i docenti, con il loro nome visibile agli studenti.
- Gestione scioperi: risposte volontarie del personale, previsione per classe, circolari già pronte, foglio delle firme in A3, presenze ricavate anche dalle firme nel registro e numeri per il SIDI. Le adesioni le vede solo il dirigente e chi sceglie lui. [Guida](scioperi.md)
- Sito: moduli di contatto, spenti finché non si accendono. Si sceglie dove metterli, che cosa chiedono e chi riceve i messaggi, nel registro e per email. Non passano dal protocollo.
- Accesso: pulsanti ufficiali "Entra con SPID" ed "Entra con CIE".
- Testata documenti: dirigente e vicedirigenti compongono con un editor grafico la testata di tutti i documenti, con testi, dati della scuola, linee, immagini e una raccolta di loghi istituzionali già pronti. Prova in PDF prima di salvare.
- API: gli scrutini pubblicati si leggono di nuovo.
- Documenti: la testata riporta insieme tipo e nome della scuola, per esempio "Istituto di Istruzione Superiore Giovanni Esempio".
- Documenti: resta la firma del dirigente in servizio quando sono stati fatti, anche se poi il dirigente cambia. Nei dati dell'istituto si può correggere un nome scritto male, indicare un nuovo dirigente e vedere quelli precedenti.
- Registro di classe: ritardo breve senza giustificazione, correzione dell'argomento senza firmare di nuovo, materiali collegati a una lezione, note sul giorno visibili solo ai colleghi, stampa del registro ad anno in corso.
- Prospetti di classe: assenze per settimana e per mese, assenze di un periodo totali e per materia, pagellina informativa dei voti.
- Famiglie: nuova sezione Scrutini con pagelle, comunicazioni dei recuperi e pagelline. Ogni genitore e lo studente confermano la lettura per sé; la scuola vede chi ha letto e sollecita chi manca. [Guida](pagelle.md#dallo-scrutinio-alla-famiglia).
- Pagelline: il Consiglio di classe consegna alle famiglie voti, presenze e note a metà periodo.
- Colloqui: il docente cambia orario, luogo e posti di un ricevimento già inserito; con zero posti lo chiude a nuove prenotazioni. Anche dalle API.
- Avvisi per SMS, con un fornitore scelto dalla scuola. Spenti finché non si configurano.
- Protocollo: chi riceve un documento per errore lo restituisce con un motivo; avviso sui documenti registrati in ritardo; gare in busta chiusa; raccomandate con ricevuta di ritorno; registro di emergenza con conteggio giornaliero e avviso dopo 24 ore. [Guida](protocollo.md).
- Protocollo: controllo delle firme digitali dei file ricevuti, apertura dei file `.p7m`, copie conformi, procedura di scarto con autorizzazione e verbale.
- Protocollo: marca temporale, sigillo elettronico e invio automatico al conservatore, con fornitori esterni. Spenti finché non si configurano.
- Accesso agli atti e accesso civico: scadenze, controinteressati, riesame, lettere in PDF e registro degli accessi pubblicabile. [Guida](protocollo.md#accesso-agli-atti).
- Manuale di gestione documentale: modello completo in 24 capitoli. Il testo già modificato da una scuola non cambia.
- Dominio della scuola: il registro riconosce chi gestisce il DNS e propone i record per sito, registro, minisiti e CNS. Se è Cloudflare li crea lui, dopo una conferma. [Guida](dominio.md).
- Minisiti: con il DNS già pronto ogni minisito riceve il suo indirizzo, per esempio `erasmus.scuola.edu.it`.

## 1.0.1 - 2026-12-30

- Accesso con la CNS: molte tessere valide venivano rifiutate con "La carta non è stata letta".
- Accesso con la CNS: le tessere revocate vengono rifiutate. Il registro lo chiede all'ente che ha rilasciato la tessera; se non risponde, l'accesso è rifiutato.

## 1.0.0 - 2026-12-30

Prima versione completa. Le [parti non ancora provate dal vivo](README.md#parti-non-ancora-provate-dal-vivo) restano elencate nel README; la firma digitale è ancora in sviluppo ed è un modulo spento.

- Sicurezza: importando i docenti da un file, un codice fiscale sbagliato poteva finire nell'utenza di un'altra persona, anche della dirigenza, e permettere l'accesso con SPID a chi non doveva. Ora quelle righe si scartano.
- Codice fiscale obbligatorio per tutti: senza un codice valido non si può usare il registro. Lo inserisce chi gestisce le anagrafiche, non l'interessato.
- Cambio del dirigente scolastico: lo registra anche la segreteria, con avviso a tutta la dirigenza e possibilità di annullare.
- Mensa: iscritti e turni, presenze a pasto prese dal registro, diete con certificato cifrato, menu con allergeni, foglio per la cucina e conteggi del mese, senza pagamenti. È un modulo spento finché la dirigenza non lo attiva. [Guida](mensa.md).
- Primaria: obiettivi di apprendimento nel documento di valutazione, se la dirigenza lo sceglie. [Guida](pagelle.md#scuola-primaria).
- Pagelle di fine ciclo: in quinta primaria l'ammissione è al successivo grado dell'istruzione obbligatoria, in terza media all'esame di Stato conclusivo del primo ciclo.
- Primaria: tempo scuola di 24, 27, 30 e 40 ore, con le due ore in più di educazione motoria in quarta e quinta dove previste. Le ore di mensa contano nell'orario e non hanno voto.
- Ritiro degli alunni (primaria e medie): i genitori indicano le persone delegate, la segreteria approva, docenti e collaboratori vedono chi può ritirare ogni alunno.
- Scuola-lavoro (ex PCTO): non compare e non si può attivare nelle scuole senza secondaria di II grado.
- Erasmus ed eTwinning: progetti, selezioni con graduatoria, mobilità, autorizzazioni, documenti, conti e scadenze, con uno o più referenti nominati dal dirigente. È un modulo che la dirigenza attiva o disattiva. [Guida](erasmus.md).
- Scambio con il SIDI: confronto con gli elenchi del Ministero, file di frequenze, scrutini ed esiti nei tracciati pubblicati, prospetti per chi scrive sul portale. È un modulo che la dirigenza attiva o disattiva. [Guida](sidi.md).
- Studenti: nuovo campo per il codice SIDI. Nell'importazione la colonna "codice SIDI" non finisce più nella matricola.
- Giochi dei minisiti: cruciverba, quiz, parola nascosta, trova le parole, sudoku, coppie, differenze, tutte con una e cruciverba dei numeri. Si giocano sul sito e si stampano nel numero del giornalino. [Guida](giochi.md).
- Giornalino della scuola: tema per i minisiti con rubriche, firme e numeri in PDF; un impaginatore compone le pagine da stampare con articoli, foto, testata, cruciverba, parole nascoste e sudoku. [Guida](giornalino.md).
- Minisiti: la barra in alto con il nome della scuola si può togliere.
- Sito web e accessibilità (WCAG 2.1, livello AA): corretti contrasto, uso da tastiera e nomi letti dagli ausili; nuova pagina pubblica per segnalare un problema; una pagina di gestione elenca i contenuti da correggere; promemoria per le due scadenze annuali. [Guida](sito-web.md#accessibilità).
- Il DSGA è un ruolo, con la sua utenza: ha i permessi della segreteria, tiene gli inventari e ha una pagina con compiti di legge, scadenze dell'anno e collegamenti. Chi aveva l'incarico cambia ruolo da solo.
- Scrutinio finale: tabellone da affiggere a scuola con nomi ed esiti, senza voti.
- Inventario della scuola secondo il D.I. 129/2018, nel modulo Magazzino: registri separati, scritture che non si cancellano, discarico, ricognizione, rinnovo e passaggio di consegne. Lo tiene il DSGA. [Guida](inventario.md).
- Gli elenchi lunghi in PDF non esauriscono più la memoria.
- Magazzino: materiale di consumo, richieste del personale, beni fino a 200 euro con affidamento ed etichette con codice QR. È un modulo che la dirigenza attiva o disattiva. [Guida](magazzino.md).
- Importazione da giua@school, dal file SQL o dal database, nella stessa pagina di quella da LAMPSchool, ora "Importa da un altro registro". [Guida](giuaschool.md).
- La firma digitale, [ancora in sviluppo](firma.md) e con possibili problemi di sicurezza, entra nella versione principale come modulo spento: chi lo attiva vede un avviso. Usa il pacchetto indipendente `firma-tessera`: firma nel PDF anche dei file di Word, Chrome ed Edge, che prima diventavano `.p7m`.
- Firma elettronica qualificata dei documenti protocollati, uno o molti insieme: con la tessera, tramite un piccolo programma per Windows, oppure caricando il file già firmato. Il registro controlla documento, certificato, certificatore e revoca.
- Circolari: a scelta della dirigenza vanno in coda per la firma digitale del dirigente e si pubblicano da sole appena firmate.
- Scuola primaria: il documento di valutazione riporta la descrizione dei giudizi sintetici (O.M. 3/2025); la non ammissione richiede unanimità e motivazione; nello scrutinio non compare più una media in numeri.
- Codice fiscale: per chi è nato all'estero compila anche lo Stato di nascita.
- Anagrafica completa in una finestra, per dirigenza e segreteria: foto, codice fiscale, residenza e contatti di studenti, genitori, docenti e personale.
- Codice fiscale obbligatorio per ogni persona, anche in installazione e importazione: è controllato, omocodia compresa, e compila da solo sesso, data e luogo di nascita. Un avviso elenca chi non lo ha ancora.
- Sicurezza: regole più severe sui dati con cui si entra e sulle impostazioni di accesso, che ora cambia solo il dirigente; controlli più rigidi sulla posta in arrivo e sui file scaricati da altri siti.
- Chi cambia classe durante l'anno porta con sé voti, assenze e note; lo scrutinio e la famiglia li vedono tutti insieme.
- Dopo la chiusura dello scrutinio lezioni, presenze e note di quel periodo non si modificano più, se non dal dirigente.
- Credito scolastico: gli anni precedenti e il totale del triennio in scrutinio, tabellone, verbale e pagella. Quelli di altre scuole si scrivono nella scheda dello studente.
- Studio all'estero: in quei giorni niente appello né assenze, e lo scrutinio finale può rinviare la valutazione al rientro.
- Nuovo ruolo per collaboratori scolastici e tecnici, che ricevono circolari e convocazioni e votano come personale ATA.
- Assemblee di classe e di istituto: le chiedono i rappresentanti degli studenti, le approva la dirigenza e vanno in agenda.
- Orario delle classi articolate: il gruppo più numeroso resta nell'aula della classe, l'altro va in un'aula libera o in quella scelta.
- Plessi nello stesso edificio: docenti, aule e sostituti in comune, e nessuna sovrapposizione se le ore hanno orari diversi.
- Sito web: menu più ampi, con la panoramica in evidenza, e blu della didattica meno acceso.
- Nuovo modulo "CAD e disposizione aule": disegno della scuola, capienza, ricerca "Dove si trova", disposizione automatica delle classi, aule per materia (DADA) nell'orario e piante da stampare. [Guida](aule.md).
- Sito web: pagina "Esporta" (copia completa in ZIP e file per WordPress), feed RSS per genere e argomento, calendario degli eventi, dati aperti in JSON, mappa completa, `robots.txt` e dati strutturati. Amministrazione trasparente ora è indicizzabile, come chiede la legge; l'albo online no.
- Indirizzo email riservato alle comunicazioni del registro, con un server SMTP o creato e usato da solo in Google Workspace.
- Modelli dei documenti: se ne possono avere più di uno per ogni documento e scegliere quale usare; dall'editor si apre il PDF con dati inventati.
- Gli avvisi si segnano come letti da soli quando si apre la pagina a cui portano o vi si completa l'attività; riunioni e supplenze passate si spengono ogni notte.
- Aggiornata `league/commonmark`, che chiude una vulnerabilità segnalata.
- Su MySQL e MariaDB corretti il registro delle attività e la numerazione con più uffici insieme.
- Istituti comprensivi e omnicomprensivi: ordini di scuola e plessi, con codice, orario e responsabile propri.
- L'installazione chiede il tipo di scuola e prepara indirizzi e materie adatti.
- Importazione da LAMPSchool, dal file SQL o dal database: persone, classi, lezioni, voti, presenze, note e scrutini.
- Corretta l'installazione su MySQL e MariaDB, che si fermava durante la creazione delle tabelle.
- Lettere con nome utente e password provvisoria per studenti e genitori di molte classi insieme, da stampare o da mandare per email, con l'account Google se ci si entra dal registro.
- Anche registro elettronico, orario e sostituzioni sono moduli da attivare o disattivare; l'installazione chiede quali usare.
- Importazione del vecchio sito della scuola da WordPress, Drupal, Joomla e Prima Visione Web, con immagini, documenti e rinvii dai vecchi indirizzi.
- Protocollo, libri di testo, scuola-lavoro, classe virtuale, sito web ed elezioni sono moduli che la dirigenza attiva o disattiva uno per uno.
- Educazione civica aperta a tutti i docenti della classe; voto di scrutinio proposto dal coordinatore e discusso dal Consiglio.
- Credito scolastico solo nello scrutinio finale: minimo o massimo della fascia, con i criteri della scuola.
- Classe virtuale: risposte ai commenti, persone nominate con @, domande dei quiz da file JSON.
- Menu in alto: gli elenchi che non entrano nello schermo si dividono su più colonne o righe.
- Scrutinio: docenti e materie del Consiglio nel tabellone, con il sostituto di chi è assente.
- Caricamento dei file con trascinamento in tutto il registro.
- API per una futura app: accesso dal browser con PKCE, dispositivi scollegabili, descrizione OpenAPI. Spente finché il dirigente non le accende.
- Formazione scuola-lavoro (ex PCTO): referenti, ore e percentuali per classe, convenzioni e patti formativi con copia firmata cifrata, percorsi in azienda, ore automatiche dalle attività extrascolastiche.
- Classe virtuale con lezioni, compiti, griglie e quiz, collegata a registro, agenda e voti.
- Scrutini aperti dalla convocazione del Consiglio, sufficienza con lieve aiuto, prove di recupero e scrutinio differito.
- Calendario automatico di scrutini e consigli, senza sovrapposizioni con l'orario.
- Entrate e uscite: preavviso, protocollo e approvazioni decisi dal dirigente; scheda dello studente nel registro di classe.
- Incarichi con nome libero e decreto di nomina.
- Posta PEO e PEC in un'unica pagina, con conferme di ricezione e di protocollo.
- Email lette, scritte e con risposta dal protocollo, con numero automatico, conversazioni ed esito della consegna.
- Messaggi di posta leggibili nel registro; quelli identici arrivano una volta sola.
- Certificati della segreteria per studenti e personale, con registro numerato, protocollo e risultati degli esami di Stato.
- Libri di testo: adozioni, spesa e tetti, verbali, delibere, copertine, importazione dai dati del Ministero, pagina sul sito.
- Elezioni solo online, solo a scuola o in entrambi i modi.
- Seggio elettorale: foglio A4 o A3 di schede monouso vuote da ritagliare e compilare a mano.
- Seggio elettorale: documento di identità prima del codice, se richiesto per quell'elezione.
- Seggio elettorale: ricerca in tutte le classi per nome o con la tessera sanitaria, codici da dire a voce, stampa su carta termica, elettori che hanno già votato in evidenza.
- Guide con schermate per orario, sito, scuola-lavoro ed elezioni.
- Corretto l'indirizzo dei caratteri del tema nelle pagine del registro.
- Elenchi di aule, materie e tipi di riunione più leggibili; orario pubblico a tutta larghezza.
- Codice fiscale sotto ai nomi nel protocollo e nei fascicoli personali.
- Immagini nelle circolari, anche incollate; eliminazione di una circolare con recupero del numero.
- Nuova pagina di accesso; SPID e CIE installabili a scuola, CNS.
- Google Workspace: scelta di chi gestisce l'accesso, account e gruppi per classe.
- Installazione guidata dal browser.

## 0.1.0-beta - 2026-12-27

Prima versione pubblica, per prove e valutazione.

- Registro di classe, voti, agenda, scrutini, pagelle, colloqui e area per le famiglie.
- Orario automatico, sostituzioni, classi articolate, attività extrascolastiche.
- Circolari, moduli, autorizzazioni, consultazioni, riunioni ed elezioni degli organi collegiali.
- Protocollo, fascicoli, albo online e amministrazione trasparente.
- Sito della scuola e minisiti tematici.
- Accesso con password, codice temporaneo, SPID, CIE e Google; accesso unico per altri servizi.

I limiti noti sono elencati nel README.
