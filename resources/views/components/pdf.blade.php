@props(['titolo' => null])
<!DOCTYPE html>
<html lang="it"><head><meta charset="utf-8"><title>{{ $titolo }}</title><style>
@page { margin: 14mm 14mm 16mm; }
body { font-family: DejaVu Sans, sans-serif; font-size: 9pt; color: #1a1a1a; }
.testata { border-bottom: 1.2pt solid #333; margin-bottom: 12pt; } .testata td { text-align: center; padding: 0 0 6pt; vertical-align: middle; } .testata .lato { width: 16%; } .testata .logo { max-height: 48pt; max-width: 80pt; } .testata .emblema { height: 44pt; } .testata .ministero { height: 17pt; } .testata .nome { font-size: 12pt; font-weight: bold; } .testata .cont { font-size: 7.5pt; color: #444; }
.testo { line-height: 1.4; } .testo p { margin: 0 0 6pt; } .testo img { max-width: 100%; } .testo table { margin: 6pt 0; } .testo table td, .testo table th { border: .5pt solid #888; padding: 3pt 4pt; } .testo h2, .testo h3, .testo h4 { font-size: 10.5pt; }
h1 { font-size: 13pt; text-align: center; margin: 8pt 0; } h2 { font-size: 10.5pt; margin: 12pt 0 4pt; }
table { width: 100%; border-collapse: collapse; } table.dati th, table.dati td { border: .5pt solid #888; padding: 3pt 4pt; text-align: left; } table.dati th { background: #e8f0f9; font-size: 8pt; } table.dati tr { page-break-inside: avoid; }
.c { text-align: center !important; } .no { color: #b3203c; font-weight: bold; } .firme td { padding-top: 26pt; width: 50%; text-align: center; vertical-align: top; } .salto { page-break-after: always; } .pre { white-space: pre-line; } .nota { font-size: 7.5pt; color: #444; }
</style></head><body>
{!! \App\Services\ImmaginiTesto::perPdf((string) $slot) !!}
</body></html>
