# Prova automatica del programma con un certificato di prova: preme i pulsanti al posto della persona.
# Da usare solo con i certificati di "php artisan firma-tessera:certificato-di-prova": con una tessera vera il PIN lo scrive la persona.
param(
    [Parameter(Mandatory)][string]$Collegamento,
    [Parameter(Mandatory)][string]$Pfx,
    [string]$Programma,
    [string]$Immagine,
    [int]$Secondi = 60
)
$ErrorActionPreference = 'Stop'
if (-not $Programma) { $Programma = Join-Path $PSScriptRoot '..\resources\programma\FirmaTessera.exe' }
Add-Type -AssemblyName UIAutomationClient, UIAutomationTypes, System.Drawing
Add-Type -Namespace Prova -Name Finestra -MemberDefinition '[DllImport("user32.dll")] public static extern bool PrintWindow(IntPtr h, IntPtr dc, uint f); [DllImport("user32.dll")] public static extern bool PostMessage(IntPtr h, uint m, IntPtr a, IntPtr b);'
$A = [Windows.Automation.AutomationElement]
$fine = (Get-Date).AddSeconds($Secondi)

function Find-Elemento($padre, $dove, [scriptblock]$quale) {
    while ((Get-Date) -lt $fine) {
        foreach ($e in $padre.FindAll($dove, [Windows.Automation.Condition]::TrueCondition)) { try { if (& $quale $e.Current) { return $e } } catch { } }
        Start-Sleep -Milliseconds 200
    }
    throw 'Il programma non ha mostrato quello che mi aspettavo.'
}
function Invoke-Pulsante($e) { [Prova.Finestra]::PostMessage([IntPtr]$e.Current.NativeWindowHandle, 0xF5, 0, 0) | Out-Null } # BM_CLICK
function Get-Testi($finestra) { $finestra.FindAll('Descendants', [Windows.Automation.Condition]::TrueCondition) | ForEach-Object { try { $_.Current.Name } catch { } } }

$cert = Import-PfxCertificate $Pfx -CertStoreLocation Cert:\CurrentUser\My -Password (ConvertTo-SecureString prova -AsPlainText -Force)
if ($cert.Issuer -notmatch 'CA di prova') { throw 'Questo non è un certificato di prova.' }
$p = $null
try {
    $p = Start-Process $Programma -ArgumentList "`"$Collegamento`"" -PassThru
    $id = $p.Id
    $f = Find-Elemento $A::RootElement 'Children' { param($c) $c.ProcessId -eq $id }
    if ($f.Current.ClassName -eq '#32770') {
        # Primo collegamento a questo sito: si conferma con "Sì".
        Write-Output "Avviso: $((Get-Testi $f) -join ' ' -replace '\s+', ' ')"
        Invoke-Pulsante (Find-Elemento $f 'Descendants' { param($c) $c.AutomationId -eq '6' })
        $f = Find-Elemento $A::RootElement 'Children' { param($c) $c.ProcessId -eq $id -and $c.ClassName -ne '#32770' }
    }
    Invoke-Pulsante (Find-Elemento $f 'Descendants' { param($c) $c.Name -eq 'Firma i documenti scelti' -and $c.IsEnabled })
    $esito = Find-Elemento $f 'Descendants' { param($c) $c.Name -match 'Puoi chiudere il programma|codice fiscale|Non trovo|non riuscita|non è|scaduto' }
    Write-Output "Esito: $($esito.Current.Name)"
    if ($Immagine) {
        $r = $f.Current.BoundingRectangle
        $b = New-Object Drawing.Bitmap ([int]$r.Width), ([int]$r.Height)
        $g = [Drawing.Graphics]::FromImage($b); $dc = $g.GetHdc()
        [Prova.Finestra]::PrintWindow([IntPtr]$f.Current.NativeWindowHandle, $dc, 2) | Out-Null
        $g.ReleaseHdc($dc); $b.Save($Immagine)
    }
    if ($esito.Current.Name -notmatch 'Puoi chiudere il programma') { exit 1 }
} finally {
    if ($p -and -not $p.HasExited) { $p.CloseMainWindow() | Out-Null; if (-not $p.WaitForExit(3000)) { $p.Kill() } }
    Remove-Item "Cert:\CurrentUser\My\$($cert.Thumbprint)" -DeleteKey
}
