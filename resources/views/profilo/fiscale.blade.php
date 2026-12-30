@php($u = auth()->user())
<x-layout titolo="Manca il codice fiscale">
    <div class="row justify-content-center"><div class="col-md-8 col-lg-6"><x-scheda>
        <p>Per usare il registro serve un codice fiscale valido, e nei dati della scuola il tuo manca o non è corretto.</p>
        @if ($u->dirigente())
            <form method="post" action="{{ route('profilo.fiscale.salva') }}">@csrf
                <div class="row"><x-campo nome="codice_fiscale" etichetta="Codice fiscale" col="col-12" required maxlength="16" autocomplete="off" autocapitalize="characters" spellcheck="false" /></div>
                <button class="btn btn-primary">Salva e continua</button>
            </form>
        @else
            <p class="mb-0"><strong>{{ $u->dirigenza() ? 'Rivolgiti al dirigente scolastico' : (in_array($u->ruolo, [\App\Enums\Ruolo::Segreteria, \App\Enums\Ruolo::Dsga], true) ? 'Rivolgiti alla dirigenza' : 'Rivolgiti alla segreteria') }}</strong>, che lo inserisce nella tua scheda. Poi potrai entrare come sempre.</p>
        @endif
    </x-scheda></div></div>
</x-layout>
