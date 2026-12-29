# Scambio con il SIDI

Il registro legge gli elenchi scaricati dal portale del Ministero e prepara i dati da comunicare. **I file li scarica e li carica la segreteria:** il registro non si collega al SIDI e non invia niente da solo.

Tutte le immagini mostrano studenti e codici inventati.

[Prima di cominciare](#prima-di-cominciare) · [Codici degli studenti](#codici-degli-studenti) · [Codici della scuola](#codici-della-scuola) · [File da caricare](#file-da-caricare) · [Prospetti](#prospetti) · [Dati personali](#dati-personali) · [Limiti](#limiti)

> [!WARNING]
> **Nessun file preparato dal registro è mai stato caricato sul vero SIDI.** Seguono i tracciati pubblicati dal Ministero fra il 2016 e il 2017, che possono essere cambiati. Il portale, inoltre, accetta i file solo da un fornitore riconosciuto, e questo progetto non lo è. Finché non lo è, usa i [prospetti](#prospetti).

## Prima di cominciare

La pagina è in **Persone > Scambio con il SIDI**. La vedono dirigente, vicedirigenti, DSGA e segreteria. Il modulo si attiva o disattiva da **Impostazioni > Moduli del registro**.

![Pagina iniziale con i tre passi e i file preparati](.github/schermate/sidi-inizio.jpg)

| Che cosa vuoi fare | Che cosa usi | Serve un fornitore riconosciuto? |
|---|---|---|
| Portare nel registro i codici SIDI e i dati degli studenti | [Elenco del portale](#codici-degli-studenti) | No |
| Scrivere i dati sul portale senza cercarli uno per uno | [Prospetti](#prospetti) | No |
| Caricare un file unico | [File](#file-da-caricare) | Sì |

## Codici degli studenti

1. Sul portale apri **Anagrafe nazionale > Esportazione dati** e scarica l'elenco in Excel. Vanno bene anche i CSV e gli archivi ZIP delle iscrizioni online.
2. Nel registro premi **Carica un elenco**.
3. Controlla le colonne. Il Ministero non pubblica i loro nomi: il registro riconosce i più comuni e gli altri li abbini tu.
4. Guarda le differenze e scegli che cosa portare nel registro.

![Differenze fra registro e SIDI, con le scelte da fare](.github/schermate/sidi-confronto.jpg)

Gli studenti si riconoscono dal codice SIDI, poi dal codice fiscale, poi da cognome, nome e data di nascita. Se due indizi non vanno d'accordo la riga non si legge e il registro spiega perché.

- I dati già scritti nel registro cambiano solo se lo chiedi.
- La classe non cambia mai da qui.
- Uno studente nuovo si può creare se ha un codice fiscale valido, anche con i genitori.
- Le differenze si scaricano in Excel, CSV o PDF.

## Codici della scuola

Servono solo per i file. Li assegna il Ministero: copiali dal portale, il registro non li propone.

![Codici della scuola](.github/schermate/sidi-codici.jpg)

- **Dati del pacchetto:** codice del fornitore e versioni certificate.
- **Codice di prenotazione:** lo dà il portale, uno per ogni codice meccanografico.
- **Sedi, indirizzi, piani di studi, materie, Stati:** compaiono solo quelli usati quest'anno.

Se una classe ha un codice meccanografico diverso da quello dell'istituto o del plesso, si scrive in fondo alla pagina.

## File da caricare

| File | Classi | Tracciato del Ministero |
|---|---|---|
| **Frequenze** | Tutte, tranne infanzia e corsi serali | [Flusso frequenze 2.0](https://www.mim.gov.it/documents/20182/992431/SG1-PA-NTE-SIIS_FLUSSO_FREQUENZE_DETTAGLIO-2.0.pdf/4e7662df-6724-42c1-88a7-68676a1225b1?version=1.0) |
| **Scrutini finali con i voti** | Secondaria di primo grado e prime quattro di secondo grado | [Scrutini finali analitici 6.0](https://www.mim.gov.it/documents/20182/1083991/SG1-PA-NTE-SIIS_FLUSSI_SCRUTINI_FINALI_ANALITICI-6.0.pdf/1c47acc1-4e2e-4cd9-b04c-f8b38c0607e8) |
| **Esiti finali senza voti** | Istruzione e formazione professionale (Q3 e Q4) | [Esiti finali 5.0](https://www.mim.gov.it/documents/20182/992431/SG1-PA-NTE-SIIS_FLUSSI_ESITI_FINALI_DETTAGLIO_FLUSSI-5.0.pdf/b4ad8405-f724-4d7d-bf6b-08bda76353e3?version=1.0) |

Prima di preparare il file il registro controlla tutto: codici mancanti, comuni non riconosciuti, voti che non vanno d'accordo con l'esito. Chi ha un errore resta fuori e compare in un elenco.

![Controllo del file degli scrutini](.github/schermate/sidi-controllo.jpg)

**Righe in Excel** mostra che cosa finirebbe nel file e funziona anche quando mancano dei codici. Per gli scrutini il Ministero non pubblica il nome del file interno: senza, il registro non crea l'archivio.

Dopo il caricamento guarda l'esito sul portale, di solito il giorno dopo, e segnalo in **File preparati**.

## Prospetti

Sono tabelle da tenere accanto mentre scrivi sul portale, con il codice SIDI di ogni studente. Si guardano a schermo e si scaricano in Excel, CSV o PDF, per una classe o per tutta la scuola.

![Prospetto dei voti di una classe](.github/schermate/sidi-prospetto.jpg)

Ci sono: studenti e classi, genitori, docenti, assenze del mese, voti dello scrutinio finale, esiti, crediti, competenze e ore di scuola-lavoro. Voti e competenze si aprono una classe alla volta.

## Dati personali

- L'elenco caricato resta cifrato finché non finisci. Quello lasciato a metà si elimina dopo un giorno, la prima volta che qualcuno riapre la pagina di caricamento.
- Dei file preparati si conservano nome, impronta e numero di studenti, non il contenuto.
- Caricamenti e scaricamenti restano nel registro delle attività.
- I file scaricati contengono dati personali: eliminali dal computer quando hai finito.

## Limiti

- Per i dati che il Ministero raccoglie senza pubblicare un tracciato (assenze mensili, esiti della primaria, competenze, crediti, genitori, docenti) ci sono solo i prospetti.
- L'esito di chi fa l'anno all'estero e quello delle quinte si scrivono sul portale.
- Manca il consiglio orientativo delle medie.
- Nel file delle frequenze restano vuoti i campi facoltativi che il registro non raccoglie, come mensa e mezzi di trasporto.
