<x-pdf :titolo="$c->titolo"><style>@page { margin: 16mm 20mm; } h1 { font-size: 15pt; margin: 18pt 0 16pt; text-transform: uppercase; } .testo { font-size: 11pt; line-height: 1.55; } .testo p { margin-bottom: 10pt; } .testo table { font-size: 10pt; } .testo ul { margin: 0 0 10pt; } .dicitura { margin: 16pt 0 0; font-weight: bold; font-size: 10pt; } .registro { font-size: 9pt; margin: 0; } .nullo { border: 1.5pt solid #b3203c; color: #b3203c; text-align: center; font-weight: bold; padding: 5pt; margin: 8pt 0; }</style>
@include('pdf.testata')
<table><tr><td class="registro">{{ \App\Models\Certificato::REGISTRI[$c->registro] }}, n. <strong>{{ $c->exists ? $c->numero_completo : 'da assegnare' }}</strong></td><td>@if ($c->exists)@include('pdf.protocollo.numero', ['di' => $c, 'tipi' => 'certificato'])@endif</td></tr></table>
@if (! $c->exists)<div class="nullo">ANTEPRIMA, non valida come certificato</div>@elseif ($c->annullato_il)<div class="nullo">CERTIFICATO ANNULLATO il {{ $c->annullato_il->format('d/m/Y') }}</div>@endif
<h1>{{ $c->titolo }}</h1>
<p style="text-align:center;font-size:11pt"><strong>Il Dirigente scolastico</strong></p>
<div class="testo">{!! $c->testo !!}</div>
@if ($c->dicitura)<p class="dicitura">{{ $c->dicitura }}</p>@endif
<p class="nota">{{ $c->bollo === 'esente' ? 'Esente da imposta di bollo: '.$c->bollo_note : 'Imposta di bollo assolta con marca n. '.$c->bollo_note }}</p>
<table class="firme"><tr><td style="text-align:left">{{ comune_scuola() ? comune_scuola().', ' : '' }}{{ ($c->emesso_il ?? now())->format('d/m/Y') }}</td><td>Il Dirigente scolastico<br>{{ impostazione('istituto_dirigente') }}<br>@if ($c->firma_a_mano)<br><br>______________________________
@else
<span class="nota">Firma autografa sostituita a mezzo stampa ai sensi dell'art. 3, c. 2, D.Lgs. 39/1993</span>
@endif</td></tr></table></x-pdf>
