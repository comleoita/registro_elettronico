<x-layout titolo="Collega l'app">
    <div class="row justify-content-center"><div class="col-md-8 col-lg-6"><x-scheda>
        <p>L'app <strong>{{ $app->nome }}</strong> chiede di usare il registro con la tua utenza.</p>
        <p>Sei <strong>{{ $u->nominativo }}</strong>, {{ mb_strtolower($u->ruolo->etichetta()) }}. L'app vedrà e potrà fare ciò che vedi e puoi fare tu nel registro.</p>
        <p class="small text-secondary">Continua solo se hai appena aperto l'app e hai scelto tu di entrare. Potrai scollegarla dal profilo.</p>
        <form method="post" action="{{ route('sso.consenso') }}" class="d-flex flex-wrap gap-2">@csrf<input type="hidden" name="richiesta" value="{{ $richiesta }}">
            <button class="btn btn-primary" name="scelta" value="si">Collega</button><button class="btn btn-outline-primary" name="scelta" value="no">Annulla</button></form>
        @if ($u->altriProfili()->isNotEmpty())<p class="mt-4 mb-0"><a href="{{ route('accesso.profili') }}">Usa un altro tuo profilo</a>, poi torna all'app e riprova.</p>@endif
    </x-scheda></div></div>
</x-layout>
