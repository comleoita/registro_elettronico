# Modifiche

Il formato segue [Keep a Changelog](https://keepachangelog.com/it-IT/1.1.0/), le versioni seguono [Semantic Versioning](https://semver.org/lang/it/).

## [Non pubblicato]

Prima versione, nata dal [registro elettronico](https://github.com/comleoita/registro_elettronico) e resa indipendente.

### Aggiunto

- Controllo della revoca a un indirizzo diverso da quello scritto nel certificato.
- Programma per Windows generico, con nome e schema dell'indirizzo da scegliere alla compilazione, scelta fra più certificati, comando per disinstallarlo.
- Dialogo fra programma e server documentato, versione 1.
- Pacchetto Laravel: richieste di firma su qualunque modello, più persone sullo stesso documento, più documenti insieme, eventi, viste sostituibili, archivio cifrato.
- Firma PAdES anche dei PDF con indice compresso (Word, Chrome, Edge), con moduli, con pagine girate o ritagliate. Nel registro questi PDF diventavano `.p7m`.
- Certificati di prova per chi sviluppa senza tessera, accettati solo in locale.

### Corretto rispetto al registro

- Due firme fatte nello stesso secondo conservano l'ordine giusto.
- Un certificato di un'altra persona in Windows non impedisce più di cercare la tessera con PKCS#11.
- Le copie dei documenti aperti per leggerli vengono tolte alla chiusura del programma.
