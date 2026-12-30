<x-layout titolo="Colloqui con le famiglie">
    <x-pannello titolo="Nuova disponibilità" :aperto="$disponibilita->isEmpty()"><form method="post" action="{{ route('colloqui.store') }}">@csrf<div class="row">
        <x-campo nome="data" etichetta="Data" tipo="date" col="col-md-3" required /><x-campo nome="inizio" etichetta="Dalle" tipo="time" col="col-md-2" required /><x-campo nome="fine" etichetta="Alle" tipo="time" col="col-md-2" required /><x-campo nome="posti" etichetta="Colloqui" tipo="number" min="1" max="20" valore="4" col="col-md-2" required /><x-campo nome="ripeti" etichetta="Ripeti per settimane" tipo="number" min="1" max="20" valore="1" col="col-md-3" required />
        <x-scelta nome="modalita" etichetta="Modalità" :opzioni="['presenza' => 'In presenza', 'distanza' => 'A distanza']" col="col-md-3" /><x-campo nome="luogo" etichetta="Aula o link" col="col-md-4" /><x-campo nome="note" etichetta="Avviso per le famiglie" col="col-md-5" />
    </div><button class="btn btn-primary btn-sm">Inserisci</button></form></x-pannello>
    @foreach ($disponibilita as $d)
        <x-scheda :titolo="ucfirst($d->data->translatedFormat('l j F')).', '.$d->inizio.'-'.$d->fine"><x-slot:azioni>@if ($d->data->gte(today()))<button type="button" class="btn btn-outline-primary btn-xs" data-modale="#modale-disponibilita" data-dati="{{ json_encode(['azione' => route('colloqui.update', $d), 'titolo' => 'Modifica il '.$d->data->format('d/m/Y'), 'campi' => ['inizio' => substr($d->inizio, 0, 5), 'fine' => substr($d->fine, 0, 5), 'posti' => (int) $d->posti, 'modalita' => $d->modalita, 'luogo' => $d->luogo, 'note' => $d->note]]) }}">Modifica</button> @endif<x-azione :url="route('colloqui.destroy', $d)" metodo="delete" conferma="Confermi?" classe="btn btn-link btn-xs">{{ $d->prenotazioni->isEmpty() ? 'Elimina' : ($d->attiva ? 'Sospendi' : 'Riattiva') }}</x-azione></x-slot:azioni>
            <p>{{ $d->modalita === 'presenza' ? 'In presenza' : 'A distanza' }} {{ $d->luogo }}. {{ $d->posti ? "Prenotati {$d->prenotazioni->count()} su {$d->posti}." : "Chiuso a nuove prenotazioni. Prenotati: {$d->prenotazioni->count()}." }}{{ $d->attiva ? '' : ' Sospeso.' }}</p>
            @if ($d->prenotazioni->isNotEmpty())<x-tabella :colonne="['Prenotato da', 'Studente', 'Messaggio', 'Esito']">@foreach ($d->prenotazioni as $p)<tr><td>{{ $p->genitore?->nominativo ?? 'Lo studente, maggiorenne' }}</td><td>{{ $p->alunno->nominativo }} {{ $p->alunno->classe?->nome }}</td><td>{{ $p->messaggio }}</td><td><form method="post" action="{{ route('colloqui.esito', $p) }}" class="d-flex gap-2">@csrf @method('put')<input class="form-control" name="esito" value="{{ $p->esito }}" aria-label="Esito"><button class="btn btn-outline-primary btn-xs">Salva</button></form></td></tr>@endforeach</x-tabella>@endif
        </x-scheda>
    @endforeach
    @if ($disponibilita->contains(fn ($d) => $d->data->gte(today())))
        <x-modale id="modale-disponibilita" titolo="Modifica disponibilità" :azione="route('colloqui.index')" metodo="put">
            <x-campo nome="inizio" etichetta="Dalle" tipo="time" col="col-6" required /><x-campo nome="fine" etichetta="Alle" tipo="time" col="col-6" required />
            <x-campo nome="posti" etichetta="Colloqui" tipo="number" min="0" max="20" col="col-6" aiuto="Zero chiude il giorno: chi ha già prenotato resta." required /><x-scelta nome="modalita" etichetta="Modalità" :opzioni="['presenza' => 'In presenza', 'distanza' => 'A distanza']" col="col-6" />
            <x-campo nome="luogo" etichetta="Aula o link" col="col-12" maxlength="255" /><x-campo nome="note" etichetta="Avviso per le famiglie" col="col-12" maxlength="255" />
        </x-modale>
    @endif
</x-layout>
