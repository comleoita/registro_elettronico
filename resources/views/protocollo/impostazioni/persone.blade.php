<x-layout titolo="Chi lavora al protocollo" :percorso="['Protocollo' => route('protocollo.index'), 'Impostazioni' => route('protocollo.impostazioni.index')]">
    <div class="row"><div class="col-lg-6"><x-scheda titolo="Hanno il permesso Protocollo">
        <p class="small text-secondary">Di diritto: {{ $diritto->map(fn ($u) => $u->nominativo.' ('.mb_strtolower($u->ruolo->etichetta()).')')->join(', ') }}.</p>
        <ul class="da-fare">@forelse ($incaricati as $i)<li class="d-flex justify-content-between align-items-center gap-2"><span>{{ $i->user->nominativo }}<br><span class="small text-secondary">dal {{ $i->dal->format('d/m/Y') }}</span></span><x-azione :url="route('protocollo.impostazioni.persone.togli', $i)" metodo="delete" :conferma="'Togliere il permesso a '.$i->user->nominativo.'?'" classe="btn btn-outline-danger btn-xs">Togli</x-azione></li>@empty<li>Nessun altro.</li>@endforelse</ul>
    </x-scheda></div><div class="col-lg-6"><x-scheda titolo="Dai il permesso">
        <p>Chi lo ha registra i documenti, li assegna e cura i fascicoli. Non vede i documenti riservati e non annulla i protocolli.</p>
        <form class="d-flex gap-2 mb-3"><label class="visually-hidden" for="cerca-persona">Cerca una persona</label><input class="form-control" type="search" name="q" id="cerca-persona" value="{{ $q }}" placeholder="Cerca per cognome o nome"><button class="btn btn-outline-primary btn-sm">Cerca</button></form>
        <form method="post" action="{{ route('protocollo.impostazioni.persone.dai') }}">@csrf<div class="elenco-spunte">@forelse ($persone as $p)<x-spunta nome="persone[]" :val="$p->id" :etichetta="$p->nominativo" col="" />@empty<p>Nessuna persona trovata.</p>@endforelse</div><button class="btn btn-primary mt-3">Dai il permesso alle persone scelte</button></form>
    </x-scheda></div></div>
</x-layout>
