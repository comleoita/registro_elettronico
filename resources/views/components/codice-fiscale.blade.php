@props(['persona'])
{{-- Codice fiscale e dati che se ne ricavano: li compila registro.js e, comunque, il server al salvataggio. --}}
@php($adulto = ! $persona instanceof \App\Models\Alunno)
<x-campo nome="codice_fiscale" etichetta="Codice fiscale" :valore="$persona->codice_fiscale" maxlength="16" autocomplete="off" spellcheck="false" class="text-uppercase" :data-cf="route('anagrafica.ricava')" :data-adulto="$adulto ? 1 : 0" aiuto="Sesso, data e luogo di nascita si compilano da soli." required />
<x-scelta nome="sesso" etichetta="Sesso" :opzioni="['F' => 'Femmina', 'M' => 'Maschio']" :valore="$persona->sesso" vuoto="Non indicato" />
<x-campo nome="data_nascita" etichetta="Data di nascita" tipo="date" :valore="$persona->data_nascita" col="col-md-4" />
<x-campo nome="luogo_nascita" etichetta="Luogo di nascita" :valore="$persona->luogo_nascita" maxlength="80" col="col-md-5" />
<x-campo nome="provincia_nascita" etichetta="Provincia" :valore="$persona->provincia_nascita" maxlength="2" col="col-md-3" />
