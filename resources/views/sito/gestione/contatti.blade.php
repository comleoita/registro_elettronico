<x-layout titolo="Moduli di contatto" :percorso="['Sito web' => route('gestione-sito.index')]">
    <x-slot:azioni><a class="btn btn-primary btn-sm" href="{{ route('gestione-sito.contatti.nuovo') }}">Nuovo modulo</a></x-slot:azioni>
    @include('sito.gestione.nav')
    <p>I visitatori scrivono alla scuola dal sito. Ogni messaggio arriva alle persone scelte, fra le notifiche del registro e per email. Non viene protocollato.</p>
    @if (! $inLinea)<div class="alert alert-info">Il sito non è in linea: i moduli accesi li vede solo chi lo cura.</div>@endif
    <x-tabella :colonne="['Modulo', 'Stato', 'Dove', 'Chi riceve', 'Messaggi']" vuoto="Nessun modulo.">@foreach ($moduli as $m)<tr>
        <td><a href="{{ route('gestione-sito.contatti.scheda', $m) }}">{{ $m->titolo }}</a></td><td>{{ $m->attivo ? 'Acceso' : 'Spento' }}</td>
        <td>{{ collect([$m->in_home ? 'Pagina iniziale' : null, $m->nel_piede ? 'Piè di pagina' : null])->concat($m->pagine->pluck('titolo'))->filter()->join(', ') ?: 'Solo il suo indirizzo' }}</td>
        <td>{{ $m->destinatari->map(fn ($u) => $u->nominativo)->join(', ') ?: 'Nessuno' }}</td><td>{{ $m->messaggi_count }}</td></tr>@endforeach</x-tabella>
</x-layout>
