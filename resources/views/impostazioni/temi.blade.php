<x-layout titolo="Tema grafico"><p>Il tema vale per tutta la scuola. Solo il dirigente scolastico può cambiarlo.</p>
    <form method="post" action="{{ route('impostazioni.temi') }}">@csrf @method('put')
        @foreach ($elenco as $slug => $t)<x-scheda><div class="form-check"><input type="radio" name="tema" id="tema-{{ $slug }}" value="{{ $slug }}" @checked($slug === $attivo)><label for="tema-{{ $slug }}"><strong>{{ $t['nome'] }}</strong>{{ $slug === $attivo ? ' (in uso)' : '' }}</label></div><p class="mb-0">{{ $t['descrizione'] }}</p></x-scheda>@endforeach
        <button class="btn btn-primary">Applica</button></form>
    <p class="text-secondary mt-4">Per aggiungere altri temi si crea una cartella in <code>resources/themes</code>: le istruzioni sono nel README.</p>
</x-layout>
