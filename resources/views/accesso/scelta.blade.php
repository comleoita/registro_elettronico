<x-layout titolo="Scegli l'utenza">
    <div class="row justify-content-center"><div class="col-md-8 col-lg-5"><x-scheda>
        <p>Hai più utenze nel registro: con quale vuoi entrare?</p>
        @foreach ($utenti as $u)
            <form method="post" action="{{ route('accesso.scelta') }}" class="mb-2">@csrf<input type="hidden" name="utente" value="{{ $u->id }}">
                <button class="btn btn-outline-primary w-100">{{ $u->ruolo->etichetta() }}: {{ $u->nominativo }}</button></form>
        @endforeach
    </x-scheda></div></div>
</x-layout>
