<x-layout titolo="Chi cura il sito" :percorso="['Sito web' => route('gestione-sito.index')]">
    @include('sito.gestione.nav')
    <div class="row"><div class="col-lg-6">
        <x-scheda titolo="Hanno il permesso Web">
            <p class="small text-secondary">Di diritto: {{ $diritto->map(fn ($u) => $u->nominativo.' ('.mb_strtolower($u->ruolo->etichetta()).')')->join(', ') }}.</p>
            <ul class="da-fare">@forelse ($web as $i)<li class="d-flex justify-content-between align-items-center gap-2"><span>{{ $i->user->nominativo }}<br><span class="small text-secondary">{{ $i->user->ruolo->etichetta() }}, dal {{ $i->dal->format('d/m/Y') }}</span></span><x-azione :url="route('gestione-sito.permessi.togli', $i)" metodo="delete" :conferma="'Togliere il permesso Web a '.$i->user->nominativo.'?'" classe="btn btn-outline-danger btn-xs">Togli</x-azione></li>@empty<li>Nessun docente o segretario.</li>@endforelse</ul>
        </x-scheda>
        <x-scheda titolo="Curano solo alcune pagine"><ul class="da-fare">@forelse ($pagine as $p)<li><a href="{{ route('gestione-sito.contenuti.modifica', $p) }}">{{ $p->titolo }}</a>: {{ $p->curatori->map(fn ($u) => $u->nominativo)->join(', ') }}</li>@empty<li>Per affidare una sola pagina, aprila e scegli "Affida questa pagina ad altre persone".</li>@endforelse</ul></x-scheda>
    </div><div class="col-lg-6">
        <x-scheda titolo="Dai il permesso Web">
            <p>Chi lo ha pubblica sul sito e sceglie quali dati del registro mostrare. Non accende né spegne il sito.</p>
            <form class="d-flex gap-2 mb-3"><label class="visually-hidden" for="cerca-persona">Cerca una persona</label><input class="form-control" type="search" name="q" id="cerca-persona" value="{{ $q }}" placeholder="Cerca per cognome o nome"><button class="btn btn-outline-primary btn-sm">Cerca</button></form>
            <form method="post" action="{{ route('gestione-sito.permessi.dai') }}">@csrf
                <div class="elenco-spunte">@forelse ($persone as $p)<x-spunta nome="persone[]" :val="$p->id" :etichetta="$p->nominativo.' ('.mb_strtolower($p->ruolo->etichetta()).')'" col="" />@empty<p>Nessuna persona trovata.</p>@endforelse</div>
                <button class="btn btn-primary mt-3">Dai il permesso alle persone scelte</button>
            </form>
        </x-scheda>
    </div></div>
</x-layout>
