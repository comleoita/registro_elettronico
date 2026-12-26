<x-layout titolo="Uscita">
    <div class="row justify-content-center"><div class="col-md-8 col-lg-6"><x-scheda>
        <p>Vuoi uscire anche dal registro elettronico? Su un computer condiviso è consigliato.</p>
        <form method="post" action="{{ route('logout') }}" class="d-flex flex-wrap gap-2">@csrf<button class="btn btn-primary">Esci dal registro</button><a class="btn btn-outline-primary" href="{{ route('home') }}">Resta collegato</a></form>
    </x-scheda></div></div>
</x-layout>
