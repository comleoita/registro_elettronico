<x-layout titolo="Vota con il codice">
    <div class="row justify-content-center"><div class="col-md-8 col-lg-5"><x-scheda>
        <p>Scrivi il codice che ti ha dato la commissione elettorale.</p>
        <form method="post" action="{{ route('elezioni.seggio.codice') }}">@csrf
            <div class="row"><x-campo nome="codice" etichetta="Codice" col="col-12" required autofocus autocomplete="off" autocapitalize="characters" spellcheck="false" maxlength="20" /></div>
            <button class="btn btn-primary w-100">Continua</button>
        </form>
    </x-scheda></div></div>
</x-layout>
