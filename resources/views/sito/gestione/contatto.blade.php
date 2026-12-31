<x-layout :titolo="$m->exists ? $m->titolo : 'Nuovo modulo di contatto'" :percorso="['Sito web' => route('gestione-sito.index'), 'Moduli di contatto' => route('gestione-sito.contatti')]">
    @include('sito.gestione.nav')
    @if (! $privacy)<div class="alert alert-warning">L'informativa sulla privacy non è pubblicata sul sito. Serve prima di raccogliere dati dai visitatori: deve citare anche questo modulo.</div>@endif
    <form method="post" action="{{ $m->exists ? route('gestione-sito.contatti.aggiorna', $m) : route('gestione-sito.contatti.crea') }}">@csrf @if ($m->exists) @method('put') @endif
        @php
            $scelti = array_map('intval', (array) old('destinatari', $errors->any() ? [] : $scelti));
            $dove = array_map('intval', (array) old('pagine', $errors->any() ? [] : $dove));
        @endphp
        <x-scheda titolo="Se compare"><div class="row">
            <x-spunta nome="attivo" etichetta="Modulo acceso" :valore="$errors->any() ? old('attivo') : $m->attivo" col="col-12" aiuto="Finché è spento i visitatori non lo vedono." />
            <x-campo nome="dal" etichetta="Dal" tipo="date" :valore="$m->dal" aiuto="Vuoto: da subito." /><x-campo nome="al" etichetta="Fino al" tipo="date" :valore="$m->al" aiuto="Vuoto: senza scadenza." />
        </div></x-scheda>
        <x-scheda titolo="Che cosa mostra"><div class="row">
            <x-campo nome="titolo" etichetta="Titolo" :valore="$m->titolo" required maxlength="120" col="col-12" />
            <x-area nome="testo" etichetta="Testo di presentazione" :valore="$m->testo" maxlength="2000" />
            <x-scelta nome="telefono" etichetta="Numero di telefono" :opzioni="\App\Models\Sito\Contatto::TELEFONO" :valore="$m->telefono" aiuto="Nome, email e messaggio si chiedono sempre." />
            <x-campo nome="conserva_mesi" etichetta="Elimina i messaggi dopo (mesi)" tipo="number" min="1" max="60" :valore="$m->conserva_mesi" required />
            <x-area nome="argomenti" etichetta="Argomenti fra cui scegliere" :valore="implode(PHP_EOL, $m->argomenti ?? [])" aiuto="Uno per riga. Se lasci vuoto non si chiede." />
            <x-area nome="conferma" etichetta="Messaggio dopo l'invio" :valore="$m->conferma" righe="2" maxlength="500" aiuto="Se lasci vuoto: Messaggio inviato. Ti risponderemo all'indirizzo email che hai indicato." />
        </div></x-scheda>
        <x-scheda titolo="Dove"><div class="row">
            <x-scelta nome="aspetto" etichetta="Come appare nelle pagine" :opzioni="\App\Models\Sito\Contatto::ASPETTI" :valore="$m->aspetto" col="col-12" />
            <x-spunta nome="in_home" etichetta="In fondo alla pagina iniziale" :valore="$errors->any() ? old('in_home') : $m->in_home" />
            <x-spunta nome="nel_piede" etichetta="Collegamento nel piè di pagina di tutto il sito" :valore="$errors->any() ? old('nel_piede') : $m->nel_piede" />
            <div class="col-12"><label for="filtra-pagine">In fondo a queste pagine</label><input type="search" class="form-control mb-2" id="filtra-pagine" data-filtra="#pagine-contatto" placeholder="Cerca una pagina">
                <div class="elenco-spunte" id="pagine-contatto">@forelse ($pagine->sortBy(fn ($p) => ! in_array($p->id, $dove, true)) as $p)<div data-nome="{{ mb_strtolower($p->titolo) }}"><x-spunta nome="pagine[]" :val="$p->id" :etichetta="$p->tipo('nome').': '.$p->titolo" :valore="in_array($p->id, $dove, true)" col="" /></div>@empty<p class="mb-0">Il sito non ha ancora pagine pubblicate.</p>@endforelse</div></div>
            @if ($m->exists)<p class="col-12 mt-3 mb-0">Ha anche un indirizzo suo, da usare nel menu o in un testo: <code>{{ $m->indirizzo() }}</code></p>@endif
        </div></x-scheda>
        <x-scheda titolo="Chi riceve i messaggi">
            <p>Le persone scelte ricevono una notifica nel registro{{ $posta ? ' e, se hanno un indirizzo, anche un\'email con il messaggio' : '. Le email non partono: la posta in uscita non è configurata' }}. I messaggi li legge anche il dirigente.</p>
            <label for="filtra-persone">Cerca una persona</label><input type="search" class="form-control mb-2" id="filtra-persone" data-filtra="#persone-contatto">
            <div class="elenco-spunte" id="persone-contatto">@foreach ($persone->sortBy(fn ($p) => ! in_array($p->id, $scelti, true)) as $p)<div data-nome="{{ mb_strtolower($p->nominativo) }}"><x-spunta nome="destinatari[]" :val="$p->id" :etichetta="$p->nominativo.' ('.mb_strtolower($p->ruolo->etichetta()).')'.($posta && ! $p->email ? ', senza email' : '')" :valore="in_array($p->id, $scelti, true)" col="" /></div>@endforeach</div>
        </x-scheda>
        <button class="btn btn-primary">Salva</button>
    </form>
    @if ($m->exists)<div class="mt-3"><x-azione :url="route('gestione-sito.contatti.elimina', $m)" metodo="delete" conferma="Eliminare il modulo e tutti i messaggi ricevuti?" classe="btn btn-outline-danger btn-sm">Elimina il modulo</x-azione></div>@endif
</x-layout>
