@php
    $ordine = $classe->ordine;
    $secondo = $ordine === 'secondo_grado';
    $titolo = $secondo ? 'Pagella scolastica' : 'Documento di valutazione';
@endphp
<x-pdf :titolo="$titolo"><style>
@page { margin: 13mm 17mm; }
body { font-family: DejaVu Serif, serif; font-size: 8.5pt; color: #000; }
.pagina { position: relative; height: 268mm; } .bozza { text-align: center; color: #b3203c; font-weight: bold; margin: 0 0 4pt; }
table.m { margin-bottom: 9pt; } table.m > tbody > tr > td, table.m > tbody > tr > th { border: .7pt solid #000; padding: 3.5pt 5pt; vertical-align: middle; }
table.r td { border: 0 !important; padding: 3pt 5pt; vertical-align: top; } table.r { border: .7pt solid #000; margin-bottom: 9pt; }
.e { font-size: 6pt; text-transform: uppercase; } .g { font-weight: bold; } .d { font-size: 6.8pt; text-transform: uppercase; }
.titolone { font-size: 22pt; font-weight: bold; text-align: center; margin: 14pt 0; line-height: 1.25; }
.voci td { height: 11pt; padding-top: 2pt !important; padding-bottom: 2pt !important; }
.f td { padding: 0; } .f .s { border-top: .6pt solid #000; font-size: 6.5pt; padding-top: 2pt; }
.fondo { position: absolute; bottom: 0; left: 0; right: 0; border-top: 2.5pt double #000; padding-top: 3pt; font-size: 7pt; }
.q { display: inline-block; width: 8pt; height: 8pt; border: .8pt solid #000; text-align: center; font-size: 8pt; line-height: 7pt; margin-right: 6pt; }
.obiettivi td { padding: 2.5pt 5pt !important; } .ob { font-size: 7pt; line-height: 1.2; padding-left: 6pt; text-indent: -6pt; }
.note td { font-size: 6.5pt; padding: 1pt 3pt; vertical-align: top; }
</style>
@foreach ($alunni as $a)
@php
    $materie = $pagella->materie($classe, $a, $discipline, $scrutini);
    $religione = $pagella->religione($a, $discipline);
    $indirizzo = $classe->gruppoDi($a)?->denominazione ?? $classe->indirizzo;
    $pagine = array_values(array_filter(['frontespizio', $secondo ? ($intermedi->isNotEmpty() ? 'periodiche' : null) : 'valutazioni', ...array_map(fn ($k) => "obiettivi:$k", array_keys($obiettiviAlunno = $pagella->pagineObiettivi($materie, $obiettivi))), $secondo && $finale ? 'scrutinio' : null, $secondo && ! $finale ? null : 'attestazione', $religione ? 'religione' : null]));
@endphp
@foreach ($pagine as $p)
<div @class(['pagina', 'salto' => ! ($loop->last && $loop->parent->last)])>
@unless ($scrutinio->chiuso())<p class="bozza">BOZZA - scrutinio non chiuso</p>@endunless
@unless ($p === 'frontespizio')<table class="r"><tr>@foreach (['cognome' => $a->cognome, 'nome' => $a->nome, 'codice fiscale' => $a->codice_fiscale, 'codice istituto' => $classe->plesso?->codice ?: impostazione('istituto_codice'), 'anno scolastico' => $classe->annoScolastico->nome] as $e => $v)<td><span class="g">{{ $v ?: ' ' }}</span><br><span class="e">{{ $e }}</span></td>@endforeach</tr></table>@endunless
@if (str_starts_with($p, 'obiettivi:'))@include('pdf.pagella.obiettivi', ['elenco' => $obiettiviAlunno[(int) substr($p, 10)]])@else @include("pdf.pagella.$p") @endif
<div class="fondo"><table><tr><td>{{ impostazione('istituto_nome') }}</td><td style="text-align:right">Pag. {{ $loop->iteration }} di {{ count($pagine) }}</td></tr></table></div>
</div>
@endforeach
@endforeach
</x-pdf>
