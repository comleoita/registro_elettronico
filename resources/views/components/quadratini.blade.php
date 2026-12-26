@props(['immagini', 'vuoto' => 'Nessuna immagine.'])
@if ($immagini->isEmpty())<p>{{ $vuoto }}</p>@else<ul class="quadratini">{{ $slot }}</ul>@endif
