@php
    $firme = \App\Models\Erasmus\Atto::TIPI[$a->tipo][2];
    $p = $a->soggetto instanceof \App\Models\Erasmus\Partecipante ? $a->soggetto : null;
    $m = $a->mobilitaDi();
    $sola = $firme === ['scuola'];
    $riquadri = collect($firme)->map(fn ($f) => match ($f) {
        'scuola' => ['Il Dirigente scolastico', impostazione('istituto_dirigente')],
        'ospitante' => ['Per l\'ente ospitante', $m->partner?->nome],
        'partecipante' => [$p?->alunno ? 'Lo studente' : 'Il partecipante', $p?->nominativo],
        'famiglia' => $p?->alunno && ! $p->alunno->maggiorenne() ? ['I genitori o chi ne fa le veci', null] : null,
    })->filter()->values();
@endphp
<x-pdf :titolo="$a->nome.' '.$a->codice">@include('pdf.erasmus._stile')
@include('pdf.testata')@include('pdf.protocollo.numero', ['di' => $a, 'tipi' => 'atto_erasmus'])@if (! $a->emesso_il)<p class="nota" style="text-align:center">Bozza</p>@endif<div class="testo">{!! $a->testo !!}</div>
@if ($sola)<table class="firme"><tr><td></td><td>Il Dirigente scolastico<br>{{ impostazione('istituto_dirigente') }}<br><span class="nota">Firma autografa sostituita a mezzo stampa ai sensi dell'art. 3, c. 2, D.Lgs. 39/1993</span></td></tr></table>
@else<table class="firme">@foreach ($riquadri->chunk(2) as $coppia)<tr>@foreach ($coppia as $r)<td>{{ $r[0] }}<br>{{ $r[1] }}<br><br>____________________________</td>@endforeach @if ($coppia->count() === 1)<td></td>@endif</tr>@endforeach</table>@endif
@if ($m->progetto && ! $m->progetto->etwinning())@include('pdf.erasmus._ue')@endif</x-pdf>
