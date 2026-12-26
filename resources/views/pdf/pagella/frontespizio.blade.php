<div class="c" style="margin-top:6pt"><img src="{{ resource_path('stampe/emblema.png') }}" style="height:62pt" alt="Emblema della Repubblica Italiana"><br><img src="{{ resource_path('stampe/ministero.png') }}" style="height:26pt" alt="Ministero dell'Istruzione e del Merito"></div>
@php($sede = implode(', ', array_filter([impostazione('istituto_indirizzo'), $comune])))
<table class="m" style="margin-top:14pt"><tr><td class="c g" style="width:25%">Istituzione<br>scolastica</td><td class="c">{{ mb_strtoupper(impostazione('istituto_nome', '')) }}<br>{{ mb_strtoupper($comune) }}</td></tr></table>
<table class="m"><tr><td class="c g" style="width:25%">{{ ['primaria' => 'Scuola Primaria', 'primo_grado' => 'Scuola Secondaria di Primo Grado', 'secondo_grado' => 'Scuola Secondaria di Secondo Grado'][$ordine] }}</td><td class="c">{{ mb_strtoupper($indirizzo ?: impostazione('istituto_nome', '')) }}<br>{{ impostazione('istituto_codice') }}<br><em>{{ $sede }}</em></td></tr></table>
<div class="titolone">{{ $titolo }}@unless ($secondo)<br>Anno scolastico {{ $classe->annoScolastico->nome }}@endunless</div>
 @if ($scrutinio->periodo->finale)@include('pdf.protocollo.numero', ['di' => $scrutinio, 'tipi' => 'pagella', 'fase' => "alunno:{$a->id}"])@endif
<table class="r"><tr><td colspan="3" class="c g" style="padding-bottom:8pt">Dati anagrafici dello studente</td></tr>
@foreach ([['Cognome' => $a->cognome, 'Nome' => $a->nome, 'Codice fiscale' => $a->codice_fiscale], ['Data di nascita' => $a->data_nascita?->format('d/m/Y'), 'Comune di nascita' => $a->luogo_nascita, 'Prov. o stato estero' => $a->provincia_nascita]] as $riga)
<tr>@foreach ($riga as $e => $v)<td style="width:33%"><span class="g">{{ $v ? mb_strtoupper($v) : ' ' }}</span><br><span class="e">{{ $e }}</span></td>@endforeach</tr>
@endforeach</table>
@if ($secondo)
<table class="r"><tr><td colspan="2" class="g">Posizione scolastica dello studente</td><td colspan="2" class="g">Anno scolastico {{ $classe->annoScolastico->nome }}</td></tr>
<tr>@foreach (['N. registro gen.' => $a->matricola, 'Classe' => $classe->anno, 'Sezione' => $classe->sezione, 'Provenienza' => null] as $e => $v)<td><span class="g">{{ $v ?: ' ' }}</span><br><span class="e">{{ $e }}</span></td>@endforeach</tr>
<tr><td colspan="2"><span class="g"> </span><br><span class="e">Titolo di ammissione (2)</span></td><td colspan="2">Iscrizione per la ____________ volta (3)</td></tr>
<tr><td colspan="2"><span class="g">{{ mb_strtoupper($indirizzo ?? '') ?: ' ' }}</span><br><span class="e">Indirizzo</span></td><td colspan="2" style="text-align:right"><strong>{{ impostazione('istituto_dsga') ?: ' ' }}</strong><br><span class="e">Il Dir. Serv. Gen. e Amm. (1)</span></td></tr></table>
@else
<table class="r"><tr><td>Iscritto/a alla classe: <strong>{{ $classe->anno }}ª</strong></td><td>Sezione: <strong>{{ $classe->sezione }}</strong></td></tr></table>
@endif
@include('pdf.pagella.firme', ['genitore' => false])
