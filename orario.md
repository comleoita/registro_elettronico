# Orario delle lezioni

Il registro costruisce l'orario della scuola partendo da cattedre, aule e disponibilità dei docenti. Una volta pubblicato, lo stesso orario serve al registro di classe, alle sostituzioni, al calendario di scrutini e consigli e al sito della scuola.

Le immagini vengono da una scuola dimostrativa con 46 classi e circa 1000 studenti: persone e dati sono inventati.

[In breve](#in-breve) · [1. Aule e laboratori](#1-aule-e-laboratori) · [2. Disponibilità](#2-disponibilità) · [3. Suddivisione delle ore](#3-suddivisione-delle-ore) · [4. Genera e pubblica](#4-genera-e-pubblica) · [5. Ore a disposizione](#5-ore-a-disposizione) · [6. Modifica manuale](#6-modifica-manuale) · [Consultare e stampare](#consultare-e-stampare) · [Casi particolari](#casi-particolari) · [Come funziona il calcolo](#come-funziona-il-calcolo) · [Limiti](#limiti)

## In breve

Dirigenza e segreteria trovano tutto nel menu **Orario**, in sei passaggi. Prima servono le classi, le cattedre con le ore settimanali e la scansione oraria (inizio e fine di ogni ora), che la dirigenza imposta in **Orario > Gestione orario**.

| Regola | Che cosa fa il calcolo |
|---|---|
| Docente o classe già impegnati | Mai due lezioni nella stessa ora |
| Aule, laboratori e palestre | Rispetta posti e numero di classi che possono starci insieme |
| Ore segnate "No" | Non le usa |
| Ore segnate "Evita" | Le usa solo se serve |
| Ore al giorno e consecutive | Non supera il massimo, generale o del singolo docente |
| Ore buche | Cerca di restare entro il numero indicato |
| Ore bloccate | Non le sposta |

## 1. Aule e laboratori

Per ogni locale si indicano tipo, posti, sede e quante classi può ospitare insieme, per esempio due in una palestra doppia. A laboratori e palestre si abbinano le materie che li usano, alle aule le classi che ci fanno lezione.

![Elenco dei laboratori con posti, materie e ore di utilizzo](.github/schermate/orario-aule.jpg)

## 2. Disponibilità

Per ogni docente, classe o aula si sceglie ora per ora: **Sì**, **Evita** o **No**. Per i docenti si aggiungono il giorno libero, anche tassativo, e limiti personali di ore al giorno, ore consecutive e ore buche.

![Disponibilità di un docente, con il mercoledì non disponibile](.github/schermate/orario-disponibilita.jpg)

Per le classi si può fissare quante ore al massimo si fanno ogni giorno. Il limite vale per una classe, per tutte quelle dello stesso indirizzo e anno o per tutto l'indirizzo.

![Limite di ore per ogni giorno, applicato a tutto l'indirizzo](.github/schermate/orario-limiti.jpg)

## 3. Suddivisione delle ore

Il registro propone come dividere le ore di ogni materia nella settimana. Si può cambiare:

- **Suddivisione**: `2+1+1` significa due ore di seguito e due singole in giorni diversi.
- **Ore in laboratorio o palestra**: quante delle ore settimanali si fanno lì.
- **Gruppo in parallelo**: le cattedre con lo stesso codice, anche di classi diverse, si svolgono insieme. Serve per seconde lingue o classi unite.

![Suddivisione delle ore di una classe, materia per materia](.github/schermate/orario-suddivisione.jpg)

## 4. Genera e pubblica

Si scelgono i giorni di lezione e le regole generali.

![Regole generali dell'orario](.github/schermate/orario-regole.jpg)

Prima di calcolare, il registro controlla che i conti tornino. Un **errore** blocca il calcolo, per esempio un laboratorio richiesto per più ore di quante ne abbia. Un **avviso** no, per esempio una classe con cattedre ancora scoperte.

Poi si dà un tempo massimo, da 10 secondi a 2 minuti, e si preme **Genera**. Nasce una bozza con le ore collocate, quelle mancanti e le ore buche. Se ne possono fare diverse, confrontarle e riprendere quelle incomplete.

![Elenco delle bozze con ore collocate, mancanti e buche](.github/schermate/orario-bozze.jpg)

Nella bozza si guarda l'orario di ogni classe, docente o aula. Con **Sposta** si scambiano due ore: il registro controlla che non ci siano conflitti.

![Bozza dell'orario di una classe con i comandi per spostare le ore](.github/schermate/orario-bozza.jpg)

L'orario in uso non cambia finché non si preme **Pubblica**. Da quel momento lo sostituisce ovunque.

## 5. Ore a disposizione

Sono le ore di servizio senza classe. Il registro propone quante assegnarne, in base alle ore di servizio e a quelle di lezione, e le colloca nell'orario.

![Ore a disposizione proposte e assegnate a ogni docente](.github/schermate/orario-disposizione.jpg)

Nell'orario del docente compaiono come **DISPOSIZIONE (D)**. Quando un collega è assente, il pannello delle [sostituzioni](SCHERMATE.md#sostituzioni) parte da chi è a disposizione in quell'ora. In **Impostazioni > Istituto** la dirigenza può mostrare le sostituzioni del giorno anche a tutti i docenti, agli studenti o a entrambi: le trovano in **Orario > Sostituzioni del giorno**, con il PDF in A4. Vedono solo ora, classe, aula e chi sostituisce.

![Orario di un docente con due ore a disposizione e il mercoledì libero](.github/schermate/orario-docente.jpg)

## 6. Modifica manuale

L'orario pubblicato si può ritoccare anche a mano, aggiungendo o togliendo singole ore. **Blocca** fissa un'ora: le generazioni successive non la spostano. Per cambiamenti più ampi conviene **Crea una bozza dall'orario in uso**, così si lavora senza toccare quello che tutti vedono.

## Consultare e stampare

La pagina **Orario** cerca per classe, docente o aula. Di norma si apre anche senza accesso; la dirigenza può renderla riservata.

![Orario del laboratorio di fisica](.github/schermate/orario-laboratorio.jpg)

<img src=".github/schermate/orario-telefono.jpg" alt="Orario di una classe visto dal telefono" width="300">

Si stampano una classe, un docente o un'aula, tutti insieme, oppure il quadro generale dei docenti in A3. Il personale può esportare anche in Excel e CSV.

| Orario di una classe | Quadro dei docenti (A3) |
|---|---|
| ![Stampa dell'orario di una classe](.github/schermate/pdf-orario.jpg) | ![Quadro orario di tutti i docenti](.github/schermate/pdf-orario-docenti.jpg) |

Le ore di sostegno le vede solo il personale e non compaiono mai nelle stampe delle classi.

## Casi particolari

- **Liceo e professionale insieme**: la scansione oraria deve comprendere tutte le ore, per esempio otto. Con i limiti giornalieri il liceo si ferma a cinque o sei e il professionale arriva a otto solo nei giorni stabiliti. Un docente può insegnare in entrambi, per esempio la mattina al liceo e il pomeriggio al professionale.
- **Classi articolate**: le materie comuni si fanno insieme, quelle dei singoli indirizzi si abbinano da sole nella stessa ora. Quando la classe si divide, il gruppo con più studenti resta nella sua aula e l'altro va in un'aula libera con abbastanza posti. In **Classi > Classe articolata** si può indicare quale: l'orario la usa quando è libera.
- **Religione**: attività alternativa e studio assistito si svolgono nella stessa ora.
- **Compresenze e sostegno**: la compresenza segue la cattedra del titolare. Il sostegno si colloca nelle ore in cui la classe ha lezione.
- **Più plessi**: un docente può avere cattedre in tutti. Si può chiedere un'ora libera quando si sposta.
- **Due plessi nello stesso edificio**, per esempio liceo e professionale: in **Impostazioni > Scuola e plessi** si indica che stanno insieme. I docenti passano dall'uno all'altro senza ora libera e si condividono aule, laboratori e sostituti.
- **Plessi con orari delle ore diversi**: si scrivono in **Impostazioni > Scuola e plessi**, tante ore quante ne ha la scansione della scuola. Se un docente lavora in entrambi, le sue ore non si accavallano mai, anche quando hanno numeri diversi.
- **Educazione civica**: si svolge nelle ore delle altre materie, quindi non occupa posti nell'orario.

## Come funziona il calcolo

Il metodo è lo scambio ricorsivo delle lezioni, descritto pubblicamente dagli autori di [FET](https://lalescu.ro/liviu/fet/doc/en/generation-algorithm-description.html). È una realizzazione indipendente: il codice di FET non è stato usato.

Nella scuola delle immagini, con 46 classi, 73 docenti e 62 locali, una prova di 60 secondi ha collocato tutte le 1266 ore, con 51 ore buche in tutto. Il risultato cambia da una scuola all'altra e da un tentativo all'altro.

Per le scuole grandi si può dare più tempo dalla riga di comando:

```bash
php artisan registro:orario --secondi=300
php artisan registro:orario --secondi=300 --bozza=3   # riprende la bozza numero 3
```

## Limiti

- Ogni plesso può avere i suoi orari di inizio e fine delle ore, ma il numero di ore è uguale per tutta la scuola. Nello stesso plesso due indirizzi non possono avere ore di durata diversa.
- Un docente che lavora in due plessi non può avere in entrambi la stessa ora (per esempio la prima), anche se comincia in momenti diversi.
- Se i vincoli sono troppo stretti, qualche ora può restare fuori: la bozza elenca quali.
- L'orario va sempre controllato da chi conosce la scuola prima di pubblicarlo.

Hai trovato un errore? [Apri una segnalazione](https://github.com/comleoita/registro_elettronico/issues). Per i problemi di sicurezza segui [SECURITY.md](SECURITY.md).
