<x-layout titolo="Da correggere" :percorso="['Classe virtuale' => route('corsi.index')]">
    @if ($elementi->isEmpty())<div class="corso-vuoto"><x-icona nome="compiti" classe="icon-primary" /><p>Nessun lavoro da correggere.</p></div>
    @else<ul class="corso-righe">@foreach ($elementi as $e)@include('corsi.riga', ['e' => $e, 'conCorso' => true])@endforeach</ul>@endif
</x-layout>
