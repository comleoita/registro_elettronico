@php($t = $s->totali)
<p>Sciopero del {{ $s->data->format('d/m/Y') }}, {{ mb_strtolower(\App\Models\Scioperi\Sciopero::DURATE[$s->durata]) }}. Proclamato da: {{ \App\Services\Scioperi::inRiga($s->sigle) }}.</p>
<ul><li>Personale interessato: {{ array_sum(array_column($t['personale'], 'totale')) }}</li><li>Personale che ha scioperato: {{ array_sum(array_column($t['personale'], 'sciopero')) }} ({{ \App\Services\Scioperi::percentuale($t) }})</li>
<li>Personale assente per altri motivi: {{ array_sum(array_column($t['personale'], 'assente')) }}</li>@if ($s->trattenute !== null)<li>Trattenute effettuate: {{ number_format((float) $s->trattenute, 2, ',', '.') }} euro</li>@endif</ul>
