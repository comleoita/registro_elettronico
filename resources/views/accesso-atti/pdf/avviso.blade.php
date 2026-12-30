@use('App\Models\AccessoAtti')
<x-pdf titolo="Avviso al controinteressato"><style>.testo { font-size: 10.5pt; line-height: 1.5; }</style>@include('pdf.testata')
<div class="testo">
<p style="text-align:right">Spett.le / Gentile<br><strong>{{ $c->nome }}</strong>@if ($c->recapito)<br>{{ $c->recapito }}@endif</p>
<p><strong>Oggetto: richiesta di {{ $r->tipo === 'documentale' ? 'accesso ai documenti amministrativi' : 'accesso civico generalizzato' }} n. {{ $r->codice }}. Avviso al controinteressato.</strong></p>
<p>Il {{ $r->arrivata_il->format('d/m/Y') }} questa istituzione scolastica ha ricevuto una richiesta di accesso che riguarda: {{ $r->oggetto }}.</p>
<p>Dalla richiesta può derivare un pregiudizio ai Suoi interessi. Per questo Le diamo comunicazione ai sensi {{ $r->tipo === 'documentale' ? 'dell\'art. 3 del D.P.R. 12 aprile 2006, n. 184' : 'dell\'art. 5, comma 5, del D.Lgs. 14 marzo 2013, n. 33' }}. Si allega copia della richiesta.</p>
<p><strong>Entro dieci giorni dal ricevimento di questa comunicazione può presentare una motivata opposizione</strong>, anche per via telematica{{ impostazione('istituto_pec') ? ', alla casella '.impostazione('istituto_pec') : (impostazione('istituto_email') ? ', alla casella '.impostazione('istituto_email') : '') }}, indicando il numero della richiesta.</p>
<p>{{ $r->tipo === 'documentale' ? 'Trascorso questo termine la scuola decide sulla richiesta, anche se non ha ricevuto opposizioni.' : 'Il termine per decidere resta sospeso fino all\'eventuale opposizione; trascorsi i dieci giorni la scuola decide sulla richiesta.' }}</p>
</div>
<table class="firme"><tr><td style="text-align:left">{{ comune_scuola() ? comune_scuola().', ' : '' }}{{ ($c->avvisato_il ?? today())->format('d/m/Y') }}</td><td>Il Dirigente scolastico<br>{{ nome_dirigente($c->avvisato_il) }}<br><br><br>______________________________</td></tr></table></x-pdf>
