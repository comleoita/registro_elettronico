<x-layout titolo="Cambia profilo">
    <div class="row justify-content-center"><div class="col-md-8 col-lg-6">
        <p>Queste utenze hanno il tuo stesso codice fiscale. Per passare a un'altra indica la sua password.</p>
        @foreach ($utenti as $x)<x-scheda :titolo="$x->ruolo->etichetta()"><p class="mb-3">{{ $x->nominativo }}<br><small class="text-secondary">{{ $x->username }}</small></p>
            <form method="post" action="{{ route('accesso.profili') }}" class="row align-items-end">@csrf<input type="hidden" name="utente" value="{{ $x->id }}"><div class="col-md-8 mb-3"><label for="password-{{ $x->id }}">Password</label><input class="form-control" type="password" id="password-{{ $x->id }}" name="password" required maxlength="200" autocomplete="current-password"></div><div class="col-md-4 mb-3"><button class="btn btn-primary btn-sm w-100">Entra</button></div></form></x-scheda>@endforeach
    </div></div>
</x-layout>
