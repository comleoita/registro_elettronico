<x-layout titolo="Indica il tuo codice fiscale">
    <div class="row justify-content-center"><div class="col-md-8 col-lg-6"><x-scheda>
        <p>Per usare il registro serve un codice fiscale valido, e nei dati della scuola il tuo manca o non è corretto. Lo trovi sulla tessera sanitaria.</p>
        <form method="post" action="{{ route('profilo.fiscale.salva') }}">@csrf
            <div class="row"><x-campo nome="codice_fiscale" etichetta="Codice fiscale" col="col-12" required maxlength="16" autocomplete="off" autocapitalize="characters" spellcheck="false" /></div>
            <button class="btn btn-primary">Salva e continua</button>
        </form>
        <p class="mt-4 mb-0">Se non viene accettato, o se hai un codice provvisorio di 11 cifre, rivolgiti alla segreteria.</p>
    </x-scheda></div></div>
</x-layout>
