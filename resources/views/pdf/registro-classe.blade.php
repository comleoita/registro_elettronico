<x-pdf :titolo="'Registro della classe '.$classe->nome">@include('pdf.testata')
<h1>Registro di classe</h1>
<p class="c">Classe {{ $classe->nome_completo }} - a.s. {{ $classe->annoScolastico->nome }}@isset($dal)<br>Dal {{ $dal->format('d/m/Y') }} al {{ $al->format('d/m/Y') }}@endisset @if ($classe->coordinatore)<br>Coordinatore: {{ $classe->coordinatore->nominativo }}@endif</p>
<style>.giorno { margin-bottom: 7pt; } table.dati td, table.dati th { font-size: 7.5pt; padding: 2pt 3pt; } .giorno h2 { margin: 7pt 0 2pt; font-size: 9pt; } .giorno p { margin: 2pt 0; font-size: 7.5pt; }</style>
@php
    $nomi = fn ($righe, $dettaglio = null) => $righe->map(fn ($e) => $e->alunno->nominativo.($dettaglio ? ' ('.$dettaglio($e).')' : ''))->join(', ');
    $gruppi = ['assenza' => ['Assenti', null], 'gita' => ['In gita', null], 'breve' => ['Ritardi brevi', fn ($e) => $e->ora.'ª ora'.($e->orario ? ', '.$e->orario : '')], 'ritardo' => ['Ritardi', fn ($e) => $e->ora.'ª ora'.($e->orario ? ', '.$e->orario : '')], 'uscita' => ['Uscite', fn ($e) => 'dopo la '.$e->ora.'ª ora'.($e->orario ? ', '.$e->orario : '')]];
@endphp
@forelse ($giorni as $g)
<div class="giorno"><h2>{{ ucfirst(\Illuminate\Support\Carbon::parse($g)->translatedFormat('l j F Y')) }}</h2>
@if (isset($lezioni[$g]))<table class="dati">@foreach ($lezioni[$g] as $l)<tr><td style="width:5%" class="c">{{ $l->ora }}ª</td><td style="width:22%">{{ $l->materia?->nome ?? 'Supplenza' }}</td><td style="width:20%">{{ $l->docente->nominativo }}</td><td>{{ $l->argomento }}</td></tr>@endforeach</table>@endif
@foreach ($gruppi as $tipo => [$nome, $dettaglio])
@php
    $x = ($eventi[$g] ?? collect())->where('tipo', $tipo);
@endphp
@if ($x->isNotEmpty())<p><strong>{{ $nome }}:</strong> {{ $nomi($x, $dettaglio) }}</p>@endif
@endforeach
@if (isset($ore[$g]))<p><strong>Singole ore:</strong> {{ $nomi($ore[$g], fn ($e) => $e->ora.'ª ora, '.mb_strtolower(config('registro.stati_ora')[$e->stato])) }}</p>@endif
@foreach ($note[$g] ?? [] as $n)<p><strong>{{ etichetta('tipi_nota', $n->tipo) }}</strong>{{ $n->alunno ? ' a '.$n->alunno->nominativo : '' }} ({{ $n->autore->nominativo }}{{ $n->solo_docenti ? ', solo per i docenti' : '' }}): {{ $n->testo }}@if ($n->provvedimento) Provvedimento: {{ $n->provvedimento }}@endif</p>@endforeach
</div>
@empty<p>Nessuna lezione registrata.</p>
@endforelse
<h2>Riepilogo delle assenze{{ isset($dal) ? ' dall\'inizio dell\'anno' : '' }}</h2>
<table class="dati"><thead><tr><th>Studente</th><th>Assenze</th><th>Ritardi</th><th>Uscite</th><th>Ore perse</th><th>% del monte ore</th></tr></thead><tbody>
@foreach ($alunni as $a)
@php
    $f = $frequenza[$a->id];
@endphp
<tr><td>{{ $a->nominativo }}</td><td class="c">{{ $f['assenze'] }}</td><td class="c">{{ $f['ritardi'] }}</td><td class="c">{{ $f['uscite'] }}</td><td class="c">{{ $f['ore'] }}</td><td class="c">{{ \App\Support\Valutazione::numero($f['percentuale'], 1) }}</td></tr>
@endforeach</tbody></table></x-pdf>
