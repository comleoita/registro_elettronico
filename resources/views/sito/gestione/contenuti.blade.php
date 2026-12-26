@php($tipi = config('sito.tipi'))
<x-layout :titolo="$tutto ? 'Contenuti del sito' : 'Le tue pagine del sito'" :percorso="$tutto ? ['Sito web' => route('gestione-sito.index')] : []">
    <x-slot:azioni>
        @if ($tutto)<div class="dropdown"><button class="btn btn-primary btn-sm dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false">Aggiungi <x-icona nome="expand" classe="icon-xs icon-white" /></button><div class="dropdown-menu dropdown-menu-end"><div class="link-list-wrapper"><ul class="link-list">@foreach ($tipi as $k => $t)<li><a class="dropdown-item list-item" href="{{ route('gestione-sito.contenuti.nuovo', $k) }}"><span>{{ $t['nome'] }}</span></a></li>@endforeach</ul></div></div></div>
        @else<a class="btn btn-primary btn-sm" href="{{ route('gestione-sito.contenuti.nuovo', 'pagina') }}">Proponi una pagina</a>@endif
    </x-slot:azioni>
    @include('sito.gestione.nav')
    <form class="row align-items-end">
        <x-campo nome="q" etichetta="Cerca" :valore="$q" col="col-md-4" />
        @if ($tutto)<x-scelta nome="tipo" etichetta="Tipo" :opzioni="collect($tipi)->map(fn ($t) => $t['plurale'])->all()" :valore="$tipo" vuoto="Tutti" col="col-md-3" data-invia />@endif
        <x-scelta nome="stato" etichetta="Stato" :opzioni="config('sito.stati') + ['scaduti' => 'Scaduti'] + ($tutto ? ['cestino' => 'Cestino'] : [])" :valore="$stato" vuoto="Tutti" col="col-md-3" data-invia />
        <div class="col-md-2 mb-5"><button class="btn btn-primary btn-sm">Cerca</button></div>
    </form>
    <x-tabella :colonne="['Titolo', 'Tipo', 'Stato', 'Modificato', '']" vuoto="Nessun contenuto.">
        @foreach ($contenuti as $c)
            <tr>
                <td><a href="{{ route('gestione-sito.contenuti.modifica', $c) }}"><strong>{{ $c->titolo }}</strong></a>@if ($c->genitore)<br><span class="small text-secondary">in {{ $c->genitore->titolo }}</span>@endif</td>
                <td>{{ $c->tipo('nome') }}@if ($c->categoria)<br><span class="small text-secondary">{{ $c->categoria }}</span>@endif</td>
                <td>{{ $c->trashed() ? 'Nel cestino' : (($c->scaduto() ? 'Scaduto' : ($c->stato === 'pubblicato' && ! $c->inLinea() ? 'Programmato' : config('sito.stati')[$c->stato]))) }}@if ($c->visibilita !== 'tutti')<br><span class="small text-secondary">{{ config('sito.visibilita')[$c->visibilita] }}</span>@endif</td>
                <td class="small">{{ $c->updated_at->format('d/m/Y H:i') }}<br>{{ $c->autore?->nominativo }}</td>
                <td class="text-end">
                    @if ($c->trashed())
                        <x-azione :url="route('gestione-sito.contenuti.ripristina', $c)">Ripristina</x-azione>
                        <x-azione :url="route('gestione-sito.contenuti.distruggi', $c)" metodo="delete" conferma="Eliminare per sempre il contenuto e i suoi file? Non si può annullare." classe="btn btn-outline-danger btn-xs">Elimina per sempre</x-azione>
                    @else
                        <a class="btn btn-outline-primary btn-xs" href="{{ $c->url }}">Vedi</a>
                    @endif
                </td>
            </tr>
        @endforeach
    </x-tabella>{{ $contenuti->links('pagine') }}
</x-layout>
