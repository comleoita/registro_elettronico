@use('App\Models\ElencoLibri') @use('App\Models\Libro')
@php($u = auth()->user())
<x-layout titolo="Libri di testo {{ $e->nome }}" :percorso="['Libri di testo' => route('libri.index', ['anno' => $e->anno_inizio])]">
    <x-slot:azioni>
        @if ($materie->isNotEmpty())<button type="button" class="btn btn-primary btn-sm" data-modale="#modale-libro">Aggiungi un libro</button> @endif
        <a class="btn btn-outline-primary btn-sm" href="{{ route('libri.pdf', $e) }}">Scarica PDF</a>
        @if ($cura && $e->stato !== 'deliberata') <button type="button" class="btn btn-outline-primary btn-sm" data-modale="#modale-dati">Dati dell'elenco</button> @endif
        @if ($u->dirigenza() && $e->stato !== 'proposta') <x-azione :url="route('libri.riapri', $e)" classe="btn btn-outline-primary btn-sm" conferma="L'elenco torna modificabile e famiglie e sito non lo vedono più. Ad anno scolastico iniziato le adozioni deliberate non si possono cambiare: procedi solo per correggere un errore.">Riporta a proposta</x-azione> @endif
    </x-slot:azioni>
    <div class="row"><div class="col-lg-7"><x-scheda titolo="Spesa per il {{ $e->anno_scolastico }}">@foreach ($conti as $c)@include('libri.spesa')@endforeach
        @if ($cura && $e->stato !== 'deliberata' && $conti->sum('senzaVersione'))<x-azione :url="route('libri.dati', $e)" metodo="put" :dati="['azione' => 'miste']" conferma="I libri senza versione diventano misti: carta e digitale con contenuti integrativi (tipo b). Il tetto della classe può ridursi del 10%.">Segna come misti quelli senza versione</x-azione>@endif</x-scheda></div>
        <div class="col-lg-5"><x-scheda titolo="Stato"><p><span class="badge {{ $e->stato === 'deliberata' ? 'bg-success' : 'bg-secondary' }}">{{ ElencoLibri::STATI[$e->stato] }}</span></p>
            @if ($e->stato === 'proposta')<p>Ogni docente propone i libri delle proprie materie. La proposta entra da sola nel verbale del consiglio della {{ $e->consiglio?->nome ?? 'classe' }}, se l'ordine del giorno contiene un punto sui <strong>libri di testo</strong>.</p>
            @elseif ($e->stato === 'parere')<p>Il consiglio di classe ha espresso il parere{{ $e->riunione ? ' nella riunione del '.$e->riunione->data->format('d/m/Y') : '' }}. Manca la delibera del collegio dei docenti.</p>
            @elseif ($e->origine === 'ministero')<p>Elenco preso dai dati pubblicati dal Ministero.</p>
            @else<p>Deliberato dal collegio dei docenti il {{ $e->deliberato_il?->format('d/m/Y') }}@if ($e->delibera), delibera n. {{ $e->delibera }}@endif.@if ($e->approvato_il) Approvato dal consiglio di istituto il {{ $e->approvato_il->format('d/m/Y') }}@if ($e->approvazione), delibera n. {{ $e->approvazione }}@endif.@endif</p>@endif
            @if ($e->motivazione)<p class="mb-0"><strong>Motivazione del superamento:</strong> {{ $e->motivazione }}</p>@endif
            @if ($cura && $e->stato === 'proposta')<x-azione :url="route('libri.dati', $e)" metodo="put" :dati="['azione' => 'conferma']">Riporta i libri dell'anno prima</x-azione>@endif</x-scheda></div></div>
    @if ($e->adozioni->isEmpty())<x-scheda><p class="mb-0">L'elenco è vuoto.</p></x-scheda>@else @include('libri.libri', ['righe' => $e->adozioni->sortBy('consigliato')])@endif

    @if ($materie->isNotEmpty())
        @php($gruppi = collect($e->gruppi ?? [])->pluck('nome', 'nome'))
        <x-modale id="modale-libro" titolo="Aggiungi un libro" :azione="route('libri.aggiungi', $e)" salva="Aggiungi" larga>
            <div class="col-12" data-cerca-libro="{{ route('libri.cerca') }}" data-ovunque="{{ $esterni ? 1 : '' }}"><div class="form-group mb-2"><label class="active" for="cerca-libro">Cerca per titolo, autore o ISBN</label><input class="form-control" type="search" id="cerca-libro" autocomplete="off"><small class="form-text" role="status" aria-live="polite">Scegli il libro e i dati si compilano da soli. Se non c'è, scrivili qui sotto.</small></div><ul class="trovati"></ul></div>
            @include('libri.campi')
            <x-scelta nome="materia_id" etichetta="Materia" :opzioni="$materie->pluck('nome', 'id')" :vuoto="$materie->count() > 1 ? 'Scegli' : null" required />
            @if ($gruppi->isNotEmpty())<x-scelta nome="gruppo" etichetta="Per chi" :opzioni="$gruppi" vuoto="Tutta la classe" />@endif
            @include('libri.adozione', ['nuovo' => true])
        </x-modale>
        <x-modale id="modale-adozione" titolo="Modifica" azione="" metodo="put"><x-scelta nome="materia_id" etichetta="Materia" :opzioni="$materie->pluck('nome', 'id')" required />@if ($gruppi->isNotEmpty())<x-scelta nome="gruppo" etichetta="Per chi" :opzioni="$gruppi" vuoto="Tutta la classe" />@endif @include('libri.adozione', ['nuovo' => false])</x-modale>
    @endif
    @if ($cura && $e->stato !== 'deliberata')<x-modale id="modale-dati" titolo="Dati dell'elenco" :azione="route('libri.dati', $e)" metodo="put">
        <x-area nome="motivazione" etichetta="Motivazione, se la spesa supera il tetto" :valore="$e->motivazione" righe="4" maxlength="5000" />
        @if ($u->gestione())<x-campo nome="tetto" etichetta="Tetto diverso dalla tabella, in euro" tipo="number" step="0.01" min="0" :valore="$e->tetto" aiuto="Vuoto: vale la tabella del Ministero." /><x-scelta nome="consiglio_id" etichetta="Consiglio di classe che propone" :opzioni="$consigli" :valore="$e->consiglio_id" />@endif</x-modale>@endif
</x-layout>
