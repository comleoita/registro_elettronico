# Sito della scuola

Il registro può mostrare anche il sito pubblico della scuola. Menu e pagine seguono il modello nazionale per i siti delle scuole; orario, circolari e albo arrivano dal registro, senza riscriverli.

Le immagini vengono dalla scuola dimostrativa: persone, notizie e documenti sono inventati.

[Accendere il sito](#accendere-il-sito) · [Chi lo cura](#chi-lo-cura) · [Scrivere e pubblicare](#scrivere-e-pubblicare) · [Pagina iniziale e menu](#pagina-iniziale-e-menu) · [Immagini e file](#immagini-e-file) · [Che cosa arriva dal registro](#che-cosa-arriva-dal-registro) · [Albo e trasparenza](#albo-online-e-amministrazione-trasparente) · [Minisiti](#minisiti) · [Esportare e dati aperti](#esportare-il-sito-e-leggerlo-in-automatico) · [Prima di andare in linea](#prima-di-andare-in-linea) · [Limiti](#limiti)

![Pagina iniziale del sito della scuola](.github/schermate/sito.jpg)

## Accendere il sito

Il sito è facoltativo. Si attiva in uno di questi modi:

- rispondendo sì durante l'installazione;
- dal menu **Sito web**, con un dirigente o un vicedirigente;
- dalla riga di comando, all'installazione: `php artisan registro:installa --sito`.

Da acceso, chi apre l'indirizzo vede il sito ed entra nel registro da **Accedi**. Da spento vede solo la pagina di accesso.

<img src=".github/schermate/sito-telefono.jpg" alt="Pagina iniziale del sito vista dal telefono" width="300">

## Chi lo cura

Dirigente e vicedirigenti hanno di diritto il permesso **Web** e possono darlo a più docenti e persone di segreteria. A chi non lo ha si può affidare una sola pagina.

![Assegnazione del permesso Web](.github/schermate/sito-permessi.jpg)

La panoramica raccoglie le azioni più comuni e ricorda che cosa manca.

![Panoramica della gestione del sito](.github/schermate/sito-gestione.jpg)

## Scrivere e pubblicare

Si possono creare notizie, eventi, pagine, servizi, luoghi, persone, progetti, documenti e schede didattiche. Il registro li mette da solo nella sezione giusta: Scuola, Servizi, Novità o Didattica.

![Modifica di una notizia con l'editor e le scelte di pubblicazione](.github/schermate/sito-contenuto.jpg)

Per ogni contenuto si scelgono:

- **bozza o pubblicato**, e il periodo in cui è visibile;
- **chi può leggerlo**, tutti o solo alcune categorie di utenti del registro;
- **gli argomenti**, che collegano pagine diverse sullo stesso tema.

Le versioni precedenti del testo si possono recuperare e ciò che si elimina passa dal cestino.

## Moduli di contatto

Da **Sito web > Contatti** si preparano uno o più moduli con cui i visitatori scrivono alla scuola. Ogni modulo nasce **spento**. Si sceglie:

- **se compare**, anche solo in un periodo;
- **dove**: pagina iniziale, piè di pagina, una o più pagine del sito, oppure solo al proprio indirizzo;
- **come**: già aperto nella pagina o con un pulsante che lo apre;
- **che cosa chiede**: nome, email e messaggio sempre; telefono e argomento a scelta;
- **chi riceve i messaggi**: una o più persone fra dirigenza, segreteria e docenti.

I destinatari ricevono una notifica nel registro e, se la posta è configurata e hanno un indirizzo, un'email con il messaggio: rispondendo scrivono al visitatore. I messaggi li leggono solo loro e il dirigente, **non vengono protocollati** e si eliminano da soli dopo i mesi indicati. L'informativa privacy del sito deve citare questa raccolta di dati.

Contro i messaggi automatici ci sono un campo nascosto e un limite agli invii, senza servizi esterni.

## Pagina iniziale e menu

La pagina iniziale è fatta di riquadri: si trascinano per cambiare l'ordine, si nascondono o se ne aggiungono altri. Anche il menu si può riordinare.

![Riquadri della pagina iniziale da riordinare](.github/schermate/sito-riquadri.jpg)

Notizie, circolari ed eventi si aggiornano da soli.

![Notizie e circolari nella pagina iniziale](.github/schermate/sito-novita.jpg)

## Immagini e file

**Video:** l'indirizzo di un video di YouTube o Vimeo, da solo su una riga del testo, diventa il lettore. Il video si carica solo quando il visitatore preme **Guarda il video**: prima, il sito non contatta quei servizi.

Le immagini sono raccolte in riquadri e si cercano per nome o parola chiave. Se ne possono caricare più insieme, oppure trascinarle e incollarle direttamente nel testo. Gli altri file hanno una pagina separata.

![Raccolta delle immagini del sito](.github/schermate/sito-immagini.jpg)

Le immagini vengono controllate e ricreate prima di essere salvate, così un file non può nascondere altro. Quelle inserite in circolari e verbali restano riservate a chi può leggere il documento.

## Che cosa arriva dal registro

Ogni voce si può spegnere. I dati degli studenti non compaiono mai.

![Scelta dei dati del registro da mostrare sul sito](.github/schermate/sito-registro.jpg)

| Dal registro | Quando compare |
|---|---|
| [Orario delle lezioni](orario.md) | Sempre l'ultimo pubblicato, da consultare e scaricare |
| Circolari | Solo quelle con "Al sito web" tra i destinatari |
| Attività extrascolastiche | Solo quelle con "Mostra sul sito", senza gli iscritti |
| Numeri della scuola | Quanti studenti, classi e docenti ci sono |
| Libri di testo | Solo gli elenchi deliberati |
| Quadri orari | Materie e ore settimanali di ogni indirizzo |

## Albo online e amministrazione trasparente

Gli atti si pubblicano dal **protocollo**: si apre la registrazione e si sceglie dove metterla. Titolo, numero e file restano quelli protocollati.

![Albo online con categorie e numero di protocollo](.github/schermate/sito-albo.jpg)

All'albo un atto resta 15 giorni, se non si indica altro, e poi passa fra gli scaduti. In amministrazione trasparente le sezioni sono quelle del D.Lgs. 33/2013.

![Amministrazione trasparente con le sezioni di legge](.github/schermate/sito-trasparenza.jpg)

## Minisiti

Un minisito raccoglie le pagine di un'attività, per esempio Erasmus, eTwinning o la biblioteca. Ha nome, logo, copertina, colori, menu e piè di pagina propri e si apre da `/minisiti/nome`.

![Minisito di un progetto con colori e menu propri](.github/schermate/minisito.jpg)

Si può affidare a docenti, personale e studenti:

- **Redattore**: scrive pagine e notizie e carica immagini. I testi degli studenti vanno approvati, a meno che la scuola consenta la pubblicazione diretta in quel minisito.
- **Amministratore**: cura anche aspetto e menu e pubblica i contenuti. Se è uno studente, non può dare ruoli ad altri.

![Gestione di un minisito con una notizia da approvare](.github/schermate/minisito-gestione.jpg)

La barra in alto con il nome della scuola si può togliere. Per il giornalino degli studenti c'è un tema apposito, con un impaginatore per il PDF: [guida al giornalino](giornalino.md). Ogni minisito può avere cruciverba, quiz e altri [giochi](giochi.md).

### Un dominio proprio

Un minisito può avere un indirizzo suo, per esempio `erasmus.scuola.edu.it`. Con la [configurazione del dominio](dominio.md) il DNS si prepara una volta sola e ogni minisito riceve il suo indirizzo. Altrimenti, per ognuno:

1. Chi gestisce il dominio crea un record CNAME verso il nome del registro (record A per un dominio senza prefisso).
2. Chi gestisce il server aggiunge il nome al server web (`ServerAlias` o `server_name`) e al certificato HTTPS.
3. Nella scheda **Indirizzo** del minisito si preme "Verifica ora" e lo si imposta come principale.

Da quel dominio si vede solo il minisito: il registro non è raggiungibile.

## Importare il vecchio sito

Da **Sito web > Importa** si copiano i contenuti del sito che la scuola usa adesso. Sono previsti WordPress (anche con il tema per le scuole), Drupal, Joomla e Prima Visione Web. Il registro legge solo le pagine pubbliche: non servono password e il vecchio sito non cambia.

1. Scrivi l'indirizzo, conferma che il sito è della scuola e premi **Cerca i contenuti**. Il registro riconosce da solo con che cosa è fatto.
2. Scegli che cosa copiare e, se vuoi, da quale data prendere le notizie. Puoi lasciare tutto in bozza o pubblicare subito.
3. Premi **Inizia la copia**. Un sito grande può richiedere più di mezz'ora. Se chiudi la pagina il lavoro prosegue con le operazioni automatiche del registro, oppure riprende quando la riapri.
4. Alla fine, sotto **Da controllare**, trovi ciò che non è stato copiato. Poi puoi pubblicare tutte le bozze insieme.

- **Immagini e documenti** vengono scaricati nell'archivio del sito, dopo gli stessi controlli di quelli caricati a mano. File oltre i 20 MB e video caricati nel vecchio sito non si copiano: sono elencati in **Da controllare**. Quelli di YouTube e Vimeo continuano a vedersi nella pagina.
- **Collegamenti:** quelli fra le pagine copiate portano alle pagine nuove. Se il registro prende il dominio del vecchio sito, anche i vecchi indirizzi portano alla pagina giusta.
- **Annulla l'importazione** elimina ciò che è stato copiato, tranne quello che avete modificato.
- **Minisiti:** ognuno ha la sua scheda **Importa**, che copia solo lì.

Non si copiano il menu, l'albo online, l'amministrazione trasparente e, da Prima Visione Web, le circolari. Albo e trasparenza nascono dal protocollo: i vecchi atti restano da consultare sul servizio di prima, per il tempo previsto dalla legge.

Alcuni dati nel vecchio sito mancano e vanno controllati: la data delle pagine è spesso quella dell'ultima modifica, le notizie di Prima Visione Web a volte indicano solo il mese e gli eventi senza giorno restano bozze.

## Esportare il sito e leggerlo in automatico

Da **Sito web > Esporta** chi cura il sito scarica quando vuole:

- **Copia completa:** un archivio ZIP con ogni contenuto in una pagina da aprire nel browser, immagini, documenti, circolari del sito con gli allegati, minisiti, un elenco per il foglio di calcolo e gli stessi dati in JSON;
- **File per WordPress:** si carica da *Strumenti > Importa > WordPress*. Immagini e allegati li scarica WordPress, quindi il sito deve essere in linea.

Ogni **minisito** si esporta anche da solo, negli stessi due formati, dalla sua scheda **Esporta**: può farlo chi lo amministra. Per WordPress le rubriche del giornalino diventano categorie.

Di norma ci sono solo i contenuti pubblici; una casella aggiunge bozze e contenuti riservati. Albo online e Amministrazione trasparente stanno nel protocollo e non sono compresi.

Altri programmi possono seguire il sito da soli, senza registrarsi. Gli indirizzi sono raccolti nella pagina pubblica `/dati`:

| Indirizzo | Che cosa contiene |
|---|---|
| `/feed`, `/feed/notizie`, `/feed/eventi`, `/feed/circolari`, `/feed/trasparenza`, `/feed/argomenti/nome` | Novità in formato RSS |
| `/eventi.ics` | Eventi per Google Calendar, Outlook e simili |
| `/dati/scuola.json`, `/dati/contenuti.json`, `/dati/circolari.json`, `/dati/trasparenza.json` | Dati in JSON, 50 elementi per pagina |
| `/sitemap.xml`, `/robots.txt` | Mappa del sito per i motori di ricerca |

Le pagine hanno anche i dati strutturati di schema.org. Ovunque compare solo ciò che è già pubblico. Le schede delle persone non si scaricano in blocco. Amministrazione trasparente si può trovare con i motori di ricerca, come chiede l'art. 9 del D.Lgs. 33/2013; l'albo online resta fuori, come indica il Garante per la privacy.

## Accessibilità

Il sito di una scuola pubblica deve rispettare la [legge 4/2004](https://www.normattiva.it/uri-res/N2Ls?urn:nir:stato:legge:2004-01-09;4) e le [Linee guida AgID](https://www.agid.gov.it/it/linee-guida), cioè le WCAG 2.1 al livello AA. Una parte la cura il programma, il resto spetta alla scuola.

| Obbligo | Che cosa fa il registro | Che cosa fa la scuola |
|---|---|---|
| Pagine conformi alle WCAG 2.1 AA | Struttura, colori, menu, uso da tastiera, schermi piccoli | Testi, immagini, video e documenti |
| Dichiarazione di accessibilità, riesaminata ogni anno entro il 23 settembre | Collegamento nel piè di pagina e promemoria a settembre | La compila il responsabile per la transizione digitale su form.agid.gov.it |
| Obiettivi di accessibilità, ogni anno entro il 31 marzo | Collegamento nel piè di pagina e promemoria a marzo | Li compila su form.agid.gov.it |
| Un modo per segnalare i problemi | Pagina pubblica `/accessibilita`, collegata da ogni pagina e dai minisiti | Risponde entro 30 giorni |

**Sito web > Accessibilità** elenca i contenuti in linea da correggere: foto senza una vera descrizione, collegamenti come "clicca qui", titoli vuoti o che saltano un livello, tabelle senza intestazioni. Il controllo riguarda notizie, pagine e schede, non circolari e minisiti.

I collegamenti e l'email per le segnalazioni si scrivono in **Impostazioni > Dati dell'istituto**.

Le pagine sono state controllate con [axe-core](https://github.com/dequelabs/axe-core), a 1400 e a 320 pixel, e percorse con la tastiera. Un controllo automatico trova solo una parte dei problemi e non basta per dichiararsi conformi: prima di compilare la dichiarazione serve anche una verifica a mano, per esempio con un lettore di schermo.

**PDF:** quelli prodotti dal registro non hanno i segni di struttura che servono ai lettori di schermo. Circolari, orario e libri di testo si leggono anche come pagina del sito; gli atti di albo e trasparenza ci sono solo come file, e su richiesta la scuola deve darli in un formato accessibile.

## Prima di andare in linea

- Scrivere o rivedere **informativa privacy** e **note legali**.
- Compilare la **dichiarazione di accessibilità** su form.agid.gov.it e aggiungere il collegamento, come per gli obiettivi di accessibilità ([dettagli](#accessibilità)). Correggere ciò che elenca **Sito web > Accessibilità**.
- Controllare indirizzo, contatti e logo nei dati dell'istituto.
- Decidere quali dati del registro mostrare.

La panoramica elenca le cose ancora da completare.

## Limiti

- Non ci sono pagine in più lingue.
- Il dominio proprio di un minisito non è ancora stato provato con un dominio e un certificato veri.
- Seguire il modello nazionale non basta a garantire la conformità alle norme: la scuola deve verificarla.

Hai trovato un errore? [Apri una segnalazione](https://github.com/comleoita/registro_elettronico/issues). Per i problemi di sicurezza segui [SECURITY.md](SECURITY.md).
