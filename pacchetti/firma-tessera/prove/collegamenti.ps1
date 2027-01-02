# Prova senza finestre: il programma compilato parla con un server finto su questo computer, con un certificato di prova.
# Crea il certificato in memoria, non tocca quelli di Windows né l'elenco dei siti conosciuti.
param([string]$Programma, [int]$Porta = 8059)
$ErrorActionPreference = 'Stop'
if (-not $Programma) { $Programma = Join-Path $PSScriptRoot '..\resources\programma\FirmaTessera.exe' }
# Dai byte: il file resta libero.
$exe = [Reflection.Assembly]::Load([IO.File]::ReadAllBytes((Resolve-Path $Programma).ProviderPath))
$classe = $exe.GetType('FirmaTessera.Server')
$errori = 0

function New-Server([string]$indirizzo) { [Activator]::CreateInstance($classe, [object[]]@("firma-tessera:?u=$([Uri]::EscapeDataString($indirizzo))&c=prova")) }
function Test-Caso([string]$nome, [string]$atteso, [scriptblock]$prova) {
    try { $esito = [string](& $prova) } catch { $x = $_.Exception; while ($x.InnerException) { $x = $x.InnerException }; $esito = "errore: $($x.Message)" }
    if ($esito -notlike $atteso) { $script:errori++; Write-Output "NO  $nome | atteso $atteso | avuto $($esito.Substring(0, [Math]::Min(200, $esito.Length)))" } else { Write-Output "OK  $nome" }
}

foreach ($c in @(
    @('https://scuola.example/firme/programma', 'https://scuola.example'), @('https://scuola.example:8443/x', 'https://scuola.example:8443'),
    @('http://127.0.0.1:8000/x', 'http://127.0.0.1:8000'), @('http://localhost/x', 'http://localhost'), @('http://[::1]:8000/x', 'http://`[*1`]:8000'),
    @("https://sc$([char]0x43E)ola.example/x", 'https://xn--*'), @('https://scuola.example@altro.example/x', 'errore: Collegamento non riconosciuto*'),
    @('https://scuola.example%2Ffirme@altro.example/x', 'errore: Collegamento non riconosciuto*'), @('http://scuola.example/x', 'errore: Il sito deve usare*'),
    @('http://localhost.altro.example/x', 'errore: Il sito deve usare*'), @('file:///C:/x', 'errore:*')
)) { Test-Caso $c[0] $c[1] { $classe.GetProperty('Sito').GetValue((New-Server $c[0])) } }

# Il server finto lavora a parte, perché il programma aspetta la risposta.
$ascolto = New-Object Net.HttpListener
$ascolto.Prefixes.Add("http://localhost:$Porta/")
$ascolto.Start()
$lavoro = [PowerShell]::Create().AddScript({
    param($ascolto)
    $pdf = "%PDF-1.4`nprova`n"
    while ($ascolto.IsListening) {
        try { $c = $ascolto.GetContext() } catch { break }
        $r = $c.Response; $testo = ''
        try {
            switch -Regex ("$($c.Request.HttpMethod) $($c.Request.Url.AbsolutePath)") {
                '^GET /rinvio$' { $r.StatusCode = 302; $r.Headers['Location'] = '/firme' }
                '^GET /grande$' { $b = New-Object byte[] 1048576; for ($i = 0; $i -lt 4; $i++) { $r.OutputStream.Write($b, 0, $b.Length) } }
                '^GET /errore$' { $r.StatusCode = 500; $testo = '{"messaggio":"' + ('x' * 5000) + '"}' }
                '^GET /firme$' { $testo = '{"servizio":"Prova","fiscale":"","documenti":[{"id":"1","nome":"a.pdf"},{"id":"2","nome":"b.txt"},{"id":"3","nome":"c.pdf"}]}' }
                '^GET /firme/[13]$' { $testo = $pdf }
                '^GET /firme/2$' { $testo = 'Testo' }
                '^POST /firme/(\d)/prepara$' {
                    $r.Headers['X-Formato'] = 'pades'
                    $prima = @{ '1' = $pdf; '2' = 'Testo'; '3' = '%PDF-1.4 altro' }[$Matches[1]] + '<</ByteRange ['
                    $da = $prima.Length + 37
                    $testo = $prima + "0 $da $($da + 12) 2]".PadRight(27) + '/Contents ' + '<' + ('0' * 10) + '>' + '>>'
                }
                '^POST /firme/\d$' { $testo = '{}' }
            }
            $b = [Text.Encoding]::ASCII.GetBytes($testo); $r.OutputStream.Write($b, 0, $b.Length); $r.Close()
        } catch { $r.Abort() }
    }
}).AddArgument($ascolto)
$lavoro.BeginInvoke() | Out-Null
try {
    $base = "http://localhost:$Porta"
    $elenco = $classe.GetMethod('Elenco')
    Test-Caso 'non segue i rinvii' 'errore: Il sito ha risposto in modo inatteso*' { $elenco.Invoke((New-Server "$base/rinvio"), $null) }
    Test-Caso 'elenco troppo grande' 'errore: Il sito ha mandato troppi dati*' { $elenco.Invoke((New-Server "$base/grande"), $null) }
    Test-Caso 'messaggio di errore accorciato' ('errore: ' + 'x' * 500) { $elenco.Invoke((New-Server "$base/errore"), $null) }

    $chiave = [Security.Cryptography.RSA]::Create(2048)
    $richiesta = New-Object Security.Cryptography.X509Certificates.CertificateRequest 'CN=Prova', $chiave, ([Security.Cryptography.HashAlgorithmName]::SHA256), ([Security.Cryptography.RSASignaturePadding]::Pkcs1)
    $tipo = $exe.GetType('FirmaTessera.TesseraWindows')
    $tessera = [Activator]::CreateInstance($tipo)
    $tipo.GetField('Certificato').SetValue($tessera, $richiesta.CreateSelfSigned([DateTimeOffset]::Now.AddDays(-1), [DateTimeOffset]::Now.AddDays(1)))
    [void]$tipo.GetMethod('Apri').Invoke($tessera, @($null))
    $server = New-Server "$base/firme"
    [void]$elenco.Invoke($server, $null)
    $documenti = @($classe.GetField('Documenti').GetValue($server))
    $firma = { param($n) [void]$classe.GetMethod('Firma').Invoke($server, [object[]]@($documenti[$n], $tessera)); 'firmato' }
    Test-Caso 'pdf con il posto per la firma' 'firmato' { & $firma 0 }
    Test-Caso 'testo trasformato in pdf' 'errore: Il documento non è un PDF*' { & $firma 1 }
    Test-Caso 'documento sostituito' 'errore: Il documento è cambiato*' { & $firma 2 }
} finally { $ascolto.Stop() }
exit $errori
