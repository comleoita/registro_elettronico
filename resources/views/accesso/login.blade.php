<x-layout titolo="Accedi al registro">
    <div class="row justify-content-center"><div class="col-md-8 col-lg-5">
        <x-scheda>
            <form method="post" action="{{ route('login') }}">
                @csrf
                <div class="row">
                    <x-campo nome="username" etichetta="Nome utente, email o codice fiscale" col="col-12" required autofocus autocomplete="username" />
                    <x-campo nome="password" etichetta="Password" tipo="password" col="col-12" required autocomplete="current-password" />
                </div>
                <button class="btn btn-primary w-100">Accedi</button>
            </form>
            <p class="mt-3 mb-0"><a href="{{ route('recupero.form') }}">Hai dimenticato la password?</a></p>
            @if ($google || $spid)
                <div class="altri-accessi">
                    @if ($spid)<a class="btn btn-outline-primary w-100" href="{{ route('accesso.esterno', 'spid') }}">Entra con SPID, CIE o eIDAS</a>@endif
                    @if ($google)<a class="btn btn-outline-primary w-100" href="{{ route('accesso.esterno', 'google') }}">Entra con l'account Google della scuola</a>@endif
                </div>
            @endif
        </x-scheda>
        <p class="small text-secondary">Le credenziali sono rilasciate dalla segreteria.</p>
        @if (impostazione('orario_pubblico', '1') === '1')<p><a class="link-orario" href="{{ route('orari') }}">Consulta l'orario delle lezioni</a></p>@endif
    </div></div>
</x-layout>
