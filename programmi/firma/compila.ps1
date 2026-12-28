# Crea public/programmi/FirmaRegistro.exe con il compilatore già presente in Windows.
$qui = $PSScriptRoot
$dove = Join-Path $qui '..\..\public\programmi'
New-Item -ItemType Directory -Force $dove | Out-Null
& "$env:WINDIR\Microsoft.NET\Framework64\v4.0.30319\csc.exe" /nologo /utf8output /codepage:65001 /optimize /target:winexe "/win32manifest:$qui\app.manifest" /r:System.Web.Extensions.dll "/out:$dove\FirmaRegistro.exe" "$qui\Programma.cs" "$qui\Firma.cs" "$qui\Tessera.cs"
exit $LASTEXITCODE
