@php($e = $pagella->esito($scrutinio, $a))
@unless ($secondo)
<p class="c g">RILEVAZIONE DEI PROGRESSI NELL'APPRENDIMENTO E NELLO SVILUPPO PERSONALE E SOCIALE DELL'ALUNNO</p>
@foreach ($scrutini as $s)<table class="m"><tr><td class="c g">VALUTAZIONE {{ $s->periodo->finale ? 'FINALE' : 'INTERMEDIA' }} (2)</td></tr><tr><td style="height:46pt;vertical-align:top">{{ $pagella->esito($s, $a)?->giudizio }}</td></tr></table>@endforeach
@endunless
@if ($finale)
@if ($ordine !== 'primaria')
@php($x = $pagella->validita($e, $frequenza[$a->id]))
<table class="m"><tr><td style="padding:8pt"><p class="c g" style="margin-top:0">VALIDITÀ DELL'ANNO SCOLASTICO<br>({{ $secondo ? 'Art. 14, comma 7, del D.P.R. n. 122/2009' : 'Art. 5 del D.Lgs. n. 62/2017' }})</p><p>Ai fini della validità dell'anno e dell'ammissione allo scrutinio finale, l'alunno/a:</p>
@foreach (["ha frequentato per almeno tre quarti dell'orario annuale;", "non ha frequentato per almeno tre quarti dell'orario annuale;", "non ha frequentato per almeno tre quarti dell'orario annuale, ma ha usufruito della deroga."] as $k => $t)<p><span class="q">{{ $x === $k ? 'X' : '' }}</span>{{ $t }}</p>@endforeach</td></tr></table>
@endif
@if ($ordine === 'primo_grado' && $classe->terminale())<table class="m"><tr><td><strong>VOTO DI AMMISSIONE ALL'ESAME DI STATO</strong> (in cifre e in lettere): ______ /10 ____________________ /decimi</td></tr></table>@endif
<div class="c" style="margin:20pt 0"><p class="g">{{ $secondo ? 'RISULTATO FINALE' : 'ATTESTAZIONE' }}</p><p>{{ $secondo ? 'Visti i risultati conseguiti si dichiara che' : "Visti gli atti d'ufficio e la valutazione dei docenti della classe, si attesta che" }}</p><p class="g">{{ $pagella->attestazione($a, $e, $classe) }}</p></div>
@endif
@include('pdf.pagella.firme')
<table class="note" style="margin-top:14pt">@foreach ($secondo ? ["La firma può essere omessa ai sensi dell'art. 3, c. 2, D.Lgs. 12/02/1993, n. 39.", 'Promozione; idoneità; qualifica; idoneità all\'ultima classe a seguito di esito positivo dell\'esame preliminare e mancato superamento dell\'esame di Stato.', 'Prima; seconda; terza.', "Il riquadro può essere usato per le annotazioni del Consiglio di classe e per l'indicazione del rilascio di certificazioni.", 'Solo per esami di qualifica professionale.'] : ["La firma può essere omessa ai sensi dell'art. 3, c. 2, D.Lgs. 12/02/1993, n. 39.", "Giudizio formulato secondo le modalità deliberate dal Collegio dei docenti, ai sensi del D.Lgs. 62/2017."] as $k => $n)<tr><td style="width:14pt"><em>({{ $k + 1 }})</em></td><td>{{ $n }}</td></tr>@endforeach</table>
