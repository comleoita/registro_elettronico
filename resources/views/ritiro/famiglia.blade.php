<x-layout titolo="Ritiro degli alunni">
    <p>Oltre ai genitori, all'uscita possono venire le persone maggiorenni che indichi qui. La delega vale quando la segreteria la approva. Chi ritira porta con sé il documento.</p>
    @foreach ($figli as $a)
        <x-scheda :titolo="$a->nominativo.' - '.$a->classe->nome">
            <p>Uscita da solo: <strong>{{ $a->uscita_autonoma ? 'autorizzata' : 'non autorizzata' }}</strong>. Per cambiarla rivolgiti alla segreteria.</p>
            <x-tabella :colonne="['Persona', 'Documento', 'Periodo', 'Stato', '']" vuoto="Nessuna persona delegata.">
                @foreach ($a->delegheRitiro as $d)<tr><td><strong>{{ $d->nominativo }}</strong><br><small class="text-secondary">{{ $d->legame }}</small></td><td>{{ $d->documento }}</td><td>@giorno($d->dal) - @giorno($d->al)</td><td>{{ $d->nome_stato }}@if ($d->motivo)<br><small>{{ $d->motivo }}</small>@endif</td>
                    <td class="text-end">@if ($d->stato !== 'respinta')<x-azione :url="route('ritiro.revoca', $d)" metodo="delete" :conferma="'Revocare la delega a '.$d->nominativo.'? Da subito non potrà più ritirare '.$a->nome.'.'" classe="btn btn-outline-danger btn-xs">Revoca</x-azione>@endif</td></tr>@endforeach
            </x-tabella>
            <button type="button" class="btn btn-primary btn-sm" data-modale="#modale-delega" data-dati="{{ json_encode(['azione' => route('ritiro.store', $a), 'titolo' => 'Nuova delega per '.$a->nome]) }}">Aggiungi una persona</button>
        </x-scheda>
    @endforeach
    <x-modale id="modale-delega" titolo="Nuova delega" :azione="route('ritiro.store', $figli->first())" salva="Invia" larga>@include('ritiro.campi')</x-modale>
</x-layout>
