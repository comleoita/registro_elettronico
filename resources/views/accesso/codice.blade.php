<x-layout titolo="Codice temporaneo">
    <div class="row justify-content-center"><div class="col-md-8 col-lg-5"><x-scheda>
        <p>Scrivi il codice a 6 cifre mostrato dall'app sul tuo telefono.</p>
        <form method="post" action="{{ route('accesso.codice') }}">
            @csrf
            <div class="row"><x-campo nome="codice" etichetta="Codice" col="col-12" required autofocus autocomplete="one-time-code" autocapitalize="none" spellcheck="false" maxlength="30" aiuto="Senza telefono puoi usare uno dei codici di recupero." /></div>
            <button class="btn btn-primary w-100">Continua</button>
        </form>
        <p class="small mt-3 mb-0">Hai perso telefono e codici di recupero? Rivolgiti alla dirigenza. <a href="{{ route('login') }}">Torna all'accesso</a></p>
    </x-scheda></div></div>
</x-layout>
