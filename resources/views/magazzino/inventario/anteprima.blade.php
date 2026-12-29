@use('App\Models\Inventario\Registro')
@use('App\Services\Magazzino')
<x-layout titolo="Anteprima del riporto" :percorso="['Magazzino' => route('magazzino.index'), 'Inventario' => route('magazzino.inventario.index'), 'Riporta un inventario' => route('magazzino.inventario.riporto')]">
    <p>{{ Registro::CATEGORIE[$categoria] }}{{ $concedente ? " di $concedente" : '' }}: {{ count($righe) }} righe.</p>
    @if ($errate)
        <div class="alert alert-danger">{{ count($errate) === 1 ? 'Una riga ha un errore' : count($errate).' righe hanno errori' }}: correggi il file e caricalo di nuovo. Non è stato riportato nulla.</div>
        <x-tabella :colonne="['Riga del file', 'Descrizione', 'Errori']">@foreach (array_slice($errate, 0, 200) as $r)<tr><td>{{ $r['riga'] }}</td><td>{{ $r['bene']['nome'] }}</td><td>{{ implode('; ', $r['errori']) }}</td></tr>@endforeach</x-tabella>
        <a class="btn btn-primary btn-sm" href="{{ route('magazzino.inventario.riporto') }}">Carica di nuovo</a>
    @else
        <x-tabella :colonne="['N.', 'Descrizione', 'Quantità', 'Valore']">@foreach (array_slice($righe, 0, 50) as $r)<tr><td>{{ $r['bene']['numero_inventario'] }}</td><td>{{ $r['bene']['nome'] }}</td><td>{{ $r['bene']['quantita'] }}</td><td>{{ Magazzino::euro($r['bene']['valore']) }}</td></tr>@endforeach</x-tabella>
        @if (count($righe) > 50)<p class="small text-secondary">Sono mostrate le prime 50 righe.</p>@endif
        <x-azione :url="route('magazzino.inventario.riporto.conferma')" :dati="['chiave' => $chiave]" classe="btn btn-primary btn-sm">Riporta nell'inventario</x-azione>
    @endif
</x-layout>
