<x-pdf :titolo="$oggetto">@include('pdf.testata')
<p>{{ implode(', ', array_filter([comune_scuola(), now()->format('d/m/Y')])) }}</p>
<p>A: {{ implode(', ', $a) }}@if ($prima)<br>In risposta al protocollo {{ $prima->numero_completo }} del {{ $prima->registrata_il->format('d/m/Y') }}@endif</p>
<p><strong>Oggetto: {{ $oggetto }}</strong></p><div class="testo">{!! $testo !!}</div>
@if ($allegati)<p class="nota">Allegati: {{ implode(', ', $allegati) }}</p>@endif
<p class="nota">Inviato per {{ $casella === 'pec' ? 'posta elettronica certificata' : 'posta elettronica' }}.</p></x-pdf>
