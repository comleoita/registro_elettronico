<x-layout titolo="Griglie di valutazione" :percorso="['Classe virtuale' => route('corsi.index')]">
    <x-slot:azioni><a class="btn btn-primary btn-sm" href="{{ route('corsi.griglie.crea') }}">Nuova griglia</a></x-slot:azioni>
    @if ($griglie->isEmpty())<div class="corso-vuoto"><x-icona nome="quadro" classe="icon-primary" /><p>Con una griglia valuti ogni compito con gli stessi criteri. Creane una e sceglila quando assegni il compito.</p></div>@endif
    <ul class="corso-persone">@foreach ($griglie as $g)<li><span><a href="{{ route('corsi.griglie.modifica', $g) }}">{{ $g->nome }}</a><br><small>{{ implode(', ', array_column($g->dati['criteri'], 'nome')) }}</small></span><x-azione :url="route('corsi.griglie.elimina', $g)" metodo="delete" conferma="Eliminare la griglia?" classe="btn btn-link btn-xs">Elimina</x-azione></li>@endforeach</ul>
</x-layout>
