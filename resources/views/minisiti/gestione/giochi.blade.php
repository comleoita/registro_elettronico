<x-layout :titolo="'Giochi di '.$m->nome" :percorso="['Minisiti' => route('gestione-minisiti.index'), $m->nome => route('gestione-minisiti.show', $m)]">
    <x-slot:azioni><button class="btn btn-primary btn-sm" type="button" data-modale="#nuovo-gioco">Nuovo gioco</button></x-slot:azioni>
    <link rel="stylesheet" href="{{ risorsa('css/giochi.css') }}">
    @include('minisiti.gestione.nav')
    <p>I giochi pubblicati si trovano nella pagina "Giochi" del minisito. {{ $m->giornalino() ? 'Si mettono anche nel numero in PDF, dall\'impaginatore. ' : '' }}Ognuno si può stampare con le soluzioni.</p>
    <x-tabella :colonne="['Gioco', 'Stato', 'Ultima modifica', '']" vuoto="Nessun gioco.">
        @foreach ($giochi as $g)<tr>
            <td>@if ($pubblica || $g->stato === 'bozza')<a href="{{ route('gestione-minisiti.giochi.apri', [$m, $g]) }}">{{ $g->titolo }}</a>@else<a href="{{ $g->url }}">{{ $g->titolo }}</a>@endif<br><span class="small text-secondary">{{ $g->nome_tipo }}</span></td>
            <td>{{ $g->stato === 'bozza' ? 'Bozza' : ($g->inLinea() ? 'In linea' : 'Esce il '.$g->pubblicato_il->format('d/m/Y H:i')) }}</td>
            <td>{{ $g->updated_at->format('d/m/Y H:i') }}<br><span class="small text-secondary">{{ $g->redattore?->nominativo }}</span></td>
            <td><div class="d-flex flex-wrap gap-2 justify-content-end">
                <x-azione :url="route('gestione-minisiti.giochi.duplica', [$m, $g])" classe="btn btn-outline-primary btn-xs">Duplica</x-azione>
                @if ($pubblica || ($g->stato === 'bozza' && $g->user_id === auth()->id()))<x-azione :url="route('gestione-minisiti.giochi.elimina', [$m, $g])" metodo="delete" conferma="Eliminare questo gioco? Non si può annullare. Se è già in un numero in PDF, lì resta." classe="btn btn-outline-danger btn-xs">Elimina</x-azione>@endif
            </div></td>
        </tr>@endforeach
    </x-tabella>
    @push('finestre')<x-modale id="nuovo-gioco" titolo="Nuovo gioco" :azione="route('gestione-minisiti.giochi.crea', $m)" salva="Continua" larga>
        <x-campo nome="titolo" etichetta="Titolo" col="col-12" required maxlength="150" />
        <fieldset class="col-12"><legend class="h6">Tipo di gioco</legend><div class="tipi-gioco">
            @foreach (\App\Services\Giornalino\Gioco::TIPI as $k => $t)<label><input type="radio" name="tipo" value="{{ $k }}" @checked(old('tipo', 'cruciverba') === $k)><x-sito.disegno-gioco :tipo="$k" /><strong>{{ $t['nome'] }}</strong><span>{{ $t['spiega'] }}</span></label>@endforeach
        </div></fieldset>
    </x-modale>@endpush
</x-layout>
