@props(['titolo', 'testo' => null, 'elemento' => null])
<div class="sito-titolo"><div class="container"><div class="row"><div class="col-lg-8"><h1 @if ($elemento) data-element="{{ $elemento }}" @endif>{{ $titolo }}</h1>@if ($testo)<p class="lead mb-0">{{ $testo }}</p>@endif {{ $slot }}</div>@isset($lato)<div class="col-lg-4">{{ $lato }}</div>@endisset</div></div></div>
