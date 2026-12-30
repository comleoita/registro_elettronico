@use('App\Models\AccessoAtti')
<x-pdf titolo="Provvedimento sulla richiesta di accesso"><style>.testo { font-size: 10.5pt; line-height: 1.5; } .testo p { margin: 0 0 7pt; }</style>@include('pdf.testata')@include('pdf.protocollo.numero', ['di' => $r, 'tipi' => 'esito_accesso'])
<div class="testo">
<p style="text-align:right">A <strong>{{ $r->richiedente }}</strong>@if ($r->email)<br>{{ $r->email }}@endif @if ($r->recapito)<br><span class="pre">{{ $r->recapito }}</span>@endif</p>
<p><strong>Oggetto: richiesta di {{ $r->tipo === 'documentale' ? 'accesso ai documenti amministrativi' : mb_strtolower(AccessoAtti::TIPI[$r->tipo]) }} n. {{ $r->codice }}. Provvedimento.</strong></p>
<p class="c"><strong>IL DIRIGENTE SCOLASTICO</strong></p>
<p>Vista la richiesta arrivata il {{ $r->arrivata_il->format('d/m/Y') }}, che riguarda: {{ $r->oggetto }};</p>
<p>visti {{ $r->tipo === 'documentale' ? 'gli articoli da 22 a 25 della legge 7 agosto 1990, n. 241, e il D.P.R. 12 aprile 2006, n. 184' : 'gli articoli 5 e 5-bis del D.Lgs. 14 marzo 2013, n. 33' }};</p>
@if ($r->controinteressati->whereNotNull('avvisato_il')->isNotEmpty())<p>dato atto che i controinteressati sono stati avvisati{{ $r->controinteressati->whereNotNull('opposizione_il')->isNotEmpty() ? ' e che è stata presentata opposizione, di cui si è tenuto conto' : ' e che non sono arrivate opposizioni' }};</p>@endif
<p class="c"><strong>DISPONE</strong></p>
<p>che la richiesta è <strong>{{ ['accolta' => 'accolta', 'parziale' => 'accolta in parte', 'differita' => 'differita fino al '.$r->differita_al?->format('d/m/Y'), 'respinta' => 'respinta'][$r->esito] }}</strong>.</p>
@if ($r->esito_motivazione)<p><strong>Motivazione.</strong></p><p class="pre">{{ $r->esito_motivazione }}</p>@endif
@if (in_array($r->esito, ['accolta', 'parziale'], true))
    @if ($r->tipo === 'documentale')<p>I documenti si possono esaminare, e se ne può avere copia, presso la segreteria della scuola in orario d'ufficio, entro quindici giorni dal ricevimento di questo provvedimento. L'esame è gratuito; per le copie sono dovuti il costo di riproduzione e, nei casi previsti, il bollo e i diritti di ricerca e visura (art. 25, c. 1, L. 241/1990; art. 7, D.P.R. 184/2006).</p>
    @elseif ($r->tipo === 'generalizzato' && $r->controinteressati->whereNotNull('opposizione_il')->isNotEmpty())<p>Poiché un controinteressato si è opposto, i dati e i documenti sono trasmessi non prima di quindici giorni da quando ha ricevuto notizia di questo accoglimento (art. 5, c. 6, D.Lgs. 33/2013). Il rilascio è gratuito, salvo il rimborso del costo di riproduzione.</p>
    @else<p>I dati e i documenti sono messi a disposizione gratuitamente, salvo il rimborso del costo di riproduzione (art. 5, c. 4, D.Lgs. 33/2013).</p>@endif
@endif
<p><strong>Come contestare la decisione.</strong>
@if ($r->tipo === 'documentale')Entro trenta giorni da quando ne ha conoscenza si può ricorrere al Tribunale amministrativo regionale (art. 116 del codice del processo amministrativo) oppure, nello stesso termine, chiedere il riesame alla Commissione per l'accesso ai documenti amministrativi presso la Presidenza del Consiglio dei ministri (art. 25, c. 4, L. 241/1990; art. 12, D.P.R. 184/2006).
@else Il richiedente, se la richiesta non è accolta per intero, può chiedere il riesame al Responsabile della prevenzione della corruzione e della trasparenza (per le scuole statali il direttore dell'Ufficio scolastico regionale), che decide entro venti giorni (art. 5, c. 7, D.Lgs. 33/2013). Si può ricorrere al Tribunale amministrativo regionale entro trenta giorni (art. 116 del codice del processo amministrativo).@if ($r->tipo === 'generalizzato') In caso di accoglimento nonostante l'opposizione, il controinteressato può chiedere lo stesso riesame (art. 5, c. 9).@endif
@endif</p>
</div>
<table class="firme"><tr><td style="text-align:left">{{ comune_scuola() ? comune_scuola().', ' : '' }}{{ $r->esito_il->format('d/m/Y') }}</td><td>Il Dirigente scolastico<br>{{ nome_dirigente($r->esito_il) }}<br><br><br>______________________________</td></tr></table></x-pdf>
