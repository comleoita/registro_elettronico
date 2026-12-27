<x-corso :corso="$corso" scheda="compiti" :gestisce="$gestisce">
    @if ($attivi->isEmpty() && $passati->isEmpty())<div class="corso-vuoto"><x-icona nome="compiti" classe="icon-primary" /><p>Non ci sono ancora compiti o quiz.</p></div>@endif
    @if ($attivi->isNotEmpty())<section class="corso-gruppo"><h2 class="h5">In corso</h2><ul class="corso-righe">@foreach ($attivi as $e)@include('corsi.riga', ['e' => $e])@endforeach</ul></section>@endif
    @if ($passati->isNotEmpty())<section class="corso-gruppo"><h2 class="h5">Scaduti</h2><ul class="corso-righe">@foreach ($passati as $e)@include('corsi.riga', ['e' => $e])@endforeach</ul></section>@endif
</x-corso>
