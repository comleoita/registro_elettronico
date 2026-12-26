<x-scheda :titolo="'Da giustificare ('.$daGiustificare->count().')'">
    <x-tabella :colonne="['Studente', 'Data', 'Evento', 'Giustificazione']" vuoto="Nessun evento da giustificare.">
        @foreach ($daGiustificare as $e)<tr><td>{{ $e->alunno->nominativo }}</td><td>@giorno($e->data)</td><td>{{ etichetta('tipi_presenza', $e->tipo) }}{{ $e->ora ? " ({$e->ora}ª ora)" : '' }}</td>
            <td>@if ($scrive || $u->segreteria())<form method="post" action="{{ route('registro.giustifica', $e) }}" class="d-flex flex-wrap align-items-center gap-2">@csrf<input class="form-control" style="max-width:16rem" name="motivazione" aria-label="Motivazione" placeholder="Motivazione" required>
                @if ($u->gestione() || $u->coordina($classe))<div class="form-check"><input type="checkbox" id="der-{{ $e->id }}" name="deroga" value="1"><label for="der-{{ $e->id }}">In deroga</label></div>@endif<button class="btn btn-outline-primary btn-xs">Giustifica</button></form>@endif</td></tr>@endforeach
    </x-tabella>
</x-scheda>
