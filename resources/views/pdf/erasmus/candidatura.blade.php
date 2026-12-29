<x-pdf :titolo="'Candidatura '.$c->codice">@include('pdf.erasmus._stile')
@include('pdf.testata')@include('pdf.protocollo.numero', ['di' => $c, 'tipi' => 'candidatura_erasmus'])
<div class="testo"><h2 style="text-align:center">Candidatura {{ $c->codice }}</h2><p style="text-align:center"><strong>{{ $c->avviso->titolo }}</strong><br>{{ $c->avviso->progetto->nome }}</p>
<p><strong>{{ $c->nominativo }}</strong>@if ($c->alunno?->classe), classe {{ $c->alunno->classe->nome }}@endif</p>
<h3>Motivazione</h3><p>{!! nl2br(e($c->motivazione)) !!}</p>
@if ($c->lingue)<h3>Lingue</h3><p>{{ $c->lingue }}</p>@endif @if ($c->titoli)<h3>Titoli ed esperienze</h3><p>{!! nl2br(e($c->titoli)) !!}</p>@endif
<p class="nota">Inviata dal registro elettronico il {{ $c->created_at->format('d/m/Y H:i') }}@if ($c->confermata_il && $c->alunno_id && $c->confermata_da !== $c->alunno->user_id), confermata da un genitore il {{ $c->confermata_il->format('d/m/Y H:i') }}@endif.</p></div></x-pdf>
