# Magazzino

Questa guida riguarda due parti del modulo: il **materiale di consumo** (carta, gessi, penne) e i **beni** che durano nel tempo e valgono fino a 200 euro (microscopi, casse, piccoli apparecchi).

Tutte le immagini mostrano persone, materiale e beni inventati.

[Chi può fare cosa](#chi-può-fare-cosa) · [Materiale di consumo](#materiale-di-consumo) · [Richieste](#richieste) · [Beni e affidamenti](#beni-e-affidamenti) · [Etichette](#etichette) · [Protocollo](#protocollo) · [Da sapere](#da-sapere)

> [!IMPORTANT]
> **I beni che valgono più di 200 euro vanno iscritti nell'[inventario della scuola](inventario.md)**, che ha regole proprie. Se ne registri uno qui, il registro te lo propone.

## Chi può fare cosa

| | Dirigenza e segreteria | Addetti | Docenti e altro personale | Studenti e famiglie |
|---|---|---|---|---|
| **Chiedere materiale** | Sì | Sì | Sì | No |
| **Vedere richieste e beni** | Tutti | Tutti | Solo i propri | No |
| **Gestire materiale, richieste e beni** | Sì | Sì | No | No |
| **Scegliere gli addetti** | Solo la dirigenza | No | No | No |

Gli addetti sono docenti o personale ATA a cui la dirigenza dà l'incarico "Magazzino", dal pulsante **Addetti**. Dirigente e vicedirigenti possono attivare o disattivare il modulo da **Impostazioni > Moduli del registro**.

![Panoramica: richieste da decidere, materiale da consegnare, articoli sotto scorta e beni affidati](.github/schermate/magazzino-panoramica.jpg)

La casella in alto cerca per nome, codice a barre, etichetta o persona.

## Materiale di consumo

Ogni articolo ha categoria, unità, posto, scorta minima e, se serve, il codice a barre. Si può scegliere quali articoli il personale può chiedere.

![Elenco del materiale, con un articolo sotto scorta](.github/schermate/magazzino-materiale.jpg)

- **Carica:** quantità arrivata, fornitore, documento e prezzo.
- **Scarica:** quantità uscita e per chi o per che cosa.
- **Conteggio:** scrivi quanto hai trovato davvero e il registro corregge la giacenza.
- **Scorta minima:** quando si scende sotto, chi gestisce il magazzino riceve un avviso, una volta sola.

La giacenza non va mai sotto zero. Ogni variazione resta nel **giornale dei movimenti**, che si scarica in PDF, Excel e CSV. Un errore non si cancella: si annulla con un movimento contrario.

![Giornale dei movimenti](.github/schermate/magazzino-movimenti.jpg)

## Richieste

1. **Chi ha bisogno** sceglie quantità, classe o aula.

   ![Richiesta di materiale vista da un docente](.github/schermate/magazzino-chiedi.jpg)

2. **Chi gestisce** riceve un avviso e approva tutto, approva solo una parte oppure rifiuta scrivendo il motivo. Accanto vede quanto c'è in magazzino.

   ![Decisione su una richiesta](.github/schermate/magazzino-richiesta.jpg)

3. **Alla consegna** le quantità si scalano da sole. Se manca anche un solo articolo non si scala niente. Con "Approva e consegna ora" si fa tutto in un passaggio.

Chi ha fatto la richiesta può annullarla finché il materiale non è consegnato. Anche una consegna segnata per errore si può annullare: il materiale torna in giacenza.

## Beni e affidamenti

Ogni bene ha un numero che non cambia, come `B-00001`. Beni uguali si registrano insieme, ognuno con il suo.

![Elenco dei beni, con quelli affidati](.github/schermate/magazzino-beni.jpg)

Per affidarli spunta i beni, premi **Affida** e scegli la persona. Se è responsabile di un'aula o di un laboratorio, indica anche quello: i beni risulteranno lì.

![Affidamento, con la restituzione dei beni](.github/schermate/magazzino-affidamento.jpg)

Il registro prepara il **verbale di consegna** in due copie, da far firmare al DSGA e a chi riceve, e alla fine quello di riconsegna. Alla restituzione segni la data, lo stato e dove va il bene; si può restituire anche solo una parte. Lo storico resta nella scheda di ogni bene.

![Verbale di consegna](.github/schermate/magazzino-verbale.jpg)

Un bene rotto o perso si segna come **dismesso**: esce dall'elenco, ma scheda e numero restano.

## Etichette

Si stampano su fogli adesivi A4, da 24 o da 40 etichette. Puoi scegliere da quale posizione partire, per usare un foglio già iniziato.

![Etichette con codice QR](.github/schermate/magazzino-etichette.jpg)

> [!WARNING]
> Il codice QR contiene l'indirizzo del registro. **Prima di stampare** imposta `APP_URL` nel file `.env` con l'indirizzo definitivo, altrimenti le etichette andranno rifatte.

Il codice apre la scheda solo a chi ha fatto l'accesso e ha il permesso di vederla.

## Protocollo

Con il modulo Protocollo acceso puoi protocollare il verbale di consegna, subito o in seguito. Con il protocollo spento il magazzino funziona allo stesso modo, senza numerare nulla.

## Da sapere

- **Non ancora provato dal vivo:** la stampa su fogli di etichette veri e la lettura con pistola o telefono.
- **Che cosa non fa:** ordini ai fornitori e prestiti agli studenti.
- **Se disattivi il modulo** i dati restano, ma nessuno può chiedere materiale o registrare restituzioni finché non lo riattivi.
