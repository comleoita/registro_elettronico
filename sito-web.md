# Sito della scuola

Il registro può mostrare anche il sito pubblico della scuola. Menu e pagine seguono il modello nazionale per i siti delle scuole; orario, circolari e albo arrivano dal registro, senza riscriverli.

Le immagini vengono dalla scuola dimostrativa: persone, notizie e documenti sono inventati.

[Accendere il sito](#accendere-il-sito) · [Chi lo cura](#chi-lo-cura) · [Scrivere e pubblicare](#scrivere-e-pubblicare) · [Pagina iniziale e menu](#pagina-iniziale-e-menu) · [Immagini e file](#immagini-e-file) · [Che cosa arriva dal registro](#che-cosa-arriva-dal-registro) · [Albo e trasparenza](#albo-online-e-amministrazione-trasparente) · [Minisiti](#minisiti) · [Prima di andare in linea](#prima-di-andare-in-linea) · [Limiti](#limiti)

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

## Pagina iniziale e menu

La pagina iniziale è fatta di riquadri: si trascinano per cambiare l'ordine, si nascondono o se ne aggiungono altri. Anche il menu si può riordinare.

![Riquadri della pagina iniziale da riordinare](.github/schermate/sito-riquadri.jpg)

Notizie, circolari ed eventi si aggiornano da soli.

![Notizie e circolari nella pagina iniziale](.github/schermate/sito-novita.jpg)

## Immagini e file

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

### Un dominio proprio

Un minisito può avere un indirizzo suo, per esempio `erasmus.scuola.edu.it`:

1. Chi gestisce il dominio crea un record CNAME verso il nome del registro (record A per un dominio senza prefisso).
2. Chi gestisce il server aggiunge il nome al server web (`ServerAlias` o `server_name`) e al certificato HTTPS.
3. Nella scheda **Indirizzo** del minisito si preme "Verifica ora" e lo si imposta come principale.

Da quel dominio si vede solo il minisito: il registro non è raggiungibile.

## Prima di andare in linea

- Scrivere o rivedere **informativa privacy** e **note legali**.
- Compilare la **dichiarazione di accessibilità** su form.agid.gov.it e aggiungere il collegamento, come per gli obiettivi di accessibilità.
- Controllare indirizzo, contatti e logo nei dati dell'istituto.
- Decidere quali dati del registro mostrare.

La panoramica elenca le cose ancora da completare.

## Limiti

- Non ci sono un modulo di contatto né pagine in più lingue.
- Il dominio proprio di un minisito non è ancora stato provato con un dominio e un certificato veri.
- Seguire il modello nazionale non basta a garantire la conformità alle norme: la scuola deve verificarla.

Hai trovato un errore? [Apri una segnalazione](https://github.com/comleoita/registro_elettronico/issues). Per i problemi di sicurezza segui [SECURITY.md](SECURITY.md).
