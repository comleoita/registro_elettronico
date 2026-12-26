@props(['titolo' => null])
<section {{ $attributes->class(['scheda']) }}>
    @if ($titolo)
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3"><h2 class="h5 mb-0">{{ $titolo }}</h2>@isset($azioni)<div class="d-flex flex-wrap gap-2">{{ $azioni }}</div>@endisset</div>
    @endif
    {{ $slot }}
</section>
