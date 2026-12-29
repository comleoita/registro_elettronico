<x-layout titolo="Turni e impostazioni della mensa" :percorso="['Mensa' => route('mensa.index')]">
    <form method="post" action="{{ route('mensa.impostazioni.salva') }}">@csrf @method('put')
        <x-scheda titolo="Orari e prezzo">
            <div class="row">
                <x-campo nome="mensa_ora_limite" etichetta="Ora limite per conferme e disdette" tipo="time" :valore="impostazione('mensa_ora_limite', '10:00')" col="col-md-4" required />
                <x-campo nome="mensa_ora_pasto" etichetta="Ora del pasto, se la classe non ha un turno" tipo="time" :valore="impostazione('mensa_ora_pasto', '12:30')" col="col-md-4" aiuto="Chi esce prima di quest'ora non viene contato." required />
                <x-campo nome="mensa_prezzo" etichetta="Prezzo di un pasto (facoltativo)" tipo="number" step="0.01" min="0" :valore="impostazione('mensa_prezzo')" col="col-md-4" aiuto="Serve solo ai conteggi: il registro non riscuote pagamenti." />
                <x-campo nome="mensa_settimane" etichetta="Settimane del menu a rotazione" tipo="number" min="1" max="8" :valore="impostazione('mensa_settimane', '4')" col="col-md-4" required />
                <x-campo nome="mensa_rotazione_dal" etichetta="La prima settimana comincia il" tipo="date" :valore="impostazione('mensa_rotazione_dal')" col="col-md-4" aiuto="Vuoto: dall'inizio dell'anno scolastico." />
            </div>
            <button class="btn btn-primary btn-sm">Salva</button>
        </x-scheda>
    </form>
    <x-scheda titolo="Turni">
        <p class="text-secondary">Sono facoltativi: servono se le classi mangiano in momenti diversi o in più plessi.</p>
        <ul class="da-fare mb-3">@forelse ($turni as $t)<li class="mensa-riga"><span><strong>{{ $t->nome }}</strong> alle {{ $t->ora }}{{ $t->sede ? ', '.$t->sede : '' }}: {{ $t->classi->map->nome->join(', ') ?: 'nessuna classe' }}</span><x-azione :url="route('mensa.turni.destroy', $t)" metodo="delete" conferma="Eliminare il turno?">Elimina</x-azione></li>@empty<li>Nessun turno.</li>@endforelse</ul>
        <x-pannello titolo="Nuovo turno">
            <form method="post" action="{{ route('mensa.turni.store') }}">@csrf
                <div class="row"><x-campo nome="nome" etichetta="Nome" maxlength="60" col="col-md-4" required /><x-campo nome="ora" etichetta="Ora" tipo="time" col="col-md-3" required />@if ($plessi)<x-scelta nome="sede" etichetta="Plesso" :opzioni="$plessi" vuoto="Tutta la scuola" col="col-md-4" />@endif</div>
                <fieldset class="mb-4"><legend class="h6">Classi</legend><div class="scelta-classi">@foreach ($classi as $c)<label><input type="checkbox" name="classi[]" value="{{ $c->id }}"> {{ $c->nome }}</label>@endforeach</div></fieldset>
                <button class="btn btn-primary btn-sm">Aggiungi il turno</button>
            </form>
        </x-pannello>
    </x-scheda>
    <x-scheda titolo="Fasce di prezzo">
        <p class="text-secondary">Facoltative e assegnate a mano a ogni alunno: il registro non chiede e non conserva l'ISEE.</p>
        <ul class="da-fare mb-3">@forelse ($fasce as $f)<li class="mensa-riga"><span>{{ $f->nome }}: {{ number_format((float) $f->prezzo, 2, ',', '.') }} euro</span><x-azione :url="route('mensa.fasce.destroy', $f)" metodo="delete" conferma="Eliminare la fascia?">Elimina</x-azione></li>@empty<li>Nessuna fascia.</li>@endforelse</ul>
        <form method="post" action="{{ route('mensa.fasce.store') }}">@csrf
            <div class="row align-items-end"><x-campo nome="nome" etichetta="Nome della fascia" maxlength="60" col="col-md-4" required /><x-campo nome="prezzo" etichetta="Prezzo" tipo="number" step="0.01" min="0" col="col-md-3" required /><div class="col-md-3 mb-4"><button class="btn btn-outline-primary btn-sm">Aggiungi</button></div></div>
        </form>
    </x-scheda>
</x-layout>
