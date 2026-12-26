<x-layout titolo="Documenti del registro" :percorso="['Protocollo' => route('protocollo.index'), 'Impostazioni' => route('protocollo.impostazioni.index')]">
    <p>Scegli per ogni documento se prende il numero da solo o se decide la segreteria. La scelta vale da ora in poi.</p>
    <x-tabella :colonne="['Documento', 'Protocollo', 'Titolario', '']">
        @foreach ($regole as $tipo => $r)
            @php($t = config("protocollo.tipi.$tipo"))
            <tr><td><strong>{{ $t['nome'] }}</strong><br><small class="text-secondary">{{ \Illuminate\Support\Str::ucfirst($t['quando']) }}, {{ mb_strtolower(config('protocollo.versi')[$t['verso']]) }}{{ $r->riservata ? ', riservato' : '' }}</small></td><td>{{ config('protocollo.modi')[$r->modo] }}</td><td>{{ $r->voce?->etichetta ?? 'Secondo il documento' }}</td>
                <td class="text-end"><button type="button" class="btn btn-outline-primary btn-xs" data-modale="#modale-regola" data-dati="{{ json_encode(['azione' => route('protocollo.impostazioni.regola', $tipo), 'titolo' => $t['nome'], 'campi' => ['modo' => $r->modo, 'voce_id' => $r->voce_id, 'fascicola' => $r->fascicola, 'riservata' => $r->riservata]]) }}">Modifica</button> <x-azione :url="route('protocollo.impostazioni.recupera', $tipo)" conferma="Mettere fra i documenti da protocollare quelli di quest'anno che non hanno ancora un numero?" classe="btn btn-link btn-xs">Recupera quelli già fatti</x-azione></td></tr>
        @endforeach
    </x-tabella>
    <x-modale id="modale-regola" titolo="Regola" azione="" metodo="put"><x-scelta nome="modo" etichetta="Prende il numero" :opzioni="config('protocollo.modi')" col="col-12" /><x-scelta nome="voce_id" etichetta="Titolario" :opzioni="$voci" vuoto="Secondo il documento" col="col-12" /><x-spunta nome="fascicola" etichetta="Mettilo nel suo fascicolo (studente, docente, classe o serie)" col="col-12" /><x-spunta nome="riservata" etichetta="Riservato" col="col-12" /></x-modale>
</x-layout>
