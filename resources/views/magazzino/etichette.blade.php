<x-layout titolo="Etichette" :percorso="['Magazzino' => route('magazzino.index'), 'Beni della scuola' => route('magazzino.beni.index')]">
    @if ($beni->isEmpty())<p>Nessun bene: registra prima i beni, poi stampa le etichette.</p>@else
    <x-scheda :titolo="$beni->count() === 1 ? 'Una etichetta' : $beni->count().' etichette'">
        <p>{{ $beni->take(8)->map(fn ($b) => $b->codice.' '.$b->nome)->join(', ') }}{{ $beni->count() > 8 ? ' e altri '.($beni->count() - 8) : '' }}.</p>
        <form action="{{ route('magazzino.etichette.pdf') }}">
            @foreach ($parametri as $k => $v)@foreach ((array) $v as $x)@if (is_scalar($x))<input type="hidden" name="{{ $k }}{{ is_array($v) ? '[]' : '' }}" value="{{ $x }}">@endif @endforeach @endforeach
            <div class="row"><x-scelta nome="formato" etichetta="Foglio di etichette A4" :opzioni="$formati" valore="24" /><x-campo nome="inizio" etichetta="Prima etichetta libera" tipo="number" min="1" :max="$massimo" step="1" valore="1" aiuto="Per usare un foglio già cominciato. Si conta da sinistra a destra, dall'alto in basso." /></div>
            <button class="btn btn-primary">Scarica il PDF</button>
        </form>
    </x-scheda>
    <p class="small text-secondary">Stampa al 100%, senza "adatta alla pagina". Il codice apre la scheda del bene su {{ config('app.url') }}, solo a chi ha il permesso.</p>@endif
</x-layout>
