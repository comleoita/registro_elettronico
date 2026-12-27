@php($fonti = $libri->pluck('copertina_fonte')->unique()->map(fn ($f) => ['biblioteche' => 'biblioteche.cloud', 'openlibrary' => 'Open Library'][$f] ?? null)->filter()->sort())
@if ($fonti->isNotEmpty())<p class="small mt-3">Copertine da {{ $fonti->join(', ', ' e ') }}.</p>@endif
