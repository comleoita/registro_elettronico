<x-layout titolo="Conferma l'indirizzo email">
    <x-scheda>
        <p>Vuoi usare <strong>{{ $email }}</strong> per il tuo accesso al registro?</p>
        <form method="post" action="{{ route('profilo.email.salva', $codice) }}">@csrf <button class="btn btn-primary">Conferma</button> <a class="btn btn-outline-primary" href="{{ route('profilo.show') }}">Annulla</a></form>
    </x-scheda>
</x-layout>
