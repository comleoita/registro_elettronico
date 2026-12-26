<x-sito.minisito :m="$m" titolo="Pagina non trovata" privata>
    <x-sito.testata titolo="Pagina non trovata" testo="La pagina non esiste o non è più in linea." />
    <div class="container py-4"><a class="btn btn-primary" href="{{ $m->url() }}">Torna all'inizio</a></div>
</x-sito.minisito>
