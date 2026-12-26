@php($sede = implode(', ', array_filter([impostazione('istituto_indirizzo'), impostazione('istituto_comune')])))
<x-pdf titolo="Certificazione delle competenze"><style>
@page { margin: 13mm 15mm; }
body { font-family: DejaVu Serif, serif; font-size: 8pt; color: #000; }
.fronte { text-align: center; } .fronte .t { font-size: 14pt; font-weight: bold; line-height: 1.7; margin: 60pt 0; } .fronte .dati-alunno { text-align: left; font-size: 10.5pt; line-height: 2.4; }
.bozza { text-align: center; color: #b3203c; font-weight: bold; margin: 0 0 4pt; }
table.k td, table.k th { border: .8pt solid #000; padding: 2.5pt 4pt; vertical-align: middle; } table.k th { font-size: 7.5pt; } table.k p { margin: 0 0 2pt; text-align: justify; } table.k .l { text-align: center; font-weight: bold; font-size: 10pt; }
.primaria { font-size: 7.6pt; } .primo_ciclo { font-size: 6.6pt; } .obbligo { font-size: 6.8pt; } .insieme { page-break-inside: avoid; } .ind td, .ind th { font-size: 6.4pt; padding: 1pt 3pt; vertical-align: top; text-align: left; } .ind th { border-bottom: .8pt solid #000; } .f td { padding-top: 10pt; vertical-align: top; }
</style>
@foreach ($alunni as $a)
@php($c = $certificazioni[$a->id])
@php($o = ['M' => 'o', 'F' => 'a'][$a->sesso] ?? 'o/a')
<div class="salto">
@if ($bozza[$a->id])<p class="bozza">BOZZA - {{ $s->chiuso() ? 'certificazione da completare' : 'scrutinio non chiuso' }}</p>@endif
@include('pdf.protocollo.numero', ['di' => $c, 'tipi' => 'competenze'])
<div class="fronte"><p style="margin-top:16pt"><img src="{{ resource_path('stampe/emblema.png') }}" style="height:58pt" alt="Emblema della Repubblica Italiana"><br><img src="{{ resource_path('stampe/ministero.png') }}" style="height:26pt" alt="Ministero dell'istruzione e del merito"></p>
<p>Istituzione scolastica<br><strong style="font-size:11pt">{{ impostazione('istituto_nome') }}</strong><br>{{ $sede }}{{ impostazione('istituto_codice') ? ' - Cod. mecc. '.impostazione('istituto_codice') : '' }}</p>
<div class="t">@foreach ($modello['titolo'] as $riga){{ $riga }}<br>@endforeach</div>
<div class="dati-alunno">Si certifica che <strong>{{ mb_strtoupper($a->cognome.' '.$a->nome) }}</strong><br>nat{{ $o }} a {{ $a->luogo_nascita ?: '______________________________' }} (prov. {{ $a->provincia_nascita ?: '__' }}) il {{ $a->data_nascita?->format('d/m/Y') ?? '__/__/____' }},<br>{{ $modello['raggiunto'] }}</div>
<p style="margin-top:50pt">Anno scolastico {{ $s->classe->annoScolastico->nome }} - Classe {{ $s->classe->nome }}</p></div>
</div>
<div @class(['salto' => $c->nota || ! $loop->last])>
<table class="k {{ $c->modello }}"><tr><th style="width:19%">COMPETENZA<br>CHIAVE</th><th>{{ $modello['colonna'] }}</th><th style="width:11%">LIVELLO*</th></tr>
@foreach ($modello['righe'] as $k => $r)<tr><td><strong>{{ $r[0] }}</strong></td><td @if (! empty($r['senza_livello'])) colspan="2" @endif>@foreach ($r[1] as $t)<p>{{ $t }}</p>@endforeach @isset($r['lingua'])<p>{{ $r['lingua'] }}: {{ $c->lingue[$k] ?? '........................................' }}</p>@endisset</td>@empty($r['senza_livello'])<td class="l">{{ $c->livelli[$k] ?? '' }}</td>@endempty</tr>
@endforeach
<tr><td colspan="3">{{ $modello['soggetto'] }} ha inoltre mostrato significative competenze nello svolgimento di attività scolastiche e/o extrascolastiche, relativamente a: {{ $c->altre_competenze ?: '........................................................................................' }}</td></tr></table>
<div class="insieme"><table class="f"><tr><td>Data {{ $s->data?->format('d/m/Y') ?? '______________' }}</td><td class="c" style="width:45%">Il Dirigente scolastico¹<br>{{ impostazione('istituto_dirigente') }}<br><br>____________________________</td></tr></table>
<table class="ind" style="margin-top:6pt"><tr><th style="width:17%">(*) Livello</th><th>Indicatori esplicativi</th></tr>@foreach (config('competenze.livelli') as $l => $n)<tr><td><em>{{ $l }} – {{ $n }}</em></td><td>{{ $modello['soggetto'] }}{{ $l === 'D' ? '' : ' ' }}{{ config("competenze.indicatori.$l") }}</td></tr>@endforeach</table>
<p class="nota" style="font-size:6pt">¹ Per le istituzioni scolastiche paritarie, la certificazione è rilasciata dal Coordinatore delle attività educative e didattiche.<br>Modello nazionale adottato con D.M. 30 gennaio 2024, n. 14.</p></div>
</div>
@if ($c->nota)<div @class(['salto' => ! $loop->last])><h1>Nota esplicativa alla certificazione delle competenze</h1><p>{{ $a->nominativo }}, classe {{ $s->classe->nome }}, anno scolastico {{ $s->classe->annoScolastico->nome }}</p><p class="pre">{{ $c->nota }}</p></div>@endif
@endforeach
</x-pdf>
