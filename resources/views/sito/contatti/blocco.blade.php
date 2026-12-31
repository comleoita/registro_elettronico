{{-- Moduli di contatto messi in una pagina o nella home. --}}
@foreach ($moduli as $m)
<section class="sito-area sito-blocco-contatto non-stampare" aria-labelledby="titolo-contatto-{{ $m->id }}"><div class="container">
    <h2 id="titolo-contatto-{{ $m->id }}">{{ $m->titolo }}</h2>
    @if ($m->testo)<p>{!! nl2br(e($m->testo)) !!}</p>@endif
    @if ($m->aspetto === 'pulsante')<a class="btn btn-primary" href="{{ $m->indirizzo() }}">Scrivici<span class="visually-hidden">: {{ $m->titolo }}</span></a>
    @else<x-sito.contatto :m="$m" />@endif
</div></section>
@endforeach
