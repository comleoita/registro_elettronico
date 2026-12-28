@use('App\Models\Assemblea')
<x-layout titolo="Assemblee degli studenti">
    <x-slot:azioni>@can('dirigenza')<button type="button" class="btn btn-outline-primary btn-sm" data-modale="#modale-preavviso">Preavviso</button>@endcan @if ($chiede)<a class="btn btn-primary btn-sm" href="{{ route('moduli.assemblee.create') }}">Chiedi un'assemblea</a>@endif</x-slot:azioni>
    @foreach (array_filter(['In attesa di approvazione' => $attesa, 'Calendario' => $altre], fn ($x, $k) => $k === 'Calendario' || $x->isNotEmpty(), ARRAY_FILTER_USE_BOTH) as $titolo => $elenco)
        <x-scheda :titolo="$titolo"><x-tabella :colonne="['Assemblea', 'Giorno', 'Ore', 'Chiesta da', 'Stato']" vuoto="Nessuna assemblea quest'anno.">
            @foreach ($elenco as $a)<tr><td><a href="{{ route('moduli.assemblee.show', $a) }}">{{ $a->titolo }}{{ $a->classe ? ', '.$a->classe->nome : '' }}</a></td><td>@giorno($a->data)</td><td>{{ $a->orario }}</td><td>{{ $a->autore->nominativo }}</td><td><span class="stato stato-{{ $a->stato }}">{{ Assemblea::STATI[$a->stato] }}</span></td></tr>@endforeach
        </x-tabella>@if ($elenco === $altre){{ $altre->links('pagine') }}@endif</x-scheda>
    @endforeach
    @can('dirigenza')<x-modale id="modale-preavviso" titolo="Preavviso per le assemblee" :azione="route('moduli.assemblee.regole')" metodo="put"><x-campo nome="preavviso" etichetta="Giorni di preavviso" tipo="number" min="0" max="60" :valore="\App\Services\Assemblee::preavviso()" col="col-12" aiuto="Lo stabilisce il regolamento della scuola." /></x-modale>@endcan
</x-layout>
