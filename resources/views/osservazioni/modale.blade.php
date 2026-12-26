{{-- Inserimento veloce: richiede $classe e, per la scelta dello studente, $alunni. --}}
<x-modale id="modale-osservazione" titolo="Nuova osservazione" :azione="route('osservazioni.store')">
    <input type="hidden" name="classe_id" value="{{ $classe->id }}">
    @include('osservazioni.campi')
</x-modale>
