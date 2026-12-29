<x-layout titolo="Ritiro degli alunni">
    @if ($attesa->isNotEmpty())
        <x-scheda titolo="Deleghe da approvare"><x-tabella :colonne="['Alunno', 'Persona', 'Documento', 'Periodo', 'Chiesta da', '']">
            @foreach ($attesa as $d)<tr><td>{{ $d->alunno->nominativo }}<br><small class="text-secondary">{{ $d->alunno->classe?->nome }}</small></td><td><strong>{{ $d->nominativo }}</strong><br><small class="text-secondary">{{ $d->legame }} {{ $d->telefono }}</small></td><td>{{ $d->documento }}</td><td>@giorno($d->dal) - @giorno($d->al)</td><td>{{ $d->richiedente?->nominativo }}</td>
                <td class="text-end text-nowrap"><x-azione :url="route('ritiro.decidi', $d)" metodo="put" :dati="['esito' => 'attiva']" classe="btn btn-primary btn-xs" :aria-label="'Approva la delega a '.$d->nominativo">Approva</x-azione>
                    <button type="button" class="btn btn-outline-danger btn-xs" data-modale="#modale-respingi" data-dati="{{ json_encode(['azione' => route('ritiro.decidi', $d), 'titolo' => 'Delega a '.$d->nominativo]) }}" aria-label="Non approvare la delega a {{ $d->nominativo }}">Non approvare</button></td></tr>@endforeach
        </x-tabella></x-scheda>
        <x-modale id="modale-respingi" titolo="Delega" :azione="route('ritiro.index')" metodo="put" salva="Non approvare"><input type="hidden" name="esito" value="respinta"><x-area nome="motivo" etichetta="Motivo, lo legge la famiglia" maxlength="300" required /></x-modale>
    @endif
    <form method="get" class="row"><x-scelta nome="classe" etichetta="Classe" :opzioni="$classi->pluck('nome', 'id')" :valore="$classe->id" col="col-md-4" data-invia /></form>
    <p>Chiedi il documento a chi non conosci e confrontalo con quello indicato.</p>
    <x-tabella :colonne="array_merge(['Alunno', 'Genitori e tutori', 'Persone delegate'], $gestione ? [''] : [])" vuoto="Nessun alunno in questa classe.">
        @foreach ($alunni as $a)
            <tr><td><strong>{{ $a->nominativo }}</strong><br><small>{{ $a->uscita_autonoma ? 'Può uscire da solo' : 'Non può uscire da solo' }}</small>@if ($a->avviso_ritiro)<div class="alert alert-danger py-2 my-2 testo-libero">{{ $a->avviso_ritiro }}</div>@endif</td>
                <td>@foreach ($a->genitori as $g)<div>{{ $g->nominativo }} <small class="text-secondary">{{ etichetta('parentele', $g->pivot->parentela) }} {{ $g->cellulare ?: $g->telefono }}</small></div>@endforeach</td>
                <td>@foreach ($a->delegheRitiro as $d)<div class="mb-2"><strong>{{ $d->nominativo }}</strong>, {{ $d->legame }}<br><small>{{ $d->documento }}{{ $d->telefono ? ' - '.$d->telefono : '' }}. Fino al @giorno($d->al)@if ($d->stato !== 'attiva' || $d->dal->isFuture()). {{ $d->nome_stato }}@endif</small>
                    @if ($gestione)<x-azione :url="route('ritiro.revoca', $d)" metodo="delete" :conferma="'Revocare la delega a '.$d->nominativo.'?'" classe="btn btn-link btn-xs" :aria-label="'Revoca la delega a '.$d->nominativo">Revoca</x-azione>@endif</div>@endforeach</td>
                @if ($gestione)<td class="text-end text-nowrap"><button type="button" class="btn btn-outline-primary btn-xs" data-modale="#modale-delega" data-dati="{{ json_encode(['azione' => route('ritiro.store', $a), 'titolo' => 'Delega per '.$a->nominativo]) }}" aria-label="Aggiungi una delega per {{ $a->nominativo }}">Delega</button>
                    <button type="button" class="btn btn-outline-primary btn-xs" data-modale="#modale-uscita" data-dati="{{ json_encode(['azione' => route('ritiro.alunno', $a), 'titolo' => 'Uscita di '.$a->nominativo, 'campi' => ['uscita_autonoma' => $a->uscita_autonoma, 'avviso_ritiro' => (string) $a->avviso_ritiro]]) }}" aria-label="Uscita e avvertenze di {{ $a->nominativo }}">Uscita</button></td>@endif</tr>
        @endforeach
    </x-tabella>
    @if ($gestione && $alunni->isNotEmpty())
        <x-modale id="modale-delega" titolo="Delega" :azione="route('ritiro.store', $alunni->first())" larga><p class="col-12">La delega scritta dalla segreteria vale subito: tieni agli atti il modulo firmato dal genitore.</p>@include('ritiro.campi')</x-modale>
        <x-modale id="modale-uscita" titolo="Uscita" :azione="route('ritiro.alunno', $alunni->first())" metodo="put"><x-spunta nome="uscita_autonoma" etichetta="Può uscire da solo, con l'autorizzazione dei genitori" col="col-12" /><x-area nome="avviso_ritiro" etichetta="Avvertenza per chi è all'uscita" maxlength="500" aiuto="Per esempio: non consegnare a una certa persona. La leggono i docenti della classe e i collaboratori scolastici, non la famiglia. Non scrivere altri dettagli." /></x-modale>
    @endif
</x-layout>
