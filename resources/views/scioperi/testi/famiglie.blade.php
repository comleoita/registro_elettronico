@php
    $righe = fn (?string $t) => array_filter(array_map('trim', explode("\n", (string) $t)));
    $prima = collect([...$precedenti, ...$righe($s->precedenti)]);
@endphp
<p>Si comunica che per il giorno <strong>{{ $s->data->format('d/m/Y') }}</strong> è stato proclamato uno sciopero del personale della scuola ({{ mb_strtolower(\App\Models\Scioperi\Sciopero::PERSONALE[$s->personale]) }}, {{ mb_strtolower(\App\Models\Scioperi\Sciopero::DURATE[$s->durata]) }}).</p>
<p>Ai sensi dell'accordo sui servizi pubblici essenziali del 2 dicembre 2020 si forniscono le seguenti informazioni.</p>
<h3>Sindacati</h3><ul>@foreach ($righe($s->sigle) as $r)<li>{{ $r }}</li>@endforeach</ul>
@if ($s->motivazioni)<h3>Motivazioni</h3>@foreach ($righe($s->motivazioni) as $r)<p>{{ $r }}</p>@endforeach @endif
@if ($s->rappresentativita)<h3>Rappresentatività a livello nazionale</h3><ul>@foreach ($righe($s->rappresentativita) as $r)<li>{{ $r }}</li>@endforeach</ul>@endif
@if ($s->voti_rsu)<h3>Voti nell'ultima elezione della RSU di questo istituto</h3><ul>@foreach ($righe($s->voti_rsu) as $r)<li>{{ $r }}</li>@endforeach</ul>@endif
@if ($prima->isNotEmpty())<h3>Adesioni agli scioperi precedenti in questo istituto</h3><ul>@foreach ($prima as $r)<li>{{ $r }}</li>@endforeach</ul>@endif
<h3>Servizi garantiti</h3>
@if ($s->servizi)<ul>@foreach ($righe($s->servizi) as $r)<li>{{ $r }}</li>@endforeach</ul>@else<p>Per questo sciopero non sono previste prestazioni indispensabili da garantire.</p>@endif
<h3>Organizzazione della giornata</h3>
@if ($classi->isEmpty())<p>Sulla base delle informazioni disponibili non è possibile fare previsioni attendibili sull'adesione e sui servizi che la scuola potrà garantire. Si invitano i genitori ad accertarsi, la mattina dello sciopero, dell'apertura della scuola e del regolare svolgimento delle lezioni.</p>
@else<ul>@foreach ($classi as $r)<li>{{ $r->classe->nome }}{{ $r->classe->sede ? ' ('.$r->classe->sede.')' : '' }}: {{ mb_strtolower($r->testo) }}</li>@endforeach</ul><p>Per le classi non indicate non è possibile garantire il regolare svolgimento delle lezioni.</p>@endif
