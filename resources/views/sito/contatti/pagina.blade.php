<x-sito.pagina :titolo="$m->titolo" :descrizione="$m->testo">
    <x-sito.testata :titolo="$m->titolo">@if ($m->testo && ! session('inviato'))<p class="lead">{!! nl2br(e($m->testo)) !!}</p>@endif</x-sito.testata>
    <div class="container py-4">
        @if (session('inviato'))
            <div class="alert alert-success" role="status">{!! nl2br(e($m->conferma ?: 'Messaggio inviato. Ti risponderemo all\'indirizzo email che hai indicato.')) !!}</div>
            <p><a href="{{ url('/') }}">Torna alla pagina iniziale</a></p>
        @else<x-sito.contatto :m="$m" />@endif
    </div>
</x-sito.pagina>
