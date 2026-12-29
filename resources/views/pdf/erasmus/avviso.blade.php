<x-pdf :titolo="$a->titolo">@include('pdf.erasmus._stile')
@include('pdf.testata')@include('pdf.protocollo.numero', ['di' => $a, 'tipi' => 'avviso_erasmus'])<div class="testo">{!! $a->testo !!}</div>
<table class="firme"><tr><td></td><td>Il Dirigente scolastico<br>{{ impostazione('istituto_dirigente') }}<br><span class="nota">Firma autografa sostituita a mezzo stampa ai sensi dell'art. 3, c. 2, D.Lgs. 39/1993</span></td></tr></table>@include('pdf.erasmus._ue')</x-pdf>
