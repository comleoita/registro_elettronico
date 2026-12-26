<x-sito.pagina titolo="Minisiti" descrizione="I siti tematici della scuola">
    <x-sito.testata titolo="Minisiti" testo="Progetti e attività della scuola con un sito proprio." />
    <div class="container py-4">@if ($minisiti->isEmpty())<p>Non ci sono ancora minisiti.</p>@else<div class="sito-griglia">@foreach ($minisiti as $m)<article class="sito-carta">@if ($m->copertina)<a class="figura" href="{{ $m->canonico() }}" tabindex="-1" aria-hidden="true"><img src="{{ $m->copertina->miniatura }}" alt="" loading="lazy"></a>@endif<div class="corpo"><h2 class="titolo"><a href="{{ $m->canonico() }}">{{ $m->nome }}</a></h2><p class="mb-0">{{ $m->descrizione }}</p></div></article>@endforeach</div>@endif</div>
</x-sito.pagina>
