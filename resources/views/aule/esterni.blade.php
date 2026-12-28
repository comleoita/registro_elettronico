<x-layout titolo="Che cosa vedono gli esterni" :percorso="['Aule e spazi' => route('aule.index')]">
    <link rel="stylesheet" href="{{ risorsa('css/aule.css') }}">
    <x-slot:azioni><a class="btn btn-outline-primary btn-sm" href="{{ route('aule.dove') }}">Dove si trova</a></x-slot:azioni>
    <p>Chi non ha accesso al registro vede solo le aule segnate qui, con piano, posti ed eventi pubblici. Uffici, locali tecnici e classi non si vedono mai.</p>
    @php($puo = auth()->user()->dirigenza())
    <form method="post" action="{{ route('aule.esterni.salva') }}">@csrf @method('put')<fieldset @disabled(! $puo)>
        <x-scheda><x-spunta nome="mostra" etichetta="Mostra &quot;Dove si trova&quot; agli esterni" :valore="$mostra" col="" /></x-scheda>
        <x-tabella :colonne="$luoghi->isEmpty() ? ['Aula', 'Visibile agli esterni'] : ['Aula', 'Visibile agli esterni', 'Luogo del sito, per gli eventi']" vuoto="Non ci sono aule.">@foreach ($aule as $a)<tr><th scope="row">{{ $a->nome }}@unless ($a->spazio)<br><small class="fw-normal">Non ancora disegnata</small>@endunless</th>
            <td><div class="form-check m-0"><input type="checkbox" id="pub-{{ $a->id }}" name="pubblica[{{ $a->id }}]" value="1" @checked($a->pubblica)><label for="pub-{{ $a->id }}">Visibile<span class="visually-hidden"> {{ $a->nome }}</span></label></div></td>
            @if ($luoghi->isNotEmpty())<td><label class="visually-hidden" for="luogo-{{ $a->id }}">Luogo del sito per {{ $a->nome }}</label><select class="form-select" id="luogo-{{ $a->id }}" name="luogo[{{ $a->id }}]"><option value="">{{ $luoghi->contains($a->nome) ? 'Quello con lo stesso nome' : 'Nessuno' }}</option>@foreach ($luoghi as $id => $n)<option value="{{ $id }}" @selected($id === $a->luogo_id)>{{ $n }}</option>@endforeach</select></td>@endif</tr>@endforeach</x-tabella>
        @if ($puo)<button class="btn btn-primary btn-sm">Salva</button>@else<p>Le scelte spettano alla dirigenza.</p>@endif
    </fieldset></form>
</x-layout>
