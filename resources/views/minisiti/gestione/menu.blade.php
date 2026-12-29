<x-layout :titolo="'Menu di '.$m->nome" :percorso="['Minisiti' => route('gestione-minisiti.index'), $m->nome => route('gestione-minisiti.show', $m)]">
    @include('minisiti.gestione.nav')
    <p>Senza voci il menu si compone da solo: {{ $m->giornalino() ? 'prima pagina, rubriche con almeno un articolo, numeri e pagine' : 'pagina iniziale, pagine in linea e notizie' }}. Una sottovoce compare sotto la voce che la precede. Le pagine non ancora in linea restano nascoste ai visitatori.</p>
    <form method="post" action="{{ route('gestione-minisiti.menu', $m) }}">@csrf @method('put')<x-scheda titolo="Voci">@include('minisiti.gestione.righe', ['nome' => 'menu', 'righe' => $m->menu ?? [], 'massimo' => 30, 'sottovoci' => true])</x-scheda><button class="btn btn-primary">Salva</button></form>
    <script src="{{ risorsa('js/minisiti-gestione.js') }}" defer></script>
</x-layout>
