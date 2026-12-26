<x-sito.minisito :m="$m" :anteprima="$anteprima" :titolo="$c->titolo" privata>
    <x-sito.testata :titolo="$c->titolo" :testo="$c->sommario" />
    <div class="container py-4"><div class="sito-testo">{!! $c->testo !!}</div></div>
</x-sito.minisito>
