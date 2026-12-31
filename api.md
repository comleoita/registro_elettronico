# API per l'app

Le API permettono a una futura app per telefono di usare il registro. L'app non esiste ancora: qui ci sono le funzioni che userà e le regole per collegarla.

Ogni persona vede e fa **solo ciò che vede e può fare nelle pagine web**: API e pagine usano gli stessi permessi e gli stessi servizi.

[Accenderle](#accenderle) · [Accesso](#accesso) · [Risposte](#risposte) · [Errori](#errori) · [Limiti](#limiti) · [File](#file) · [Notifiche](#notifiche) · [Che cosa resta sul sito](#che-cosa-resta-sul-sito) · [Sicurezza](#sicurezza) · [Elenco delle funzioni](#elenco-delle-funzioni) · [Aggiungere funzioni](#aggiungere-funzioni)

## Accenderle

Le API sono **spente** finché il dirigente non le accende da **Impostazioni > API**. Serve un indirizzo pubblico `https://` (in locale va bene anche `http://localhost`).

Nella stessa pagina:

- il dirigente aggiunge le app riconosciute e sceglie quali ruoli possono usarle;
- la dirigenza vede i dispositivi collegati e ne scollega uno o tutti;
- **Funzioni disponibili** mostra tutte le funzioni, con dati e risposte.

Ognuno vede e scollega i propri dispositivi dal **profilo**.

Per ogni app si indica l'indirizzo a cui torna dopo l'accesso:

| Tipo | Esempio | Quando |
|---|---|---|
| Schema dell'app | `it.edu.nomescuola.app:/accesso` | App installata. Lo schema è un dominio della scuola scritto al contrario |
| Indirizzo https | `https://www.nomescuola.edu.it/app` | Collegamento verificato dal telefono: è il più sicuro |
| Indirizzo locale | `http://127.0.0.1/accesso` | Prove sul computer: la porta può cambiare |

## Accesso

L'app **non chiede mai la password**. Apre la pagina di accesso del registro nel browser del telefono: così valgono password, codice temporaneo, SPID, CIE, tessera sanitaria e Google, senza rifarli nell'app.

È il codice di autorizzazione con PKCE, come indicato da [RFC 8252](https://www.rfc-editor.org/rfc/rfc8252) e [RFC 7636](https://www.rfc-editor.org/rfc/rfc7636). L'app non ha una chiave segreta, perché chiunque la installi potrebbe leggerla.

Negli esempi il registro è `https://registro.example.org` e l'app ha client ID `CLIENT_ID`.

**1. L'app prepara la verifica**, diversa a ogni accesso:

```bash
VERIFICA=$(openssl rand -base64 48 | tr '+/' '-_' | tr -d '=\r\n')
SFIDA=$(printf '%s' "$VERIFICA" | openssl dgst -sha256 -binary | openssl base64 | tr '+/' '-_' | tr -d '=\r\n')
```

**2. Apre nel browser** (non in una finestra interna all'app) questo indirizzo:

```
https://registro.example.org/sso/autorizza?response_type=code&client_id=CLIENT_ID
  &redirect_uri=it.edu.nomescuola.app:/accesso&scope=registro&state=CASUALE
  &code_challenge=SFIDA&code_challenge_method=S256
```

La persona accede e conferma. Il browser torna all'app con `code`, `state` e `iss`: l'app controlla che `state` sia quello inviato e che `iss` sia l'indirizzo del registro. Il codice vale pochi minuti e una volta sola.

**3. Scambia il codice con i token**:

```bash
curl https://registro.example.org/sso/token \
  -d grant_type=authorization_code -d client_id=CLIENT_ID -d code=CODICE \
  -d redirect_uri=it.edu.nomescuola.app:/accesso -d code_verifier="$VERIFICA" \
  --data-urlencode "nome_dispositivo=Telefono di Anna"
```

```json
{"access_token": "...", "refresh_token": "...", "token_type": "Bearer", "expires_in": 900, "scope": "registro"}
```

**4. Chiama le API** con il token di accesso, sempre nell'intestazione e mai nell'indirizzo:

```bash
curl https://registro.example.org/api/v1/io -H "Authorization: Bearer $TOKEN"
```

**5. Rinnova** quando il token scade, dopo 15 minuti:

```bash
curl https://registro.example.org/sso/token -d grant_type=refresh_token -d client_id=CLIENT_ID -d refresh_token="$RINNOVO"
```

Arriva una **nuova coppia** di token e quella vecchia non vale più. Se un token di rinnovo già usato torna una seconda volta, qualcuno potrebbe averlo copiato: il dispositivo viene scollegato. Per questo l'app deve:

- salvare subito il nuovo token di rinnovo, nell'archivio protetto del telefono (Keychain o Keystore);
- fare un solo rinnovo alla volta;
- con un errore 401 provare a rinnovare **una volta**, poi chiedere di accedere di nuovo.

**6. Esce** con:

```bash
curl https://registro.example.org/sso/revoca -d client_id=CLIENT_ID -d token="$RINNOVO"
```

Gli indirizzi di accesso si leggono anche da `/.well-known/openid-configuration`. Aggiungendo `openid` allo scope arriva anche un `id_token`.

### Quando bisogna accedere di nuovo

- dopo 60 giorni senza usare l'app, e comunque dopo 180 giorni;
- se cambia la password o l'utenza è disattivata;
- se il docente non ha più un contratto in corso;
- se la persona o la dirigenza scollega il dispositivo;
- se la scuola spegne o elimina l'app.

## Risposte

Tutto è JSON in UTF-8. I dati stanno sempre in `dati`:

```json
{"dati": {"id": 12, "nome": "Anna"}}
```

Gli elenchi lunghi sono a pagine: si chiede la successiva con `?page=2`.

```json
{"dati": [], "meta": {"pagina": 1, "per_pagina": 25, "totale": 140, "pagine": 6}}
```

Dopo una scrittura arriva un messaggio da mostrare alla persona:

```json
{"dati": {"messaggio": "Giustificazione inviata.", "id": null, "avvisi": []}}
```

`avvisi` elenca ciò che non è andato a buon fine quando l'operazione è riuscita solo in parte.

- Le date sono `2026-12-10`, i momenti `2026-12-10T08:15:00+01:00`, le ore `08:15`.
- Un campo senza valore c'è sempre e vale `null`.
- I campi di tipo html contengono testo già ripulito dal registro.
- Un'app deve ignorare i campi che non conosce: nella versione 1 se ne possono aggiungere, non togliere.

### Esempi

```bash
# Voti di un figlio (il numero arriva da GET io)
curl "$REGISTRO/api/v1/alunni/1/voti" -H "Authorization: Bearer $TOKEN"

# Giustifica un'assenza
curl -X POST "$REGISTRO/api/v1/assenze/87/giustifica" -H "Authorization: Bearer $TOKEN" \
  -H "Content-Type: application/json" -d '{"motivazione": "Motivi di famiglia"}'

# Un docente firma la seconda ora
curl -X POST "$REGISTRO/api/v1/registro/1/firma" -H "Authorization: Bearer $TOKEN" -H "Content-Type: application/json" \
  -d '{"data": "2026-12-10", "ora": 2, "ore": 1, "tipo": "ordinaria", "materia_id": 3, "argomento": "Il romanzo storico"}'

# Uno studente consegna un compito con un file
curl -X POST "$REGISTRO/api/v1/corsi/elementi/5/consegna" -H "Authorization: Bearer $TOKEN" \
  -F azione=consegna -F testo="Ecco il lavoro" -F "allegati[]=@tema.pdf"
```

## Errori

```json
{"errore": {"codice": "dati_non_validi", "messaggio": "Il campo motivazione è obbligatorio.", "campi": {"motivazione": ["Il campo motivazione è obbligatorio."]}}}
```

L'app decide che cosa fare da `codice`; `messaggio` è già scritto per la persona.

| Stato | Codice | Che cosa fare |
|---|---|---|
| 400 | `richiesta_non_valida` | La richiesta è scritta male |
| 401 | `token_mancante`, `token_scaduto`, `token_non_valido` | Rinnovare una volta, poi accedere di nuovo |
| 403 | `non_consentito` | La persona non ha il permesso |
| 403 | `accesso_da_completare` | Aprire nel browser la pagina in `indirizzo`: c'è una password da cambiare o il codice temporaneo da attivare |
| 404 | `non_trovato` | L'elemento non esiste |
| 404 | `modulo_spento` | La scuola non usa quella parte: nascondere la voce. L'elenco di quelle attive è in `GET istituto`, campo `moduli` |
| 405 | `metodo_non_ammesso` | Metodo sbagliato |
| 422 | `dati_non_validi` | Correggere i campi indicati in `campi` |
| 422 | `operazione_non_possibile` | Mostrare il messaggio: per esempio i termini sono passati |
| 429 | `troppe_richieste` | Aspettare i secondi indicati in `Retry-After` |
| 500 | `errore_interno` | Riprovare più tardi |
| 503 | `api_spente`, `manutenzione` | La scuola ha spento le API o il registro è in manutenzione |

Gli errori di `/sso/token` seguono invece OAuth: `{"error": "invalid_grant", "error_description": "..."}`.

## Limiti

- 120 richieste al minuto per dispositivo, di cui 40 di scrittura.
- 600 richieste al minuto dallo stesso indirizzo di rete per ottenere o rinnovare i token: basta anche quando tutta la scuola esce dalla stessa rete.
- Allegati: stessi tipi e dimensioni delle pagine web.

## File

Allegati e PDF hanno un indirizzo nel campo `url` delle risposte. Si scaricano con lo stesso token:

```bash
curl "$URL" -H "Authorization: Bearer $TOKEN" -o circolare.pdf
```

## Notifiche

Gli avvisi del registro si leggono da `GET avvisi` e si segnano come letti con `POST avvisi/letti`.

> [!NOTE]
> Il registro **non invia ancora notifiche push**. L'app può già registrare il codice del telefono con `PUT io/dispositivo/spinta`: viene conservato cifrato e servirà quando la scuola collegherà un servizio di invio. Fino ad allora l'app deve controllare gli avvisi quando viene aperta.

## Che cosa resta sul sito

| Che cosa | Perché |
|---|---|
| Voto nelle elezioni e voto segreto nelle riunioni | L'app riceverebbe la scelta insieme al token che dice chi vota. La segretezza dipenderebbe da chi ha scritto l'app. Le API dicono solo se c'è da votare e danno l'indirizzo della pagina |
| Firma con la password | Un'app non deve mai chiedere la password. Restano la firma disegnata e la presa visione |
| Ingresso nelle riunioni a distanza | La pagina registra la presenza mentre si partecipa |
| Svolgere i quiz | Tempo, tentativi e risposte sono seguiti dalla pagina |
| Preparare compiti, quiz, uscite e consultazioni; correggere i lavori | Lavori lunghi, da schermo grande |
| Scrutini, pagelle, verbali e documenti della classe | Vanno fatti in riunione, con tutti i controlli della pagina |
| Osservazioni, registro di sostegno, fascicoli, note riservate, codici fiscali | Dati delicati che non servono in mobilità |
| Orario automatico, organico, supplenze lunghe, protocollo, certificati, anno nuovo, impostazioni | Configurazioni e lavoro d'ufficio |
| Scelta dei libri di testo | Procedura con tetti di spesa e delibere |

## Sicurezza

- Nel database ci sono solo le impronte dei token, mai i token.
- PKCE con S256 è obbligatorio e gli indirizzi di ritorno devono essere uguali a quelli registrati.
- La pagina di conferma compare a ogni accesso: un'altra app installata non può collegarsi di nascosto.
- Un codice di accesso usato due volte, o un token di rinnovo già usato, scollega il dispositivo.
- Le API non usano cookie né sessione: il solo accesso al sito non basta per chiamarle.
- A ogni richiesta si ricontrollano utenza, contratto, password e codice temporaneo.
- Le risposte non vanno conservate da intermediari (`Cache-Control: no-store`).
- Collegamenti e scollegamenti sono scritti nel registro delle attività.

## Descrizione OpenAPI

`GET /api/openapi.json` restituisce la descrizione OpenAPI 3.1 di tutte le funzioni, con dati, risposte ed errori. Serve agli strumenti che preparano il codice dell'app. È disponibile quando le API sono accese.

## Elenco delle funzioni

Gli indirizzi sono relativi a `/api/v1/`. "Personale" comprende docenti, segreteria e dirigenza. La colonna "Chi" dice chi può chiamare la funzione: il registro controlla poi la singola classe, lo studente o il documento.

### Profilo e scuola

Chi ha fatto l'accesso, che cosa può fare, dati della scuola e dispositivo in uso.

| Metodo e indirizzo | Che cosa fa | Chi |
|---|---|---|
| `GET io` | La persona che ha fatto l'accesso | tutti |
| `GET istituto` | Anno scolastico, periodi, orari e chiusure | tutti |
| `GET io/dispositivi` | I propri dispositivi collegati | tutti |
| `DELETE io/dispositivi/{dispositivo}` | Scollega un proprio dispositivo | tutti |
| `PUT io/dispositivo/spinta` | Registra questo dispositivo per le notifiche push | tutti |
| `DELETE io/dispositivo/spinta` | Dimentica il codice per le notifiche push | tutti |

### Studenti e genitori

Ciò che lo studente e i suoi genitori vedono nel registro. L'alunno deve essere fra quelli elencati in GET io.

| Metodo e indirizzo | Che cosa fa | Chi |
|---|---|---|
| `GET alunni/{alunno}/voti` | Voti e medie per periodo e materia | studenti e genitori |
| `GET alunni/{alunno}/assenze` | Assenze, ritardi, uscite e deroghe d'orario | studenti e genitori |
| `POST assenze/{evento}/giustifica` | Giustifica un'assenza, un ritardo o un'uscita | studenti e genitori |
| `GET alunni/{alunno}/agenda` | Compiti, verifiche e comunicazioni | studenti e genitori |
| `GET alunni/{alunno}/lezioni` | Argomenti delle lezioni | studenti e genitori |
| `GET alunni/{alunno}/sostegno` | Attività con il docente di sostegno mostrate ai genitori | studenti e genitori |
| `GET alunni/{alunno}/note` | Note e osservazioni | studenti e genitori |
| `GET alunni/{alunno}/materiali` | Materiali condivisi dai docenti | studenti e genitori |
| `GET alunni/{alunno}/documenti` | Pagelle pubblicate, certificati e altri documenti | studenti e genitori |
| `GET alunni/{alunno}/scrutini` | Pagelle, comunicazioni dei recuperi e pagelline, con le proprie conferme di lettura | studenti e genitori |
| `POST alunni/{alunno}/scrutini/conferma` | Conferma la lettura di un documento dello scrutinio | studenti e genitori |
| `GET alunni/{alunno}/colloqui` | Disponibilità dei docenti e prenotazioni | studenti e genitori |
| `POST alunni/{alunno}/colloqui/{disponibilita}` | Prenota un colloquio | studenti e genitori |
| `DELETE colloqui/prenotazioni/{prenotazione}` | Annulla una prenotazione | studenti e genitori |

### Avvisi

Notifiche ricevute nel registro. Per ora l'app le legge da qui: le notifiche push non sono ancora inviate.

| Metodo e indirizzo | Che cosa fa | Chi |
|---|---|---|
| `GET avvisi` | Avvisi ricevuti, dal più recente | tutti |
| `POST avvisi/letti` | Segna come letti | tutti |

### Circolari e comunicazioni

Lettura, presa visione, adesione e, per il personale, pubblicazione.

| Metodo e indirizzo | Che cosa fa | Chi |
|---|---|---|
| `GET circolari` | Circolari ricevute | tutti |
| `GET circolari/gestite` | Bozze e circolari inviate | personale |
| `GET circolari/destinatari` | Gruppi a cui si può scrivere | personale |
| `GET circolari/{circolare}` | Apre una circolare e la segna come letta | tutti |
| `GET circolari/{circolare}/letture` | Chi l'ha letta e che cosa ha risposto | personale |
| `POST circolari/{circolare}/risposta` | Conferma la presa visione o risponde sull'adesione | tutti |
| `POST circolari` | Scrive una circolare o una comunicazione | personale |
| `POST circolari/{circolare}/pubblica` | Pubblica una bozza | personale |

### Richieste e permessi

Moduli online: permessi di entrata e uscita, ferie e permessi dei docenti, altre richieste. Chi le gestisce può accoglierle o respingerle.

| Metodo e indirizzo | Che cosa fa | Chi |
|---|---|---|
| `GET richieste` | Le proprie richieste | tutti |
| `GET richieste/moduli` | Moduli che la persona può inviare | tutti |
| `GET richieste/moduli/{modulo}` | Ciò che serve per compilare un modulo | tutti |
| `POST richieste/moduli/{modulo}` | Invia una richiesta | tutti |
| `GET richieste/da-gestire` | Richieste da decidere o già decise | personale |
| `POST richieste/insieme` | Accoglie o archivia più richieste | personale |
| `GET richieste/{richiesta}` | Una richiesta | tutti |
| `POST richieste/{richiesta}/decisione` | Accoglie o respinge | personale |
| `POST richieste/{richiesta}/annulla` | Annulla una propria richiesta | tutti |
| `POST richieste/{richiesta}/archivia` | Archivia | personale |
| `POST richieste/{richiesta}/registro/{classe}` | Segna nel registro l'entrata o l'uscita autorizzata | personale |

### Uscite e autorizzazioni

Le famiglie autorizzano uscite, visite ed eventi; docenti e dirigenza seguono le risposte e la dirigenza approva le proposte.

| Metodo e indirizzo | Che cosa fa | Chi |
|---|---|---|
| `GET autorizzazioni` | Iniziative a cui sono invitati i propri studenti | studenti e genitori |
| `GET autorizzazioni/{autorizzazione}` | Testo da autorizzare e risposte date | studenti e genitori |
| `POST autorizzazioni/{autorizzazione}/risposta` | Autorizza o nega | studenti e genitori |
| `GET uscite` | Iniziative della scuola | personale |
| `GET uscite/{autorizzazione}` | Risposte raccolte | personale |
| `POST uscite/{autorizzazione}/decisione` | Approva o respinge una proposta | personale |

### Consultazioni

Questionari della scuola. In quelle anonime il registro sa solo se la persona ha risposto.

| Metodo e indirizzo | Che cosa fa | Chi |
|---|---|---|
| `GET consultazioni` | Consultazioni rivolte alla persona | tutti |
| `GET consultazioni/gestite` | Tutte le consultazioni della scuola | segreteria e dirigenza |
| `GET consultazioni/{consultazione}` | Domande ed esiti | tutti |
| `POST consultazioni/{consultazione}/risposte` | Invia le risposte | tutti |

### Registro di classe

Firme, argomenti, appello, presenze per ora, giustificazioni e note. Le regole sono quelle della pagina: chi non insegna nella classe vede gli studenti solo dopo la firma in sostituzione.

| Metodo e indirizzo | Che cosa fa | Chi |
|---|---|---|
| `GET registro` | Classi di cui si può aprire il registro | personale |
| `GET registro/{classe}` | Registro di un giorno | personale |
| `GET registro/{classe}/studenti/{alunno}` | Dati utili in classe: nascita, telefoni e deroghe | personale |
| `POST registro/{classe}/firma` | Firma una o più ore | personale |
| `PUT registro/lezioni/{lezione}` | Corregge argomento e spunte di una lezione firmata | personale |
| `DELETE registro/lezioni/{lezione}` | Annulla una firma | personale |
| `POST registro/{classe}/presenze` | Presenza di uno o più studenti nella giornata | personale |
| `POST registro/{classe}/presenze/ora` | Stato di uno studente in una sola ora firmata | personale |
| `POST registro/eventi/{evento}/giustifica` | Giustifica per conto della scuola | personale |
| `POST registro/{classe}/note` | Scrive una nota | personale |
| `POST registro/note/{nota}/annulla` | Annulla una nota | personale |
| `GET registro/{classe}/riepilogo` | Ore di educazione civica e orientamento, materie della classe | personale |
| `GET registro/{classe}/argomenti` | Argomenti svolti | personale |

### Voti dei docenti

Voti delle proprie materie e quadro delle medie per coordinatore e dirigenza. La segreteria non vede i voti giornalieri.

| Metodo e indirizzo | Che cosa fa | Chi |
|---|---|---|
| `GET voti` | Materie e classi di cui si vedono i voti | personale |
| `GET voti/cattedre/{cattedra}` | Voti di una materia in una classe | personale |
| `POST voti/cattedre/{cattedra}` | Registra un voto o quelli di tutta la classe | personale |
| `PUT voti/{voto}` | Corregge un voto | personale |
| `DELETE voti/{voto}` | Elimina un voto | personale |
| `GET voti/classi/{classe}` | Quadro delle medie di una classe | personale |

### Agenda dei docenti

Compiti, verifiche e comunicazioni delle classi. Per studenti e genitori c'è GET alunni/{alunno}/agenda.

| Metodo e indirizzo | Che cosa fa | Chi |
|---|---|---|
| `GET agenda` | Eventi di un mese | personale |
| `GET agenda/scelte` | Classi e materie per cui si può scrivere | personale |
| `POST agenda` | Aggiunge un evento | personale |
| `PUT agenda/{evento}` | Modifica un proprio evento | personale |
| `DELETE agenda/{evento}` | Elimina un proprio evento | personale |

### Orario

Orario di classi, docenti e aule. Le ore di sostegno le vede solo il personale.

| Metodo e indirizzo | Che cosa fa | Chi |
|---|---|---|
| `GET orario` | Classi, docenti e aule di cui si può vedere l'orario | tutti |
| `GET orario/{tipo}/{id}` | Orario settimanale | tutti |

### Sostituzioni

Per i docenti le sostituzioni ricevute; per la dirigenza il pannello del giorno; per segreteria e dirigenza le assenze dei docenti.

| Metodo e indirizzo | Che cosa fa | Chi |
|---|---|---|
| `GET sostituzioni/assegnate` | Le proprie sostituzioni, da oggi in poi | docenti |
| `GET sostituzioni` | Quadro di un giorno | dirigenza |
| `POST sostituzioni/genera` | Copre le ore scoperte con chi è a disposizione | dirigenza |
| `POST sostituzioni/azzera` | Toglie gli abbinamenti automatici | dirigenza |
| `POST sostituzioni/avvisa` | Avvisa i docenti non ancora avvisati | dirigenza |
| `POST sostituzioni` | Assegna un'ora a un docente | dirigenza |
| `DELETE sostituzioni/{supplenza}` | Annulla una sostituzione | dirigenza |
| `POST sostituzioni/variazioni` | Entrata posticipata o uscita anticipata di una classe | dirigenza |
| `DELETE sostituzioni/variazioni/{variazione}` | Annulla una variazione e avvisa di nuovo | dirigenza |
| `GET assenze-docenti` | Docenti assenti in un giorno | segreteria e dirigenza |
| `POST assenze-docenti` | Registra un'assenza | segreteria e dirigenza |
| `DELETE assenze-docenti/{assenza}` | Elimina un'assenza | segreteria e dirigenza |

### Colloqui e materiali dei docenti

Ricevimenti con le prenotazioni e materiali condivisi. Le famiglie prenotano da alunni/{alunno}/colloqui.

| Metodo e indirizzo | Che cosa fa | Chi |
|---|---|---|
| `GET colloqui` | I propri ricevimenti | docenti |
| `POST colloqui` | Aggiunge una disponibilità | docenti |
| `PUT colloqui/{disponibilita}` | Modifica una disponibilità | docenti |
| `DELETE colloqui/{disponibilita}` | Elimina, sospende o riattiva | docenti |
| `PUT colloqui/prenotazioni/{prenotazione}` | Annota l'esito | docenti |
| `GET materiali` | I propri materiali | docenti |
| `POST materiali` | Condivide un materiale | docenti |
| `DELETE materiali/{materiale}` | Elimina un materiale | docenti |

### Anagrafica

Consultazione di studenti, docenti e classi. Codici fiscali, note riservate e fascicoli si vedono solo dal sito.

| Metodo e indirizzo | Che cosa fa | Chi |
|---|---|---|
| `GET studenti` | Elenco degli studenti | segreteria e dirigenza |
| `GET studenti/{alunno}` | Scheda di uno studente | personale |
| `GET docenti` | Elenco dei docenti | segreteria e dirigenza |
| `GET docenti/{docente}` | Scheda di un docente | segreteria e dirigenza |
| `GET classi` | Classi: tutte per segreteria e dirigenza, le proprie per i docenti | personale |
| `GET classi/{classe}` | Studenti con frequenza e consiglio di classe | personale |

### Libri di testo

Elenchi deliberati delle classi dei propri studenti, anche per l'anno prossimo se già pubblicati.

| Metodo e indirizzo | Che cosa fa | Chi |
|---|---|---|
| `GET libri` | Libri dei propri studenti | studenti e genitori |

### Classe virtuale

Corsi, annunci, lezioni, compiti e consegne. La segreteria non vi accede. Compiti e quiz si preparano, si svolgono (i quiz) e si correggono dal sito.

| Metodo e indirizzo | Che cosa fa | Chi |
|---|---|---|
| `GET corsi` | I propri corsi | tutti |
| `GET corsi/da-fare` | Compiti e quiz da fare | studenti e genitori |
| `GET corsi/da-correggere` | Lavori che aspettano il docente | docenti e dirigenza |
| `GET corsi/{corso}` | Un corso | tutti |
| `GET corsi/{corso}/annunci` | Bacheca | tutti |
| `POST corsi/{corso}/annunci` | Pubblica un annuncio | personale |
| `POST corsi/annunci/{annuncio}/commenti` | Commenta un annuncio o risponde a un commento | tutti |
| `GET corsi/{corso}/persone` | Nomi da usare dopo la chiocciola nei commenti | tutti |
| `GET corsi/{corso}/lezioni` | Materiali, compiti e quiz per argomento | tutti |
| `GET corsi/{corso}/compiti` | Compiti e quiz | tutti |
| `GET corsi/{corso}/valutazioni` | Valutazioni dei propri studenti | studenti e genitori |
| `GET corsi/elementi/{elemento}` | Un materiale, compito o quiz | tutti |
| `POST corsi/elementi/{elemento}/consegna` | Salva la bozza o consegna | studenti e genitori |
| `POST corsi/elementi/{elemento}/ritira` | Ritira la consegna | studenti e genitori |
| `POST corsi/elementi/{elemento}/messaggi/{alunno}` | Messaggio privato fra studente e docente | tutti |

### Attività extrascolastiche

Per le famiglie attività, presenze e attestati; per i docenti referenti l'appello degli incontri.

| Metodo e indirizzo | Che cosa fa | Chi |
|---|---|---|
| `GET attivita/studenti` | Attività e attestati dei propri studenti | studenti e genitori |
| `GET attivita` | Attività che si seguono; tutte per segreteria e dirigenza | personale |
| `GET attivita/{attivita}` | Incontri e frequenza | personale |
| `GET attivita/incontri/{incontro}` | Appello di un incontro | personale |
| `PUT attivita/incontri/{incontro}` | Salva l'appello | personale |

### Formazione scuola-lavoro

Ore di formazione scuola-lavoro (ex PCTO), percorsi in azienda e presenze. Convenzioni, documenti firmati e valutazioni restano sul sito.

| Metodo e indirizzo | Che cosa fa | Chi |
|---|---|---|
| `GET scuola-lavoro/studenti/{alunno}` | Ore, attività e percorsi di uno studente | tutti |
| `GET scuola-lavoro/classi` | Classi seguite come coordinatore o referente | personale |
| `GET scuola-lavoro/classi/{classe}` | Ore e percentuale di ogni studente della classe | personale |
| `POST scuola-lavoro/classi/{classe}/ore` | Registra le stesse ore per più studenti | personale |
| `POST scuola-lavoro/percorsi/{percorso}/giornate` | Aggiunge una presenza a un percorso | tutti |
| `POST scuola-lavoro/percorsi/{percorso}/convalida` | Convalida le presenze | personale |

### Riunioni

Convocazioni, ordine del giorno, verbali da firmare e voti palesi. Il voto segreto e la firma con la password si fanno solo dal sito.

| Metodo e indirizzo | Che cosa fa | Chi |
|---|---|---|
| `GET riunioni` | Riunioni | tutti |
| `GET riunioni/firma` | Documenti che aspettano la propria firma | tutti |
| `POST riunioni/firma` | Firma i documenti scelti | tutti |
| `GET riunioni/{riunione}` | Una riunione | tutti |
| `POST riunioni/votazioni/{votazione}/voto` | Voto palese | tutti |

### Elezioni

Solo lo stato delle elezioni e le nomine. Non si vota da qui: un'app riceverebbe la scelta insieme al token che dice chi è l'elettore, e la segretezza dipenderebbe da chi l'ha scritta. Il voto avviene nella pagina del registro, aperta nel browser.

| Metodo e indirizzo | Che cosa fa | Chi |
|---|---|---|
| `GET elezioni/mie` | Voti da esprimere e nomine ricevute | tutti |
| `GET elezioni` | Elezioni che riguardano la persona | tutti |

### File

File e PDF. Gli indirizzi si trovano nel campo url delle altre risposte e chiedono lo stesso token.

| Metodo e indirizzo | Che cosa fa | Chi |
|---|---|---|
| `GET allegati/{allegato}` | Allegato | tutti |
| `GET circolari/{circolare}/pdf` | Circolare in PDF | tutti |
| `GET pagelle/{scrutinio}/{alunno}/pdf` | Pagella pubblicata | tutti |
| `GET recuperi/{scrutinio}/{alunno}/pdf` | Comunicazione dei recuperi | tutti |
| `GET pagelline/{pagellina}/{alunno}/pdf` | Pagellina pubblicata | tutti |
| `GET pagelle/anni-passati/{registro}/pdf` | Pagella di un anno passato | tutti |
| `GET competenze/{scrutinio}/{alunno}/pdf` | Certificazione delle competenze | tutti |
| `GET certificati/{certificato}/pdf` | Certificato | tutti |
| `GET documenti-classe/{documento}/pdf` | Programma o documento della classe | tutti |
| `GET richieste/{richiesta}/pdf` | Richiesta in PDF | tutti |
| `GET autorizzazioni/{autorizzazione}/{alunno}/pdf` | Autorizzazione di uno studente | tutti |
| `GET libri/{elenco}/pdf` | Elenco dei libri di testo | tutti |
| `GET attestati/{attestato}/pdf` | Attestato di un'attività | tutti |
| `GET riunioni/{riunione}/pdf/{documento}` | Documento di una riunione | tutti |
| `GET delibere/{delibera}/pdf` | Delibera | tutti |
| `GET corsi/elementi/{elemento}/materiale/{allegato}` | File del materiale collegato a una lezione | tutti |
| `GET elezioni/nomine/{nomina}/decreto` | Decreto di nomina | tutti |

## Aggiungere funzioni

1. Metti la regola in un servizio di `app/Services/Azioni`, usato anche dalla pagina web.
2. Aggiungi un file in `routes/api`, come `routes/api/formazione.php`, con nome, schemi e rotte. Per ogni rotta indica chi può usarla, i dati in arrivo e la risposta: rotte e descrizione OpenAPI nascono da qui.
3. Scrivi il controller in `app/Http/Controllers/Api/V1`, estendendo `ApiController`, e una classe in `app/Http/Api/Risorse` che elenca i campi uno per uno.
4. Scrivi le prove estendendo `Tests\ApiTestCase`: `$this->api('genitore1', 'GET', '...')` fa l'accesso vero e confronta la risposta con la descrizione.
5. Aggiungi le righe a questo elenco.

I test controllano da soli che ogni rotta sia descritta, che compaia in questa guida, che senza token risponda 401 e che non restituisca campi non dichiarati.
