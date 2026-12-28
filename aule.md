# Aule e spazi

Il modulo disegna la scuola in modo semplice, dice dove si trova ogni aula e propone in quale mettere ogni classe. Serve soprattutto a inizio anno.

Le immagini vengono da una scuola dimostrativa: piante, persone e dati sono inventati.

[In breve](#in-breve) · [1. Disegno della scuola](#1-disegno-della-scuola) · [2. Aule e capienza](#2-aule-e-capienza) · [3. Disposizione delle classi](#3-disposizione-delle-classi) · [4. Aule per materia (DADA)](#4-aule-per-materia-dada) · [5. Planimetrie da stampare](#5-planimetrie-da-stampare) · [Dove si trova](#dove-si-trova) · [Come funziona il calcolo](#come-funziona-il-calcolo) · [Limiti](#limiti)

## In breve

La dirigenza attiva il modulo da **Impostazioni > Moduli del registro**. Dirigenza e segreteria trovano tutto nel menu **Aule e spazi**.

Ogni parte si usa anche da sola: senza disegno la disposizione delle classi funziona lo stesso, ma non conosce piani e distanze. Solo le aule per materia hanno bisogno del modulo Orario.

![Panoramica di aule e spazi](.github/schermate/aule.jpg)

## 1. Disegno della scuola

Per ogni edificio si aggiungono i piani, poi si disegnano perimetro, aule, laboratori, corridoi, scale, ascensori, servizi, uffici e porte. Le misure sono in metri e i bordi si agganciano alla griglia.

![Editor del disegno di un piano](.github/schermate/aule-disegno.jpg)

- **Rettangolo**: si trascina. **Altra forma** è una linea spezzata: un clic per ogni angolo, per le aule che non sono rettangolari.
- I punti azzurri a metà di ogni lato aggiungono un angolo. Dalla scheda **Forma** un lato diventa curvo.
- **Annulla** e **Ripeti**, copia da un altro piano, misure da scrivere a mano, spostamento con le frecce della tastiera.
- Uno spazio si collega a un'aula che esiste già o ne crea una nuova.

### Lo sfondo catastale

Come sfondo si può usare la mappa catastale dell'Agenzia delle Entrate: si cerca la propria scuola sulla mappa e il registro ne conserva una copia. La mappa mostra il contorno degli edifici, non le stanze. È facoltativa e la fonte resta sempre indicata.

Per trovare la scuola ci si sposta sulla mappa o si incollano le coordinate. L'indirizzo non viene mandato a nessun servizio.

## 2. Aule e capienza

Per le aule disegnate il registro propone i posti in base ai metri quadri. La proposta tiene conto di:

- metri quadri per alunno, modificabili: 1,80 fino alla secondaria di primo grado e 1,96 nel secondo grado, come nel D.M. 18 dicembre 1975
- 26 persone al massimo in un'aula, adulti compresi, salvo dichiarazione del titolare dell'attività (D.M. 26 agosto 1992, punto 5)
- porte che si aprono verso l'uscita, se le persone sono più di 25

La capienza **la conferma la scuola**, con chi si occupa della sicurezza. La proposta non sostituisce le sue valutazioni.

![Capienza proposta e confermata](.github/schermate/aule-capienza.jpg)

## 3. Disposizione delle classi

Il registro propone un'aula per ogni classe seguendo le regole della scuola.

![Regole per la disposizione delle classi](.github/schermate/aule-regole.jpg)

| Regola | Esempio |
|---|---|
| Posti dell'aula, plesso | Sempre presenti, si possono spegnere |
| Tenere l'aula dell'anno prima | Conta poco o molto, a scelta |
| Queste classi stanno in… / non stanno in… | Le prime al piano terra |
| Luogo riservato | Il secondo piano solo al triennio |
| Vicine tra loro | Le quinte sullo stesso piano |
| Lontane da altre | Liceo lontano dal professionale |
| Vicino a… | Classi di chimica accanto al laboratorio |
| Dove si arriva senza scale | Una classe con un alunno che non può fare le scale |

Ogni regola è **obbligatoria** oppure conta da *Poco* a *Quasi sempre*. Quelle obbligatorie non si violano mai: piuttosto una classe resta senza aula e il registro spiega perché. Le classi si scelgono per anno, percorso, indirizzo o una per una; una classe articolata segue gli indirizzi di tutti i suoi gruppi.

Poi si ritocca la proposta trascinando le classi, o toccando la classe e poi l'aula. In rosso le regole obbligatorie non rispettate, in arancione le preferenze, con il motivo scritto sotto. Le classi **bloccate** non si spostano se si ricalcola.

![Proposta di disposizione da ritoccare](.github/schermate/aule-proposta.jpg)

Nulla cambia finché non si preme **Conferma la disposizione**. Da quel momento cambiano l'aula delle classi e le ore di orario che si svolgono lì; se in qualche ora l'aula è già usata da altri, il registro lo segnala. Si può tornare alle aule di prima.

## 4. Aule per materia (DADA)

Nella didattica per ambienti di apprendimento le aule sono delle materie e le classi si spostano. Si dedicano una o più aule a ogni materia, per tutta la scuola, solo per certi anni o solo per alcune classi.

![Aule dedicate alle materie, con le ore da fare e quelle disponibili](.github/schermate/aule-dada.jpg)

- La tabella **Le aule bastano?** confronta le ore da fare con quelle in cui le aule sono libere. Se non bastano lo dice prima di calcolare l'orario.
- Se le aule di una materia sono piene, la lezione può svolgersi nell'aula della classe: lo decide la scuola.
- L'aula di ogni ora la sceglie la [generazione dell'orario](orario.md#4-genera-e-pubblica) e si vede in orario, stampe e registro.
- Se la scuola è disegnata, il registro riduce la strada tra una lezione e l'altra e cerca di lasciare ogni docente nella stessa aula.

Senza aule per materia l'orario si calcola come prima.

## 5. Planimetrie da stampare

Si scaricano in A4 o A3 le piante dei piani con le classi e l'elenco delle classi con la loro aula, da appendere a inizio anno.

| Pianta di un piano | Elenco delle classi |
|---|---|
| ![Pianta di un piano con le classi](.github/schermate/pdf-pianta.jpg) | ![Elenco delle classi con le aule](.github/schermate/pdf-classi-aule.jpg) |

> [!IMPORTANT]
> Queste stampe servono a orientarsi. **Non sostituiscono le planimetrie di evacuazione**, che prepara chi si occupa della sicurezza.

## Dove si trova

Chi entra nel registro cerca un'aula e la vede sulla pianta, con piano, scala più vicina e aule accanto.

<img src=".github/schermate/aule-telefono.jpg" alt="Ricerca di un'aula dal telefono" width="300">

La pagina si può aprire anche a chi non ha un accesso, dal sito della scuola. Le aule restano nascoste finché la dirigenza non le rende visibili una per una.

| Chi guarda | Che cosa vede |
|---|---|
| Esterni | Solo le aule rese visibili, con posti ed eventi già pubblici sul sito, più corridoi, scale e servizi |
| Studenti e famiglie | Tutte le aule e gli uffici |
| Personale | Anche locali tecnici e classe di ogni aula |

![Dove si trova, sul sito della scuola](.github/schermate/aule-sito.jpg)

## Come funziona il calcolo

La disposizione parte dall'assegnazione migliore senza contare i legami tra le classi, poi prova spostamenti e scambi per le regole "vicine" e "lontane". Le distanze passano dalle scale; ogni piano in più vale 20 metri.

Per le aule per materia l'orario si calcola con il [metodo di sempre](orario.md#come-funziona-il-calcolo), con le aule dedicate come posti da occupare. Poi giorni e ore restano fermi e si scelgono le aule per camminare meno.

Su una scuola inventata di 46 classi la disposizione richiede meno di un secondo. Un orario di 1266 ore con quattro aule dedicate all'arte è uscito completo in 50 secondi, il tempo assegnato al calcolo.

## Limiti

- Le distanze sono indicative: contano il centro delle aule e le scale, non ogni corridoio.
- La disposizione mette una sola classe in ogni aula.
- La mappa catastale può essere imprecisa o non aggiornata.
- Che cosa non è ancora stato provato dal vivo: [README](README.md#parti-non-ancora-provate-dal-vivo).

Hai trovato un errore? [Apri una segnalazione](https://github.com/comleoita/registro_elettronico/issues). Per i problemi di sicurezza segui [SECURITY.md](SECURITY.md).
