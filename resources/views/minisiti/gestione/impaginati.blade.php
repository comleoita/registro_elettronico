<x-layout :titolo="'Impaginatore di '.$m->nome" :percorso="['Minisiti' => route('gestione-minisiti.index'), $m->nome => route('gestione-minisiti.show', $m)]">
    <x-slot:azioni><button class="btn btn-primary btn-sm" type="button" data-modale="#nuovo-impaginato">Impagina un numero</button></x-slot:azioni>
    @include('minisiti.gestione.nav')
    <p>Qui componi il giornalino da stampare: scegli gli articoli, il registro li impagina e tu sposti e cambi quello che vuoi. Alla fine pubblichi il PDF fra i numeri.</p>
    <x-tabella :colonne="['Numero', 'Pagine', 'Ultima modifica', 'Pubblicato', '']" vuoto="Nessun numero in lavorazione.">
        @foreach ($numeri as $i)<tr>
            <td><a href="{{ route('gestione-minisiti.impaginatore.apri', [$m, $i]) }}">{{ $i->titolo }}</a>@if ($i->data)<br><span class="small text-secondary">{{ $i->data->translatedFormat('j F Y') }}</span>@endif</td>
            <td>{{ count($i->documento['pagine']) }}, {{ strtoupper($i->documento['formato']) }}</td>
            <td>{{ $i->updated_at->format('d/m/Y H:i') }}<br><span class="small text-secondary">{{ $i->redattore?->nominativo }}</span></td>
            <td>@if ($i->contenuto)<a href="{{ route('gestione-minisiti.contenuti.modifica', [$m, $i->contenuto]) }}">{{ $i->pubblicato_il?->format('d/m/Y H:i') }}</a>@else No @endif</td>
            <td><div class="d-flex flex-wrap gap-2 justify-content-end"><a class="btn btn-outline-primary btn-xs" href="{{ route('gestione-minisiti.impaginatore.pdf', [$m, $i]) }}" target="_blank" rel="noopener">PDF<span class="visually-hidden"> di {{ $i->titolo }}, in una nuova scheda</span></a>
                <x-azione :url="route('gestione-minisiti.impaginatore.duplica', [$m, $i])" classe="btn btn-outline-primary btn-xs">Duplica</x-azione>
                <x-azione :url="route('gestione-minisiti.impaginatore.elimina', [$m, $i])" metodo="delete" conferma="Eliminare questa impaginazione? Non si può annullare. Il PDF già pubblicato resta." classe="btn btn-outline-danger btn-xs">Elimina</x-azione></div></td>
        </tr>@endforeach
    </x-tabella>
    @push('finestre')<x-modale id="nuovo-impaginato" titolo="Impagina un numero" :azione="route('gestione-minisiti.impaginatore.crea', $m)" salva="Impagina" larga>
        <x-campo nome="titolo" etichetta="Nome del numero" col="col-md-5" :valore="$proposto" required maxlength="200" /><x-campo nome="data" etichetta="Data" tipo="date" col="col-md-4" :valore="now()->toDateString()" /><x-scelta nome="formato" etichetta="Foglio" col="col-md-3" :opzioni="['a4' => 'A4', 'a3' => 'A3']" valore="a4" />
        <fieldset class="col-12"><legend class="h6">Articoli</legend>
            <p class="small">Il primo apre la copertina: quello in evidenza, altrimenti il primo dell'elenco. Puoi anche non sceglierne e partire da una copertina vuota.</p>
            <div class="scelta-articoli">@forelse ($articoli as $c)<div class="form-check"><input type="checkbox" name="articoli[]" value="{{ $c->id }}" id="art-{{ $c->id }}"><label for="art-{{ $c->id }}">{{ $c->titolo }} <span class="small text-secondary">{{ implode(', ', array_filter([$c->rubrica['nome'] ?? null, $c->firma, $c->in_evidenza ? 'in evidenza' : null, $c->inLinea() ? null : 'bozza'])) }}</span></label></div>@empty<p>Non ci sono ancora articoli.</p>@endforelse</div>
        </fieldset>
    </x-modale>@endpush
</x-layout>
