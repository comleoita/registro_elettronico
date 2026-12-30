# Dominio della scuola

Da **Impostazioni > Dominio della scuola** il dirigente collega il dominio al server del registro. Il registro chiede al DNS chi gestisce il dominio:

- se è **Cloudflare**, crea lui i record, dopo una conferma;
- altrimenti mostra i record da copiare nel pannello del fornitore.

> [!WARNING]
> Con un vero dominio su Cloudflare non è mai stato provato: solo con risposte simulate. Prima di applicare, scarica una copia dei record da Cloudflare (DNS > Records > Import and Export).

![Dominio riconosciuto su Cloudflare e record consigliati](.github/schermate/dominio.jpg)

## I record consigliati

| Nome | A cosa serve |
|---|---|
| `scuola.edu.it` e `www.scuola.edu.it` | Il sito della scuola, se è quello del registro |
| `registro.scuola.edu.it` | La pagina di accesso del registro |
| `*.scuola.edu.it` | Un indirizzo per ogni minisito e per l'accesso con la CNS, senza altri record |

Sono record A verso l'indirizzo IP del server. I nomi che esistono già, come `www` o quelli della posta, hanno la precedenza sull'asterisco e non cambiano. Chi non vuole l'asterisco può creare solo `cns.scuola.edu.it`.

Sito e registro sono lo stesso programma, quindi l'indirizzo vero è uno solo: `scuola.edu.it`. Gli altri due nomi ci portano da soli, e `registro.scuola.edu.it` apre subito la pagina di accesso. Se la scuola tiene il sito altrove, togli la spunta dal sito: resta solo `registro.scuola.edu.it`.

> [!IMPORTANT]
> Se oggi su `scuola.edu.it` c'è un altro sito, i nuovi record lo sostituiscono. Prima [importa i contenuti](sito-web.md#importare-il-vecchio-sito) e controlla che il nuovo sito sia completo.

## Con Cloudflare

1. Scrivi il dominio, premi **Controlla** e verifica indirizzo del registro e IP del server.
2. Premi **Apri Cloudflare**. Si entra sul sito di Cloudflare: il registro non vede la password. I permessi sono già scelti; in "Zone Resources" indica solo il dominio della scuola.
3. Copia il token, incollalo nel registro e premi **Mostra le modifiche**.
4. Controlla l'elenco e conferma. Un record esistente si sostituisce solo se metti la spunta.
5. Elimina il token su Cloudflare: non serve più.

![Elenco delle modifiche da confermare](.github/schermate/dominio-conferma.jpg)

Il token resta cifrato nella sessione per dieci minuti al massimo e non viene conservato. Il registro legge i record del dominio, ma scrive soltanto quelli dell'elenco. Se un nome ha più record, ha un indirizzo IPv6 o riceve la posta della scuola, non lo tocca e lo segnala.

I record hanno la nuvola grigia (solo DNS). Con quella arancione il traffico passerebbe da Cloudflare: la CNS non funzionerebbe e il registro vedrebbe gli indirizzi di Cloudflare al posto di quelli degli utenti.

## I minisiti

Quando i record rispondono, ogni minisito senza dominio riceve il suo, per esempio `erasmus.scuola.edu.it`. Vale anche per quelli creati dopo. L'indirizzo principale resta `/minisiti/erasmus` finché, nella scheda **Indirizzo**, non premi "Verifica ora" e scegli il nuovo.

## Da fare una volta sul server

Il registro crea solo i record DNS. Chi gestisce il server deve:

1. nel file `.env` scrivere l'indirizzo e i nomi ammessi; senza `REGISTRO_HOST` anche un nome inventato aprirebbe il registro:

   ```ini
   APP_URL=https://scuola.edu.it
   REGISTRO_HOST=www.scuola.edu.it,registro.scuola.edu.it
   ```

2. aggiungere i nomi al server web: `ServerAlias scuola.edu.it *.scuola.edu.it` in Apache, `server_name scuola.edu.it *.scuola.edu.it;` in Nginx;
3. avere un certificato HTTPS con l'asterisco. Con Let's Encrypt e il componente di Certbot per Cloudflare si rinnova da solo:

   ```bash
   certbot certonly --dns-cloudflare --dns-cloudflare-credentials /root/.cloudflare.ini -d scuola.edu.it -d "*.scuola.edu.it"
   ```

   Serve un secondo token, limitato ai DNS di quel dominio, che resta sul server in un file leggibile solo da root;
4. per la CNS, preparare [il sito che chiede la carta](guide/spid-cie-cns.md).
