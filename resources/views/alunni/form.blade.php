<x-layout :titolo="$alunno->exists ? 'Modifica '.$alunno->nominativo : 'Nuovo studente'" :percorso="['Studenti' => route('alunni.index')]">
    <form method="post" action="{{ $alunno->exists ? route('alunni.update', $alunno) : route('alunni.store') }}">
        @csrf @if ($alunno->exists) @method('put') @endif
        <x-scheda titolo="Dati anagrafici"><div class="row">
            <x-campo nome="cognome" etichetta="Cognome" :valore="$alunno->cognome" required />
            <x-campo nome="nome" etichetta="Nome" :valore="$alunno->nome" required />
            <x-campo nome="codice_fiscale" etichetta="Codice fiscale" :valore="$alunno->codice_fiscale" maxlength="16" col="col-md-4" />
            <x-campo nome="matricola" etichetta="Matricola" :valore="$alunno->matricola" col="col-md-4" />
            <x-scelta nome="sesso" etichetta="Sesso" :opzioni="['F' => 'Femmina', 'M' => 'Maschio']" :valore="$alunno->sesso" vuoto="Non indicato" col="col-md-4" />
            <x-campo nome="data_nascita" etichetta="Data di nascita" tipo="date" :valore="$alunno->data_nascita" col="col-md-3" />
            <x-campo nome="luogo_nascita" etichetta="Luogo di nascita" :valore="$alunno->luogo_nascita" col="col-md-4" />
            <x-campo nome="provincia_nascita" etichetta="Prov." :valore="$alunno->provincia_nascita" maxlength="2" col="col-md-2" />
            <x-campo nome="cittadinanza" etichetta="Cittadinanza" :valore="$alunno->cittadinanza" col="col-md-3" />
        </div></x-scheda>
        <x-scheda titolo="Residenza e recapiti"><div class="row">
            <x-campo nome="indirizzo" etichetta="Indirizzo" :valore="$alunno->indirizzo" col="col-md-5" />
            <x-campo nome="cap" etichetta="CAP" :valore="$alunno->cap" maxlength="5" col="col-md-2" />
            <x-campo nome="comune" etichetta="Comune" :valore="$alunno->comune" col="col-md-3" />
            <x-campo nome="provincia" etichetta="Prov." :valore="$alunno->provincia" maxlength="2" col="col-md-2" />
            <x-campo nome="email" etichetta="Email" tipo="email" :valore="$alunno->email" />
            <x-campo nome="telefono" etichetta="Telefono" :valore="$alunno->telefono" />
        </div></x-scheda>
        <x-scheda titolo="Dati scolastici"><div class="row">
            @if (! $alunno->exists)<x-scelta nome="classe_id" etichetta="Classe" :opzioni="\App\Models\GruppoClasse::opzioni($classi)" vuoto="Da assegnare" />@endif
            <x-scelta nome="bes" etichetta="Bisogni educativi speciali" :opzioni="config('registro.bes')" :valore="$alunno->bes" vuoto="Nessuno" aiuto="Visibile solo a dirigenza, segreteria e Consiglio di classe." />
            <x-scelta nome="religione" etichetta="Ora di religione" :opzioni="config('registro.religione')" :valore="$alunno->religione ?? 'avvale'" aiuto="Entra dopo o esce prima solo quando religione è la prima o l'ultima ora." />
            <x-spunta nome="uscita_autonoma" etichetta="Autorizzato all'uscita autonoma" :valore="old('uscita_autonoma', $alunno->uscita_autonoma)" />
            <div class="mt-4 col-12"><div class="row"><x-area nome="note_riservate" etichetta="Note riservate" :valore="$alunno->note_riservate" aiuto="Conservate cifrate e visibili solo a dirigenza e segreteria." /></div></div>
        </div></x-scheda>
        <button class="btn btn-primary">Salva</button>
    </form>
</x-layout>
