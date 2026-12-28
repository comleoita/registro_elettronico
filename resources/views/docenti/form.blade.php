<x-layout :titolo="$docente->exists ? 'Modifica '.$docente->nominativo : 'Nuovo docente'" :percorso="['Docenti' => route('docenti.index')]">
    <form method="post" action="{{ $docente->exists ? route('docenti.update', $docente) : route('docenti.store') }}">
        @csrf @if ($docente->exists) @method('put') @endif
        <x-scheda><div class="row">
            <x-campo nome="cognome" etichetta="Cognome" :valore="$docente->cognome" required /><x-campo nome="nome" etichetta="Nome" :valore="$docente->nome" required />
            <x-codice-fiscale :persona="$docente" />
            <x-campo nome="indirizzo" etichetta="Indirizzo di residenza" :valore="$docente->indirizzo" col="col-md-5" /><x-campo nome="cap" etichetta="CAP" :valore="$docente->cap" maxlength="5" col="col-md-2" />
            <x-campo nome="comune" etichetta="Comune" :valore="$docente->comune" col="col-md-3" /><x-campo nome="provincia" etichetta="Prov." :valore="$docente->provincia" maxlength="2" col="col-md-2" />
            <x-campo nome="cellulare" etichetta="Cellulare" tipo="tel" :valore="$docente->cellulare" col="col-md-3" /><x-campo nome="telefono" etichetta="Telefono" tipo="tel" :valore="$docente->telefono" col="col-md-3" /><x-campo nome="email" etichetta="Email" tipo="email" :valore="$docente->email" />
            <x-scelta nome="classe_concorso_id" etichetta="Classe di concorso" :opzioni="$concorso->pluck('etichetta', 'id')" :valore="$docente->classe_concorso_id" vuoto="Non indicata" col="col-12" />
            <x-area nome="note" etichetta="Note" :valore="$docente->note" />
            <x-spunta nome="tempo_determinato" etichetta="A tempo determinato" :valore="old('tempo_determinato', $docente->tempo_determinato)" />
            <x-spunta nome="attivo" etichetta="Attivo" :valore="old('attivo', $docente->attivo)" />
        </div><p class="small text-secondary">Il docente a tempo determinato accede al registro solo nelle date di un contratto: dopo il salvataggio inseriscilo nella sua scheda.</p>
        <button class="btn btn-primary">Salva</button></x-scheda>
    </form>
</x-layout>
