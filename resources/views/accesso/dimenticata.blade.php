<x-layout titolo="Password dimenticata">
    <div class="row justify-content-center"><div class="col-md-8 col-lg-5"><x-scheda>
        <p>Riceverai un collegamento per sceglierne una nuova all'indirizzo email confermato nel tuo profilo.</p>
        <form method="post" action="{{ route('recupero.richiedi') }}">
            @csrf
            <div class="row"><x-campo nome="chi" etichetta="Nome utente o email" col="col-12" required autofocus autocomplete="username" autocapitalize="none" /></div>
            <button class="btn btn-primary w-100">Invia il collegamento</button>
        </form>
        <p class="small mt-3 mb-0">Non hai mai confermato un'email? Chiedi una nuova password in segreteria. <a href="{{ route('login') }}">Torna all'accesso</a></p>
    </x-scheda></div></div>
</x-layout>
