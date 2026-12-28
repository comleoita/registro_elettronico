# Programma per Windows

Firma con la tessera i documenti di un sito. È scritto in C# per .NET Framework 4, già presente in Windows 10 e 11: per compilarlo non serve installare nulla.

| File | Contenuto |
|---|---|
| `Marchio.cs` | Nome, schema dell'indirizzo, versione del dialogo |
| `Programma.cs` | Installazione, finestre, dialogo con il server |
| `Firma.cs` | Costruzione della firma (CMS) e parte del PDF da firmare |
| `Tessera.cs` | Certificati di Windows e tessere PKCS#11 |

## Compilare

```powershell
.\compila.ps1
```

Crea `resources\programma\FirmaTessera.exe` e accanto il file con la sua impronta SHA-256. Se PowerShell non permette gli script: `powershell -ExecutionPolicy Bypass -File compila.ps1`.

Con un nome e uno schema propri, per non confondersi con altri software che usano lo stesso programma:

```powershell
.\compila.ps1 -Nome 'Firma del Comune' -Schema 'firma-comune' -Uscita .\uscita\FirmaComune.exe
```

Il server deve poi creare collegamenti con lo stesso schema: nel pacchetto Laravel sono `programma.schema` e `programma.file` in `config/firma-tessera.php`.

## Installare e togliere

Aperto senza argomenti, il programma si copia in `%LOCALAPPDATA%\firma-tessera` e registra lo schema solo per l'utente che lo apre, senza permessi di amministratore.

Per toglierlo: `firma-tessera.exe --disinstalla`, poi cancella la cartella.

## Come trova la tessera

1. Certificati di firma già visibili a Windows: il PIN lo chiede la finestra del produttore.
2. Altrimenti le librerie PKCS#11 in `System32`: `bit4xpki.dll`, `inp11lib.dll`, `stPKCS11.dll`, `asepkcs.dll`, `eTPKCS11.dll`. In questo caso il PIN lo chiede il programma, lo passa solo alla tessera e non lo salva. Per altre tessere si aggiunge il nome della libreria in `Tessera.cs`.

Servono chiavi RSA. Il certificato di sola autenticazione della CNS non basta: ci vuole quello di firma.

L'eseguibile non ha la firma di un autore riconosciuto, quindi Windows avvisa quando si apre. Chi lo distribuisce può firmarlo con un proprio certificato per il codice.

Il dialogo con il server è in [docs/protocollo.md](../docs/protocollo.md).
