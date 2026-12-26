{{-- Numero di protocollo dentro un elenco: la relazione "protocolli" va caricata prima. --}}
@foreach ($di->protocolli->take(1) as $p)<small class="text-secondary d-block">@can('protocollo')<a href="{{ route('protocollo.show', $p) }}">{{ $p->estremi }}</a>@else{{ $p->estremi }}@endcan</small>@endforeach
