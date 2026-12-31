@use('App\Models\Scioperi\Servizio')
<x-scheda titolo="Servizi da garantire">
    <p>Servono solo in alcuni casi, per esempio scrutini finali ed esami, secondo il protocollo d'intesa della scuola. Prima i volontari, poi a rotazione. I nomi vanno comunicati almeno 5 giorni prima, cioè entro il {{ $s->data->copy()->subDays(5)->format('d/m/Y') }}.</p>
    <x-tabella :colonne="['Persona', 'Servizio', 'Richiesta di sostituzione', '']" vuoto="Nessuna persona scelta.">
        @foreach ($servizi as $x)<tr><td>{{ $x->user->nominativo }}</td><td>{{ $x->servizio }}</td>
            <td>@if ($x->esito){{ $x->esito === 'accolta' ? 'Accolta' : 'Non possibile' }}@elseif ($x->sostituzione_chiesta_il)Chiesta il {{ $x->sostituzione_chiesta_il->format('d/m/Y H:i') }}@if ($s->attivo())<br><x-azione :url="route('scioperi.servizi.decidi', [$s, $x])" metodo="put" :dati="['si' => 1]">Accogli</x-azione> <x-azione :url="route('scioperi.servizi.decidi', [$s, $x])" metodo="put" :dati="['si' => 0]">Non è possibile</x-azione>@endif @else - @endif</td>
            <td>@if ($s->attivo())<x-azione :url="route('scioperi.servizi.destroy', [$s, $x])" metodo="delete" conferma="Togliere questa persona dai servizi da garantire?" classe="btn btn-link btn-xs">Togli</x-azione>@endif</td></tr>@endforeach
    </x-tabella>
    @if ($s->attivo())<form method="post" action="{{ route('scioperi.servizi.store', $s) }}" class="row align-items-end mt-3">@csrf
        <x-scelta nome="user_id" etichetta="Persona" :opzioni="$persone->pluck('nominativo', 'id')" vuoto="Scegli" col="col-md-4" required /><x-campo nome="servizio" etichetta="Servizio" list="servizi-tipo" maxlength="150" col="col-md-5" required /><datalist id="servizi-tipo">@foreach (Servizio::TIPI as $t)<option value="{{ $t }}">@endforeach</datalist>
        <div class="col-md-3 mb-4"><button class="btn btn-primary btn-sm">Aggiungi e avvisa</button></div></form>@endif
</x-scheda>
