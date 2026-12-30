<x-layout titolo="Gare in busta chiusa" :percorso="['Protocollo' => route('protocollo.index')]">
    @forelse ($gare as $nome => $buste)
        @php($chiuse = $buste->filter(fn ($b) => ! $b->aperta_il && ! $b->registrazione->annullata_il))
        @php($scade = $buste->max('scade_il'))
        <x-scheda :titolo="$nome">@if ($apre && $chiuse->isNotEmpty() && $scade <= now())<x-slot:azioni><button type="button" class="btn btn-primary btn-xs" data-modale="#modale-apri" data-dati="{{ json_encode(['campi' => ['gara' => $nome], 'titolo' => 'Apri le buste: '.$nome]) }}">Apri le buste</button></x-slot:azioni> @endif
            <p class="small text-secondary">Offerte entro il {{ $scade->format('d/m/Y H:i') }}{{ $chiuse->isNotEmpty() && $scade > now() ? ': fino ad allora le buste restano chiuse' : '' }}.</p>
            <x-tabella :colonne="['Protocollo', 'Offerta di', 'Arrivata', 'Busta']">@foreach ($buste as $b)
                <tr><td><a href="{{ route('protocollo.show', $b->registrazione) }}">{{ $b->registrazione->numero_completo }}</a></td><td>{{ $b->registrazione->vede(auth()->user()) ? $b->registrazione->controparte : 'Riservato' }}</td>
                    <td>{{ ($b->registrazione->arrivata_il ?? $b->registrazione->registrata_il)->format('d/m/Y H:i') }}@if ($b->tardiva())<strong class="d-block small text-danger">Fuori termine</strong>@endif</td>
                    <td>{{ $b->registrazione->annullata_il ? 'Protocollo annullato' : ($b->aperta_il ? 'Aperta il '.$b->aperta_il->format('d/m/Y H:i') : 'Chiusa') }}@if ($b->presenti)<small class="d-block">Presenti: {{ $b->presenti }}</small>@endif</td></tr>
            @endforeach</x-tabella></x-scheda>
    @empty
        <x-scheda><p class="mb-0">Nessuna gara. Quando arriva un'offerta, protocollala indicando la gara in "Altri dati".</p></x-scheda>
    @endforelse
    <p class="small text-secondary">Le gare che la legge vuole su una piattaforma certificata si svolgono lì: qui si custodiscono le offerte arrivate alla scuola in altro modo.</p>
    <x-modale id="modale-apri" titolo="Apri le buste" :azione="route('protocollo.gare.apri')" salva="Apri tutte le buste"><input type="hidden" name="gara"><x-area nome="presenti" etichetta="Chi è presente" maxlength="500" required aiuto="Commissione, testimoni, rappresentanti delle ditte. Data, ora e presenti non si potranno cambiare." /></x-modale>
</x-layout>
