@use('App\Services\Sostituzioni')
@php($n = $q->righe->countBy('stato'))
<x-pdf :titolo="'Sostituzioni del '.$q->data->format('d/m/Y').' - dirigenza'">@include('pdf.testata')
<style>table.dati th, table.dati td { font-size: 9.5pt; } .r-scoperta td { background: #f7cfd5; } .r-pagamento td { background: #ffd9a8; } .r-coperta td { background: #e4f3ea; } .r-uscita td, .r-compresenza td { background: #f0f2f4; } .due { width: 100%; } .due > tbody > tr > td, .due > tr > td { width: 50%; vertical-align: top; padding: 0 6pt 0 0; } h1 { font-size: 17pt; }</style>
<h1>Sostituzioni di {{ $q->data->translatedFormat('l j F Y') }}</h1>
<p class="c"><b>Riservato all'ufficio di dirigenza: contiene i motivi delle assenze, da non esporre.</b></p>
<h2>Docenti assenti tutto il giorno</h2>
<table class="dati"><tr><th style="width:30%">Docente</th><th style="width:25%">Motivo</th><th>Periodo</th><th>Riferimento</th></tr>
@forelse ($q->assenti->whereNull('ora_da') as $a)<tr><td>{{ $a->docente->nominativo }}</td><td>{{ etichetta('motivi_assenza_docente', $a->motivo) }}</td><td>dal @giorno($a->dal) al @giorno($a->al)</td><td>{{ $a->autorizzazione?->titolo ?? ($a->richiesta_id ? 'Richiesta n. '.$a->richiesta_id : '') }}</td></tr>@empty<tr><td colspan="4">Nessuno.</td></tr>@endforelse</table>
<h2>Docenti assenti solo nelle ore</h2>
<table class="dati"><tr><th style="width:30%">Docente</th><th style="width:25%">Motivo</th><th>Ore</th><th>Riferimento</th></tr>
@forelse ($q->assenti->whereNotNull('ora_da') as $a)<tr><td>{{ $a->docente->nominativo }}</td><td>{{ etichetta('motivi_assenza_docente', $a->motivo) }}</td><td>{{ $a->ore }}</td><td>{{ $a->autorizzazione?->titolo ?? ($a->richiesta_id ? 'Richiesta n. '.$a->richiesta_id : '') }}</td></tr>@empty<tr><td colspan="4">Nessuno.</td></tr>@endforelse</table>
<h2>Sostituzioni</h2>
<table class="dati"><thead><tr><th style="width:4%">Ora</th><th style="width:8%">Classe</th><th style="width:12%">Aula</th><th style="width:15%">Materia</th><th style="width:15%">Assente</th><th style="width:11%">Motivo</th><th style="width:10%">Stato</th><th style="width:14%">Sostituto</th><th>Tipo di ora e note</th></tr></thead><tbody>
@forelse ($q->righe as $r)<tr class="r-{{ $r->stato }}"><td>{{ $r->ora }}ª</td><td><b>{{ $r->nome }}</b></td><td>{{ $r->locale }}</td><td>{{ $r->materia }}</td><td>{{ $r->assenze->map(fn ($a) => $a->docente->nominativo)->join(', ') }}</td><td>{{ $r->assenze->map(fn ($a) => etichetta('motivi_assenza_docente', $a->motivo))->unique()->join(', ') }}</td><td><b>{{ Sostituzioni::STATI[$r->stato] }}</b></td><td>{{ $r->supplenza?->supplente->nominativo }}</td><td>{{ collect([$r->supplenza ? etichetta('tipi_supplenza', $r->supplenza->tipo) : null, $r->nota, $r->supplenza?->note])->filter()->join('. ') }}</td></tr>@empty<tr><td colspan="9">Nessuna ora da coprire.</td></tr>@endforelse
</tbody></table>
<p>Ore coperte senza spesa: <b>{{ $n['coperta'] ?? 0 }}</b>. A pagamento: <b>{{ $n['pagamento'] ?? 0 }}</b>. Scoperte: <b>{{ $n['scoperta'] ?? 0 }}</b>.</p>
@if ($pagate = $q->righe->where('stato', 'pagamento')->groupBy(fn ($r) => $r->supplenza->supplente->nominativo)->map->count())@if ($pagate->isNotEmpty())<p>Ore eccedenti da retribuire: {{ $pagate->map(fn ($x, $d) => "$d $x")->join(', ') }}.</p>@endif @endif
</x-pdf>
