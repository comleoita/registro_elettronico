# Compila il programma con il compilatore già presente in Windows (.NET Framework 4).
# Esempio con un marchio proprio: .\compila.ps1 -Nome 'Firma del Comune' -Schema 'firma-comune' -Uscita .\uscita\FirmaComune.exe
param(
    [string]$Nome = 'Firma con tessera',
    [string]$Schema = 'firma-tessera',
    [string]$Uscita = (Join-Path $PSScriptRoot '..\resources\programma\FirmaTessera.exe')
)
$ErrorActionPreference = 'Stop'
if ($Schema -cnotmatch '^[a-z][a-z0-9-]{2,40}$') { throw 'Lo schema può avere solo lettere minuscole, cifre e trattini.' }
if ($Nome -match '["\\\r\n]' -or $Nome.Trim() -eq '') { throw 'Il nome non può essere vuoto né contenere virgolette o barre.' }

$Uscita = $ExecutionContext.SessionState.Path.GetUnresolvedProviderPathFromPSPath($Uscita)
New-Item -ItemType Directory -Force (Split-Path $Uscita) | Out-Null
$marchio = Join-Path ([IO.Path]::GetTempPath()) ([Guid]::NewGuid().ToString('N') + '.cs')
$testo = [IO.File]::ReadAllText("$PSScriptRoot\Marchio.cs").Replace('"Firma con tessera"', "`"$Nome`"").Replace('"firma-tessera"', "`"$Schema`"")
[IO.File]::WriteAllText($marchio, $testo, (New-Object Text.UTF8Encoding $true))
try {
    & "$env:WINDIR\Microsoft.NET\Framework64\v4.0.30319\csc.exe" /nologo /utf8output /codepage:65001 /optimize /target:winexe "/win32manifest:$PSScriptRoot\app.manifest" /r:System.Web.Extensions.dll /r:System.Security.dll "/out:$Uscita" $marchio "$PSScriptRoot\Programma.cs" "$PSScriptRoot\Firma.cs" "$PSScriptRoot\Tessera.cs"
    if ($LASTEXITCODE) { throw 'Compilazione non riuscita.' }
} finally { Remove-Item $marchio }
$impronta = (Get-FileHash $Uscita -Algorithm SHA256).Hash.ToLower()
[IO.File]::WriteAllText("$Uscita.sha256", "$impronta  $(Split-Path $Uscita -Leaf)`n")
Write-Output "$Uscita`nSHA-256 $impronta"
