{{-- Senza nomi: ogni candidato si riconosce dal proprio codice. --}}
<x-pdf titolo="Graduatoria">@include('pdf.erasmus._stile')
@include('pdf.testata')@include('pdf.protocollo.numero', ['di' => $a, 'tipi' => 'graduatoria_erasmus'])
<div class="testo"><h2 style="text-align:center">Graduatoria {{ $a->definitiva_il ? 'definitiva' : 'provvisoria' }}</h2><p style="text-align:center"><strong>{{ $a->titolo }}</strong><br>{{ $a->progetto->nome }}</p>
<table><thead><tr><th>Posizione</th><th>Codice</th><th>Punti</th><th>Esito</th></tr></thead><tbody>@foreach ($elenco as $c)<tr><td>{{ $c->posizione ?? '-' }}</td><td>{{ $c->codice }}</td><td>{{ $c->totale === null ? '-' : number_format($c->totale, 2, ',', '') }}</td><td>{{ \App\Models\Erasmus\Candidatura::ESITI[$c->esito] ?? '-' }}</td></tr>@endforeach</tbody></table>
<p style="margin-top:8pt">Posti: {{ $a->posti }}. Per riservatezza sono indicati i codici delle candidature, che ogni interessato trova nel registro.@unless ($a->definitiva_il) Reclami entro il {{ $a->reclami_entro }}.@endunless</p></div>
<table class="firme"><tr><td></td><td>Il Dirigente scolastico<br>{{ nome_dirigente($a->definitiva_il ?? $a->graduatoria_il) }}<br><span class="nota">Firma autografa sostituita a mezzo stampa ai sensi dell'art. 3, c. 2, D.Lgs. 39/1993</span></td></tr></table>@include('pdf.erasmus._ue')</x-pdf>
